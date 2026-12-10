<?php
declare(strict_types=1);

namespace Barberland\Poc;

final class LocalSupplierConflict extends \RuntimeException
{
}

final class LocalSupplierClient
{
    public const ORIGIN = 'http://127.0.0.1:9448';
    public const PREFIX = '/barberland-supplier/v1/';
    private const ORIGINS = [
        'mock-a' => self::ORIGIN,
        'mock-b' => 'http://127.0.0.1:9449',
        'mock-c' => 'http://127.0.0.1:9450',
    ];

    public static function origin(string $supplier): string
    {
        return defined('BARBERLAND_POC_SUPPLIER_KEYS')
            ? self::ORIGINS[$supplier] ?? throw new \InvalidArgumentException('Unknown local supplier.')
            : self::ORIGIN;
    }

    public function catalogue(): array
    {
        if (!defined('BARBERLAND_POC_SUPPLIER_KEYS')) {
            return $this->request('GET', 'catalog');
        }
        $items = $revisions = [];
        foreach (self::ORIGINS as $supplier => $origin) {
            $snapshot = $this->request('GET', 'catalog', null, $supplier);
            $expected = array_filter(Fixtures::catalogue(), static fn ($item) => $item['supplier_id'] === $supplier);
            if (($snapshot['source_id'] ?? null) !== $supplier || !is_int($snapshot['revision'] ?? null)
                || $snapshot['revision'] < 0 || !is_array($snapshot['items'] ?? null)
                || array_diff_key($expected, $snapshot['items']) || array_diff_key($snapshot['items'], $expected)) {
                throw new \RuntimeException('Local supplier sent an unexpected catalogue.');
            }
            $revisions[$supplier] = $snapshot['revision'];
            $items += $snapshot['items'];
        }
        return ['source_id' => 'local-supplier', 'revision' => array_sum($revisions), 'source_revisions' => $revisions, 'items' => $items];
    }

    public function request(string $method, string $endpoint, ?array $payload = null, string $supplier = ''): array
    {
        $secret = defined('BARBERLAND_POC_SUPPLIER_KEYS')
            ? BARBERLAND_POC_SUPPLIER_KEYS[$supplier] ?? null
            : (defined('BARBERLAND_POC_SUPPLIER_SECRET') ? BARBERLAND_POC_SUPPLIER_SECRET : null);
        if (!is_string($secret) || strlen($secret) < 32) {
            throw new \RuntimeException('Local supplier key is missing.');
        }
        $route = self::PREFIX . $endpoint;
        $body = $payload === null ? '' : wp_json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(16));
        $signature = hash_hmac('sha256', implode("\n", [
            $method, $route, hash('sha256', $body), $timestamp, $nonce, 'local-peer',
        ]), $secret);
        $response = wp_remote_request(self::origin($supplier) . '/wp-json' . $route, [
            'method' => $method, 'body' => $body, 'redirection' => 0, 'timeout' => 12,
            'headers' => [
                'Content-Type' => 'application/json',
                'X-BL-Key-Id' => 'local-peer',
                'X-BL-Timestamp' => $timestamp,
                'X-BL-Nonce' => $nonce,
                'X-BL-Signature' => $signature,
            ],
        ]);
        if (is_wp_error($response)) {
            throw new \RuntimeException('Local supplier transport failed.');
        }
        $status = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true, 512, JSON_THROW_ON_ERROR);
        if ($status === 409 && ($data['code'] ?? null) === 'bl_conflict') {
            throw new LocalSupplierConflict($data['message'] ?? '');
        }
        if ($status !== 200 || !is_array($data)) {
            throw new \RuntimeException('Local supplier returned an invalid response.');
        }
        return $data;
    }
}
