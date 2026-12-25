<?php
declare(strict_types=1);
namespace Barberland\Poc;

final class ReservationConflict extends \DomainException
{
    public const STOCK = 'insufficient_stock';
    public const PRICE = 'purchase_price_changed';
    public const INACTIVE = 'reservation_inactive';
    public const UNKNOWN = 'reservation_unknown';
    public const REFERENCE = 'reservation_reference_conflict';

    public function __construct(public readonly string $reason, string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}

/** Local POC protocol. These endpoints are deliberately unavailable outside loopback. */
final class Protocol
{
    private const CLOCK_SKEW = 60;
    private const NONCE_PREFIX = '_bl_poc_nonce_';
    private const MAX_BODY_BYTES = 2000000;

    public static function role(string $role): bool
    {
        return local_only() && defined('BARBERLAND_POC_ROLE') && BARBERLAND_POC_ROLE === $role
            && (($role === 'supplier' && defined('BARBERLAND_POC_INCOMING_KEYS'))
                || (defined('BARBERLAND_POC_SHARED_SECRET') && self::validSecret(BARBERLAND_POC_SHARED_SECRET)));
    }

    public static function permission(\WP_REST_Request $r): bool|\WP_Error
    {
        $role = defined('BARBERLAND_POC_ROLE') ? BARBERLAND_POC_ROLE : '';
        if (!is_string($role) || !self::role($role)) {
            return new \WP_Error('bl_offline', 'Local protocol unavailable.', ['status' => 403]);
        }
        $now = time();
        $keyId = $r->get_header('x-bl-key-id') ?? '';
        return self::authenticate($r, $keyId, self::incomingSecret($role, $keyId, $now), $now);
    }

    public static function stagingPermission(\WP_REST_Request $r): bool|\WP_Error
    {
        if (!StagingLink::role('supplier') || !is_ssl() || !defined('BARBERLAND_STAGING_LINK_KEYS')) {
            return new \WP_Error('bl_offline', 'Staging transport unavailable.', ['status' => 403]);
        }
        $now = time();
        $keyId = $r->get_header('x-bl-key-id') ?? '';
        return self::authenticate($r, $keyId, self::keyFromRing(BARBERLAND_STAGING_LINK_KEYS, $keyId, $now), $now);
    }

