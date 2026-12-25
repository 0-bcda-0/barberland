<?php
declare(strict_types=1);

namespace Barberland\Poc;

final class LocalSupplierConflict extends \RuntimeException
{
    public function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }
}

final class LocalSupplierTransportFailure extends \RuntimeException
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

    public static function origins(): array
    {
        if (!CatalogueContract::enabled()) return self::ORIGINS;
        $origins = defined('BARBERLAND_POC_SUPPLIER_ORIGINS') ? BARBERLAND_POC_SUPPLIER_ORIGINS : [];
        $keys = defined('BARBERLAND_POC_SUPPLIER_KEYS') ? BARBERLAND_POC_SUPPLIER_KEYS : [];
        return self::validateOrigins($origins, $keys);
    }

    /** Explicitly configured local peers must have independent origins and authentication keys. */
    public static function validateOrigins(mixed $origins, mixed $keys): array
    {
        if (!is_array($origins) || !$origins || !is_array($keys)
            || array_diff_key($origins, $keys) || array_diff_key($keys, $origins)) {
            throw new \InvalidArgumentException('Local supplier profiles and keys must match.');
        }
        $secrets = [];
        foreach ($origins as $id=>$origin) {
            CatalogueContract::key($id, 1);
            if (!is_string($origin) || !preg_match('~^http://127[.]0[.]0[.]1:([1-9][0-9]{0,4})$~D', $origin, $match)
                || (int)$match[1] > 65535) {
                throw new \InvalidArgumentException('Only isolated loopback supplier profiles are supported.');
            }
            $secrets[] = self::credentials($keys[$id])['secret'];
        }
        if (count(array_unique($origins)) !== count($origins) || count(array_unique($secrets)) !== count($secrets)) {
            throw new \InvalidArgumentException('Supplier origins and keys must be distinct.');
        }
        return $origins;
    }

    public static function origin(string $supplier): string
    {
        if (CatalogueContract::enabled()) return self::origins()[$supplier] ?? throw new \InvalidArgumentException('Unknown local supplier.');
        return defined('BARBERLAND_POC_SUPPLIER_KEYS')
            ? self::ORIGINS[$supplier] ?? throw new \InvalidArgumentException('Unknown local supplier.')
            : self::ORIGIN;
    }

    public function catalogue(): array
    {
        if (!CatalogueContract::enabled() && !defined('BARBERLAND_POC_SUPPLIER_KEYS')) {
            return $this->request('GET', 'catalog');
        }
        $items = $revisions = [];
        foreach (self::origins() as $supplier => $origin) {
            $snapshot = $this->request('GET', 'catalog', null, $supplier);
            if (CatalogueContract::enabled()) {
                if (($snapshot['source_id'] ?? null) !== $supplier || ($snapshot['origin'] ?? null) !== $origin
                    || !is_int($snapshot['revision'] ?? null) || $snapshot['revision'] < 0 || !is_array($snapshot['items'] ?? null)) {
                    throw new \RuntimeException('Supplier snapshot identity mismatch.');
                }
                foreach ($snapshot['items'] as $sku=>$entry) {
                    if (!is_array($entry) || !is_int($entry['id'] ?? null) || $sku !== CatalogueContract::key($supplier, $entry['id'])
                        || ($entry['supplier_id'] ?? null) !== $supplier || isset($items[$sku])) {
                        throw new \RuntimeException('Supplier item identity mismatch.');
                    }
                    $items[$sku] = $entry;
                }
                $revisions[$supplier] = $snapshot['revision'];
                continue;
            }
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
        $configuration = defined('BARBERLAND_POC_SUPPLIER_KEYS')
            ? BARBERLAND_POC_SUPPLIER_KEYS[$supplier] ?? null
            : (defined('BARBERLAND_POC_SUPPLIER_SECRET') ? BARBERLAND_POC_SUPPLIER_SECRET : null);
        return $this->send(self::origin($supplier), $method, self::PREFIX . $endpoint, $payload, $configuration);
    }

    public function stagingHealth(): array
    {
        $health = $this->stagingRequest('health', 4096);
        if (($health['role'] ?? '') !== 'supplier' || ($health['origin'] ?? '') !== StagingLink::SUPPLIER
            || ($health['mode'] ?? '') !== 'staging-health') {
            throw new \RuntimeException('Staging supplier identity mismatch.');
        }
        return $health;
    }

    public function stagingCatalogue(): array
    {
        $catalogue = $this->stagingRequest('catalog', 1048576);
        if (($catalogue['origin'] ?? null) !== StagingLink::SUPPLIER || ($catalogue['source_id'] ?? null) !== StagingLink::SOURCE
            || !is_array($catalogue['items'] ?? null)) {
            throw new \RuntimeException('Staging catalogue identity mismatch.');
        }
        foreach ($catalogue['items'] as $key => $item) {
            if (!is_array($item) || !is_int($item['id'] ?? null) || ($item['product_id'] ?? null) !== $item['id']
                || $key !== CatalogueContract::key(StagingLink::SOURCE, $item['id'])
                || ($item['supplier_id'] ?? null) !== StagingLink::SOURCE
                || !is_int($item['quantity'] ?? null) || $item['quantity'] < 0
                || !is_int($item['cost_minor'] ?? null) || $item['cost_minor'] < 0 || !is_string($item['name'] ?? null)) {
                throw new \RuntimeException('Staging catalogue item is invalid.');
            }
        }
        return $catalogue['items'];
    }

    public function stagingPilot(string $operation, array $body): array
    {
        if (!in_array($operation, ['reserve', 'commit', 'cancel'], true)) {
            throw new \InvalidArgumentException('Unknown staging operation.');
        }
        $endpoint = 'pilot/' . $operation;
        try {
            return $this->stagingRequest($endpoint, 4096, $body);
        } catch (LocalSupplierTransportFailure) {
            // Staging writes use stable references. A lost response can follow a committed Woo write.
            return $this->stagingRequest($endpoint, 4096, $body);
        }
    }

    private function stagingRequest(string $endpoint, int $responseLimit, ?array $payload = null): array
    {
        if (!StagingLink::role('hub') || !is_ssl() || !defined('BARBERLAND_STAGING_LINK_KEY')
            || !is_array(BARBERLAND_STAGING_LINK_KEY)) {
            throw new \RuntimeException('Staging transport unavailable.');
        }
        return $this->send(StagingLink::SUPPLIER, $payload === null ? 'GET' : 'POST',
            self::PREFIX . $endpoint, $payload, BARBERLAND_STAGING_LINK_KEY, $responseLimit);
    }

    private function send(string $origin, string $method, string $route, ?array $payload, mixed $configuration, ?int $httpsResponseLimit = null): array
    {
        ['key_id' => $keyId, 'secret' => $secret] = self::credentials($configuration);
        $body = $payload === null ? '' : wp_json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(16));
        $signature = Protocol::signature($method, $route, $body, $timestamp, $nonce, $keyId, $secret);
        $args = [
            'method' => $method, 'body' => $body, 'redirection' => 0, 'timeout' => 12,
            'headers' => [
                'Content-Type' => 'application/json',
                'X-BL-Key-Id' => $keyId,
                'X-BL-Timestamp' => $timestamp,
                'X-BL-Nonce' => $nonce,
                'X-BL-Signature' => $signature,
            ],
        ];
        $url = $origin . '/wp-json' . $route;
        $response = $httpsResponseLimit !== null
            ? wp_safe_remote_request($url, $args + ['sslverify' => true, 'limit_response_size' => $httpsResponseLimit])
            : wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            throw new LocalSupplierTransportFailure($httpsResponseLimit === null
                ? 'Local supplier transport failed.'
                : 'Dobavljačev odgovor nije stigao preko HTTPS-a.');
        }
        $status = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true, 512, JSON_THROW_ON_ERROR);
        if ($status === 409 && ($data['code'] ?? null) === 'bl_conflict') {
            $message = is_string($data['message'] ?? null) ? $data['message'] : '';
            $reason = $data['data']['reason'] ?? match ($message) {
                'Insufficient supplier inventory.' => ReservationConflict::STOCK,
                'Purchase price changed.' => ReservationConflict::PRICE,
                'Reference conflict or inactive reservation.' => ReservationConflict::INACTIVE,
                'Unknown reservation.' => ReservationConflict::UNKNOWN,
                default => '',
            };
            throw new LocalSupplierConflict($message, is_string($reason) ? $reason : '');
        }
        if ($status !== 200 || !is_array($data)) {
            throw new \RuntimeException('Local supplier returned an invalid response.');
        }
        return $data;
    }

    private static function credentials(mixed $configuration): array
    {
        if (is_string($configuration)) {
            $configuration = ['key_id' => 'local-peer', 'secret' => $configuration];
        }
        if (!is_array($configuration) || !Protocol::validKeyId($configuration['key_id'] ?? null)
            || !Protocol::validSecret($configuration['secret'] ?? null)) {
            throw new \InvalidArgumentException('Invalid local supplier credentials.');
        }
        return $configuration;
    }
}
