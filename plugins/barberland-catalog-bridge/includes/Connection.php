<?php
declare(strict_types=1);

namespace Barberland\CatalogBridge;

final class Connection
{
    public const ROUTE = '/barberland-catalog/v1/products';
    public const STOCK_ROUTE = '/barberland-catalog/v1/stock';
    private const OPTION = 'barberland_catalog_bridge_config';
    private const MAX_ITEMS = 3;

    public function role(): string
    {
        if (untrailingslashit(home_url('/')) === 'https://barberland.hr'
            && untrailingslashit(site_url('/')) === 'https://barberland.hr') {
            return 'import';
        }
        if ($this->local() && defined('BARBERLAND_CATALOG_ROLE')) {
            return BARBERLAND_CATALOG_ROLE === 'import' ? 'import' : 'export';
        }
        return 'export';
    }

    public static function selectedLocal(): bool
    {
        return defined('BARBERLAND_LOCAL_POC') && BARBERLAND_LOCAL_POC === true
            && defined('BARBERLAND_POC_SELECTED_CATALOGUE') && BARBERLAND_POC_SELECTED_CATALOGUE === true
            && wp_get_environment_type() === 'local';
    }

    private function localOrigins(): array
    {
        return self::selectedLocal()
            ? ['http://127.0.0.1:9447','http://127.0.0.1:9448','http://127.0.0.1:9449','http://127.0.0.1:9450']
            : ['http://127.0.0.1:9447','http://127.0.0.1:9448'];
    }

    private function local(): bool
    {
        return defined('BARBERLAND_LOCAL_POC') && BARBERLAND_LOCAL_POC === true
            && wp_get_environment_type() === 'local'
            && in_array(untrailingslashit(home_url('/')), $this->localOrigins(), true);
    }

    public function origin(string $value): string
    {
        $origin = rtrim(trim($value), '/');
        if ($this->local() && in_array($origin, $this->localOrigins(), true)) {
            return $origin;
        }
        if (self::selectedLocal()) {
            throw new \InvalidArgumentException('Odabrani lokalni katalog podržava samo izolirane Woo instance.');
        }
        if (!preg_match('~^https://[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\.[a-z]{2,63}$~D', $origin)
            || !filter_var($origin, FILTER_VALIDATE_URL)) {
            throw new \InvalidArgumentException('Unesi glavnu HTTPS adresu dobavljačeve trgovine.');
        }
        return $origin;
    }

    public function config(): array
    {
        return get_option(self::OPTION, []) + ['enabled' => false, 'key' => '', 'origin' => '', 'items' => [], 'auto_stock' => false];
    }

    public function save(array $input): void
    {
        $this->withLock(fn () => $this->saveSettings($input));
    }

