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

    public function request(string $method, string $endpoint, ?array $payload = null): array
    {
        if (!defined('BARBERLAND_POC_SUPPLIER_SECRET') || strlen(BARBERLAND_POC_SUPPLIER_SECRET) < 32) {
            throw new \RuntimeException('Local supplier key is missing.');
        }
        $route = self::PREFIX . $endpoint;
        $body = $payload === null ? '' : wp_json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(16));
        $signature = hash_hmac('sha256', implode("\n", [
            $method, $route, hash('sha256', $body), $timestamp, $nonce, 'local-peer',
        ]), BARBERLAND_POC_SUPPLIER_SECRET);
        $response = wp_remote_request(self::ORIGIN . '/wp-json' . $route, [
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
