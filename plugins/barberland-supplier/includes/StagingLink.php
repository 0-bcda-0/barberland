<?php
declare(strict_types=1);

namespace Barberland\Poc;

/** Izričito uključena provjera veze na odobrenom paru instalacija. */
final class StagingLink
{
    public const HUB = 'https://barberland.hr';
    public const SUPPLIER = 'https://staging.nishman.hr';
    public const NAMESPACE = 'barberland-supplier/v1';
    public const SOURCE = 'nishman-staging';
    public const CATALOGUE_OPTION = 'barberland_staging_selected_items';

    public static function role(string $role): bool
    {
        $origin = match ($role) {
            'hub' => self::HUB,
            'supplier' => self::SUPPLIER,
            default => '',
        };
        return $origin !== '' && defined('BARBERLAND_STAGING_LINK') && BARBERLAND_STAGING_LINK === true
            && rtrim(home_url('/'), '/') === $origin && rtrim(site_url('/'), '/') === $origin;
    }

    public static function registerSupplier(): void
    {
        Protocol::route(self::NAMESPACE, '/health', 'GET', static fn() => [
            'role' => 'supplier',
            'origin' => self::SUPPLIER,
            'mode' => 'staging-health',
        ], [Protocol::class, 'stagingPermission']);
        Protocol::route(self::NAMESPACE, '/catalog', 'GET', [self::class, 'catalogue'], [Protocol::class, 'stagingPermission']);
        foreach (['reserve', 'commit', 'cancel'] as $operation) {
            Protocol::route(self::NAMESPACE, '/pilot/' . $operation, 'POST',
                static fn(array $body) => self::pilotOperation($operation, $body), [Protocol::class, 'stagingPermission']);
        }
    }

    public static function catalogue(): array
    {
        $selected = CatalogueContract::selection(self::SOURCE, get_option(self::CATALOGUE_OPTION, []));
        return [
            'origin' => self::SUPPLIER,
            'source_id' => self::SOURCE,
            'items' => array_map([SelectedCatalogue::class, 'snapshot'], $selected),
        ];
    }

    public static function pilotOperation(string $operation, array $body): array
    {
        $reference = Protocol::reference($body['reference'] ?? null);
        if (!preg_match('/^bl-stage-[a-f0-9]{32}$/D', $reference)) {
            throw new \InvalidArgumentException('Invalid staging order reference.');
        }
        if ($operation === 'reserve') {
            $cart = Protocol::cart($body['cart'] ?? null, true);
            if (count($cart) !== 1 || reset($cart) > 5) {
                throw new \InvalidArgumentException('Staging test permits one selected article and up to five units.');
            }
        }
        if ($operation === 'commit') {
            $cod = $body['cod_minor'] ?? null;
            if (!is_int($cod) || $cod < 1 || $cod > Money::MAX_ORDER_MINOR) {
                throw new \InvalidArgumentException('Invalid staging COD amount.');
            }
            $body = ['reference' => $reference, 'instruction' => ['mode' => 'DIRECT_TO_CUSTOMER', 'cod_minor' => $cod]];
        }
        $record = self::withoutNotifications(static function () use ($operation, $body): array {
            $api = new SupplierApi(true);
            return match ($operation) {
                'reserve' => $api->reserve($body),
                'commit' => $api->commit($body),
                'cancel' => $api->cancel($body),
                default => throw new \InvalidArgumentException('Unknown staging operation.'),
            };
        });
        return array_intersect_key($record, array_flip(['reference', 'status', 'woo_order_id', 'cart', 'instruction']));
    }

    public static function withoutNotifications(callable $work): mixed
    {
        $noMail = static fn() => true;
        $noIntegration = static fn() => new \WP_Error('bl_staging_offline', 'External HTTP disabled for the staging test.');
        add_filter('pre_wp_mail', $noMail, PHP_INT_MAX);
        add_filter('pre_http_request', $noIntegration, PHP_INT_MAX);
        add_filter('woocommerce_webhook_should_deliver', '__return_false', PHP_INT_MAX);
        add_filter('woocommerce_defer_transactional_emails', '__return_false', PHP_INT_MAX);
        try {
            return $work();
        } finally {
            remove_filter('pre_wp_mail', $noMail, PHP_INT_MAX);
            remove_filter('pre_http_request', $noIntegration, PHP_INT_MAX);
            remove_filter('woocommerce_webhook_should_deliver', '__return_false', PHP_INT_MAX);
            remove_filter('woocommerce_defer_transactional_emails', '__return_false', PHP_INT_MAX);
        }
    }
}
