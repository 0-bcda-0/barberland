<?php
declare(strict_types=1);

namespace Barberland\Poc;

/** Shared local storefront configuration. Nothing is enabled outside a prepared peer. */
final class Shop
{
    public static function register(): void
    {
        foreach ([
            'woocommerce_coming_soon' => 'no',
            'woocommerce_enable_guest_checkout' => 'yes',
            'woocommerce_enable_checkout_login_reminder' => 'no',
            'woocommerce_enable_signup_and_login_from_checkout' => 'no',
            'woocommerce_default_country' => 'HR',
            'woocommerce_shipping_debug_mode' => 'yes',
            'woocommerce_calc_taxes' => 'no',
            'woocommerce_enable_coupons' => 'no',
            'woocommerce_manage_stock' => 'yes',
            'woocommerce_hold_stock_minutes' => '5',
            'woocommerce_ship_to_destination' => 'billing_only',
            'woocommerce_ship_to_countries' => '',
            'woocommerce_allowed_countries' => 'specific',
            'woocommerce_specific_allowed_countries' => ['HR'],
        ] as $option => $value) {
            add_filter('pre_option_' . $option, static fn() => $value);
        }
        add_filter('woocommerce_shipping_methods', static function (): array {
            require_once __DIR__ . '/Shipping.php';
            return ['barberland_poc' => Shipping::class];
        });
        // The copied store may have a cached count of zero shipping methods.
        add_filter('pre_transient_wc_shipping_method_count', static fn() => [
            'legacy' => 1, 'enabled' => 0, 'disabled' => 0,
            'version' => \WC_Cache_Helper::get_transient_version('shipping'),
        ]);
        add_action('template_redirect', [self::class, 'products'], 2);
        // Classic Woo checkout is the only supported purchase entry point in this POC.
        add_filter('rest_pre_dispatch', static function ($result, $server, \WP_REST_Request $request) {
            if (preg_match('~^/wc/store/v\d+/checkout(?:/|$)~', $request->get_route())) {
                return new \WP_Error('bl_classic_checkout', 'Koristite klasičnu lokalnu Woo blagajnu.', ['status' => 403]);
            }
            return $result;
        }, 10, 3);

        if (Protocol::role('supplier')) {
            add_filter('woocommerce_is_purchasable', static fn($allowed, $product) => $allowed && $product->get_meta('_bl_supplier_fixture') !== '', 100, 2);
            add_filter('pre_option_woocommerce_cod_settings', static fn() => [
                'enabled' => 'yes', 'title' => 'Pouzeće — testna kupnja',
                'description' => 'Lokalna dobavljačeva kupnja.', 'enable_for_methods' => [], 'enable_for_virtual' => 'yes',
            ]);
            add_filter('woocommerce_available_payment_gateways', static fn(array $gateways) => array_intersect_key($gateways, ['cod' => true]));
        }
    }

    public static function products(): void
    {
        if (!isset($_GET['bl_demo_shop'])) {
            return;
        }
        nocache_headers();
        $supplier = Protocol::role('supplier');
        echo '<!doctype html><html lang="hr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Lokalna probna trgovina</title></head><body style="font:1rem system-ui;max-width:48rem;margin:3rem auto;padding:0 1.25rem"><main>';
        echo '<h1>' . ($supplier ? 'Dobavljačeva probna trgovina' : 'Barberlandova probna trgovina') . '</h1><p>Za test koristi izmišljene podatke i adresu u Hrvatskoj.</p>';
        wc_print_notices();
        echo '<ul>';
        foreach (Fixtures::catalogue() as $sku => $fixture) {
            $id = wc_get_product_id_by_sku(($supplier ? 'SOURCE-' : 'REMOTE-') . $sku);
            $product = $id ? wc_get_product($id) : null;
            $owner = $supplier ? '_bl_supplier_fixture' : '_bl_remote_source';
            if (!$product || $product->get_meta($owner) !== $sku) {
                continue;
            }
            echo '<li style="margin-bottom:1.25rem">';
            echo wp_kses_post($product->get_image([72, 72]));
            printf(' <a href="%s">%s</a> · %s', esc_url($product->get_permalink()), esc_html($product->get_name()), wp_kses_post($product->get_price_html()));
            if ($product->is_in_stock()) {
                printf(' · <a href="%s">Dodaj u košaricu</a>', esc_url(add_query_arg('add-to-cart', $id, home_url('/?bl_demo_shop=1'))));
            } else {
                echo ' · Nema na zalihi';
            }
            echo '</li>';
        }
        echo '</ul><a href="' . esc_url(wc_get_checkout_url()) . '">Na blagajnu</a></main></body></html>';
        exit;
    }
}