    public function withLock(callable $work): mixed
    {
        global $wpdb;
        $lock = 'bl_catalog_' . substr(hash('sha256', DB_NAME . ':' . $wpdb->prefix), 0, 40);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)) !== 1) {
            throw new \RuntimeException('Druga obrada kataloga je u tijeku.');
        }
        try {
            return $work();
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    private function saveSettings(array $input): void
    {
        $old = $this->config();
        $enabled = ($input['enabled'] ?? '') === '1';
        if (!$enabled) {
            $old['enabled'] = false;
            update_option(self::OPTION, $old, false);
            return;
        }

        $key = is_string($input['key'] ?? null) ? trim($input['key']) : '';
        $key = $key !== '' ? $key : $old['key'];
        if (!preg_match('/^[a-f0-9]{64}$/D', $key)) {
            throw new \InvalidArgumentException('Ključ veze mora imati 64 heksadecimalna znaka.');
        }
        $import = $this->role() === 'import';
        $origin = $this->origin($import ? (string) ($input['origin'] ?? '') : home_url('/'));
        if ($import && $origin === untrailingslashit(home_url('/'))) {
            throw new \InvalidArgumentException('Odaberi adresu dobavljačeve trgovine.');
        }
        $items = $this->items((string) ($input['items'] ?? ''));
        $auto_stock = $import && ($input['auto_stock'] ?? '') === '1';
        update_option(self::OPTION, compact('enabled', 'key', 'origin', 'items', 'auto_stock'), false);
    }

    private function items(string $value): array
    {
        $rows = preg_split('/\R/u', trim($value), -1, PREG_SPLIT_NO_EMPTY);
        if (!$rows || count($rows) > self::MAX_ITEMS) {
            throw new \InvalidArgumentException('Unesi od jednog do tri proizvoda kao ID:SKU ili ID:EAN.');
        }
        $items = [];
        foreach ($rows as $row) {
            if (!preg_match('/^([1-9][0-9]{0,8})\s*:\s*([A-Za-z0-9._-]{1,80})$/D', trim($row), $matches)
                || isset($items[(int) $matches[1]]) || in_array($matches[2], $items, true)) {
                throw new \InvalidArgumentException('Provjeri jedinstveni ID i SKU ili EAN za svaki proizvod.');
            }
            $items[(int) $matches[1]] = $matches[2];
        }
        ksort($items);
        return $items;
    }

    public static function signature(string $origin, string $key, int $timestamp, string $route = self::ROUTE): string
    {
        return hash_hmac('sha256', implode("\n", ['GET', $route, $origin, $timestamp]), $key);
    }

    public function allow(\WP_REST_Request $request): bool|\WP_Error
    {
        $config = $this->config();
        $timestamp = (string) $request->get_header('x-bl-catalog-time');
        $signature = (string) $request->get_header('x-bl-catalog-signature');
        $query = $request->get_query_params();
        unset($query['rest_route']);
        if (!$config['enabled'] || $this->role() !== 'export' || (!$this->local() && !is_ssl())
            || $query || $request->get_body() !== '' || $request->get_method() !== 'GET'
            || !preg_match('/^[a-f0-9]{64}$/D', $config['key'])
            || $config['origin'] !== untrailingslashit(home_url('/'))
            || !preg_match('/^[0-9]{10}$/D', $timestamp)
            || abs(time() - (int) $timestamp) > 60
            || !hash_equals(self::signature($config['origin'], $config['key'], (int) $timestamp, $request->get_route()), $signature)) {
            return new \WP_Error('bl_catalog_unauthorized', 'Pristup katalogu nije dopušten.', ['status' => 401]);
        }
        return true;
    }

    public function fetch(?array $config = null, bool $stockOnly = false): array
    {
        $config ??= $this->config();
        if (!$config['enabled'] || $this->role() !== 'import') {
            throw new \RuntimeException('Uključi vezu prema dobavljačevom katalogu.');
        }
        $origin = $this->origin($config['origin']);
        $route = $stockOnly ? self::STOCK_ROUTE : self::ROUTE;
        $time = time();
        $options = [
            'timeout' => 20, 'redirection' => 0, 'limit_response_size' => $stockOnly ? 4096 : 9000000,
            'headers' => [
                'Accept' => 'application/json',
                'X-BL-Catalog-Time' => (string) $time,
                'X-BL-Catalog-Signature' => self::signature($origin, $config['key'], $time, $route),
            ],
        ];
        $url = $origin . '/wp-json' . $route;
        $result = $this->local() && str_starts_with($origin, 'http://127.0.0.1:')
            ? wp_remote_get($url, $options)
            : wp_safe_remote_get($url, $options);
        if (is_wp_error($result)) {
            throw new \RuntimeException('Barberland nije uspostavio vezu s dobavljačem.');
        }
        $status = wp_remote_retrieve_response_code($result);
        if ($status !== 200) {
            $body = json_decode(wp_remote_retrieve_body($result), true);
            $hint = isset($body['code'], $body['message']) && $body['code'] === 'bl_catalog_product'
                && is_string($body['message']) ? ' ' . sanitize_text_field($body['message']) : '';
            throw new \RuntimeException('Dobavljačev katalog vratio je HTTP ' . (int) $status . '.' . $hint);
        }
        $data = json_decode(wp_remote_retrieve_body($result), true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($data) || ($data['origin'] ?? '') !== $origin || !is_array($data['items'] ?? null)) {
            throw new \RuntimeException('Odgovor nije valjani katalog konfiguriranog dobavljača.');
        }
        return $data['items'];
    }
}