    private static function authenticate(\WP_REST_Request $r, string $keyId, ?string $secret, int $now): bool|\WP_Error
    {
        $time = $r->get_header('x-bl-timestamp') ?? '';
        $nonce = $r->get_header('x-bl-nonce') ?? '';
        $sig = $r->get_header('x-bl-signature') ?? '';
        if ($secret === null || !preg_match('/^\d{10}$/D', $time) || abs($now - (int)$time) > self::CLOCK_SKEW
            || !preg_match('/^[a-f0-9]{32}$/D', $nonce) || !preg_match('/^[a-f0-9]{64}$/D', $sig)) {
            return new \WP_Error('bl_auth', 'Invalid authentication.', ['status' => 401]);
        }
        // Queries are not accepted: all mutable input is signed in the raw JSON body.
        if ($r->get_query_params()) return new \WP_Error('bl_query','Query arguments are not supported.', ['status'=>400]);
        $body = $r->get_body();
        if (strlen($body) > self::MAX_BODY_BYTES) {
            return new \WP_Error('bl_input', 'Payload too large.', ['status' => 413]);
        }
        $expected = self::signature($r->get_method(), $r->get_route(), $body, $time, $nonce, $keyId, $secret);
        if (!hash_equals($expected, $sig)) {
            return new \WP_Error('bl_auth', 'Invalid authentication.', ['status' => 401]);
        }
        global $wpdb;
        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %d, 'no')",
            self::NONCE_PREFIX . hash('sha256', $nonce),
            $now
        ));
        if ($inserted === false) {
            return new \WP_Error('bl_retry', 'Authentication storage unavailable.', ['status' => 503]);
        }
        if ($inserted !== 1) {
            return new \WP_Error('bl_replay', 'Nonce already used.', ['status' => 409]);
        }
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS SIGNED) < %d",
            $wpdb->esc_like(self::NONCE_PREFIX) . '%',
            $now - 2 * self::CLOCK_SKEW
        ));
        return true;
    }

    private static function incomingSecret(string $role, string $keyId, int $now): ?string
    {
        if ($role !== 'supplier' || !defined('BARBERLAND_POC_INCOMING_KEYS')) {
            return $keyId === 'local-peer' ? BARBERLAND_POC_SHARED_SECRET : null;
        }
        return self::keyFromRing(BARBERLAND_POC_INCOMING_KEYS, $keyId, $now);
    }

    private static function keyFromRing(mixed $entries, string $keyId, int $now): ?string
    {
        if (!is_array($entries) || count($entries) < 1 || count($entries) > 2) {
            return null;
        }
        $active = 0;
        $secrets = [];
        $selected = null;
        foreach ($entries as $id => $entry) {
            if (!self::validKeyId($id) || !is_array($entry) || !array_key_exists('expires_at', $entry)) {
                return null;
            }
            $secret = $entry['secret'] ?? null;
            $expiry = $entry['expires_at'];
            if (!self::validSecret($secret) || in_array($secret, $secrets, true)
                || ($expiry !== null && (!is_int($expiry) || $expiry < 1))) {
                return null;
            }
            $secrets[] = $secret;
            $active += (int)($expiry === null);
            if ($id === $keyId && ($expiry === null || $now < $expiry)) {
                $selected = $secret;
            }
        }
        return $active === 1 ? $selected : null;
    }

    public static function validKeyId(mixed $id): bool
    {
        return is_string($id) && preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', $id) === 1;
    }

    public static function validSecret(mixed $secret): bool
    {
        return is_string($secret) && strlen($secret) >= 32;
    }

    public static function signature(string $method, string $route, string $body, string $time, string $nonce, string $keyId, string $secret): string
    {
        $canonical = implode("\n", [$method, $route, hash('sha256', $body), $time, $nonce, $keyId]);
        return hash_hmac('sha256', $canonical, $secret);
    }

    public static function route(string $namespace,string $path,string $methods,callable $handler,?callable $permission = null): void
    {
        register_rest_route($namespace,$path,['methods'=>$methods,'permission_callback'=>$permission ?? [self::class,'permission'],'callback'=>static function(\WP_REST_Request $r) use($handler) {
            try {
                $body=$r->get_body()===''?[]:json_decode($r->get_body(),true,32,JSON_THROW_ON_ERROR);
                if (!is_array($body)) throw new \InvalidArgumentException('JSON object required.');
                return rest_ensure_response($handler($body,$r));
            } catch (\InvalidArgumentException|\JsonException $e) {return new \WP_Error('bl_input',$e->getMessage(),['status'=>400]);}
              catch (ReservationConflict $e) {return new \WP_Error('bl_conflict',$e->getMessage(),['status'=>409, 'reason'=>$e->reason]);}
              catch (\DomainException $e) {return new \WP_Error('bl_conflict',$e->getMessage(),['status'=>409]);}
              catch (\Throwable $e) {return new \WP_Error('bl_retry','Local operation interrupted; retry the same reference.',['status'=>503]);}
        }]);
    }

    public static function reference(mixed $value): string
    {
        if (!is_string($value)||!preg_match('/^[a-zA-Z0-9_-]{8,100}$/D',$value)) throw new \InvalidArgumentException('Invalid reference.');
        return $value;
    }

    public static function cart(mixed $value, ?bool $selected = null): array
    {
        $selected ??= CatalogueContract::enabled();
        if (!is_array($value) || !$value || (!$selected && count($value) > 5)) {
            throw new \InvalidArgumentException('Invalid cart.');
        }
        $fixtures = $selected ? [] : Fixtures::catalogue();
        foreach ($value as $sku => $qty) {
            if (!is_string($sku) || ($selected ? !CatalogueContract::validKey($sku) : !isset($fixtures[$sku]))
                || !is_int($qty) || $qty < 1 || (!$selected && $qty > 5)) {
                throw new \InvalidArgumentException('Invalid product or quantity.');
            }
        }
        ksort($value);
        return $value;
    }

    public static function deliveryAddress(mixed $value): array
    {
        if (!is_array($value)) {
            throw new \InvalidArgumentException('Dostavna adresa nije valjana.');
        }
        $limits = [
            'first_name' => 100, 'last_name' => 100, 'company' => 200,
            'address_1' => 200, 'address_2' => 200, 'city' => 120,
            'postcode' => 12, 'state' => 30, 'country' => 2, 'phone' => 40,
        ];
        $required = ['first_name', 'last_name', 'address_1', 'city', 'postcode', 'country', 'phone'];
        $address = [];
        foreach ($limits as $field => $limit) {
            $input = $value[$field] ?? '';
            if (!is_string($input) || strlen($input) > $limit) {
                throw new \InvalidArgumentException('Dostavna adresa sadrži nevaljano polje.');
            }
            $address[$field] = sanitize_text_field($input);
            if ($address[$field] === '' && in_array($field, $required, true)) {
                throw new \InvalidArgumentException('Dovrši obavezna polja dostavne adrese.');
            }
        }
        if ($address['country'] !== 'HR') {
            throw new \InvalidArgumentException('Ova dostava dostupna je za adrese u Hrvatskoj.');
        }
        return $address;
    }
}
