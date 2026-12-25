<?php
declare(strict_types=1);

namespace Barberland\Poc;

/** Klasična Woo blagajna odvojena od javne košarice jednokratnim pozivnicama. */
final class HostedCheckout
{
    public const GATEWAY = 'barberland_hosted_test_cod';
    private const SESSION = 'bl_hosted_checkout';

    public static function register(): void
    {
        add_filter('woocommerce_payment_gateways', static function (array $gateways): array {
            require_once __DIR__ . '/HostedCheckoutGateway.php';
            $gateways[] = HostedCheckoutGateway::class;
            return $gateways;
        });
        add_filter('woocommerce_available_payment_gateways', static function (array $gateways): array {
            return self::active() ? array_intersect_key($gateways, [self::GATEWAY=>true])
                : array_diff_key($gateways, [self::GATEWAY=>true]);
        });
        add_filter('woocommerce_is_purchasable', static fn($allowed, $product) =>
            self::owns($product) ? $product->get_status() === 'draft' : $allowed, 110, 2);
        add_filter('woocommerce_product_is_in_stock', static fn($allowed, $product) =>
            self::owns($product) || $allowed, 110, 2);
        add_filter('woocommerce_product_get_manage_stock', static fn($manage, $product) =>
            self::owns($product) ? false : $manage, 110, 2);
        add_filter('woocommerce_get_checkout_url', static fn($url) =>
            self::active() ? add_query_arg('bl_test_checkout', '1', home_url('/')) : $url);
        add_filter('woocommerce_is_checkout', static fn($value) => self::active() || $value);
        add_filter('woocommerce_coupons_enabled', static fn($enabled) => self::active() ? false : $enabled);
        add_filter('woocommerce_cart_needs_payment', static fn($needs) => self::active() || $needs);
        add_filter('woocommerce_order_needs_payment', static fn($needs, $order) =>
            self::active() && $order->get_payment_method() === self::GATEWAY ? true : $needs, 10, 2);
        add_filter('pre_option_woocommerce_enable_guest_checkout', static fn($value) => self::active() ? 'yes' : $value);
        add_filter('woocommerce_cart_needs_shipping', static fn($needs) => self::active() ? false : $needs);
        add_action('woocommerce_cart_calculate_fees', static function ($cart): void {
            if (self::active() && Money::parse((string)$cart->get_subtotal()) <= Fixtures::config()['free_above_minor']) {
                $cart->add_fee('Probna dostava', Money::decimal(Fixtures::config()['shipping_minor']), false);
            }
        });
        add_filter('woocommerce_can_reduce_order_stock', static fn($allow, $order) =>
            $order->get_payment_method() === self::GATEWAY ? false : $allow, 10, 2);
        add_filter('woocommerce_order_hold_stock_minutes', static fn($minutes, $order) =>
            $order->get_payment_method() === self::GATEWAY ? 0 : $minutes, 10, 2);
        add_action('woocommerce_before_checkout_process', [self::class,'begin']);
        add_filter('woocommerce_checkout_posted_data', [self::class,'buyer']);
        add_filter('woocommerce_create_order', [self::class,'existing']);
        add_action('woocommerce_checkout_create_order', [self::class,'identify']);
        add_action('woocommerce_checkout_order_created', [self::class,'remember']);
        add_action('template_redirect', [self::class,'page'], -50);
    }

    public static function invite(string $sku, bool $interrupt): string
    {
        $entry = (new HostedPilot())->state()['catalogue'][$sku] ?? throw new \DomainException('Najprije sinkroniziraj odabranu staging skicu.');
        $key = bin2hex(random_bytes(24));
        $grant = ['reference'=>'bl-stage-' . substr(hash('sha256', $key), 0, 32),
            'sku'=>$sku, 'product_id'=>$entry['hub_id'], 'interrupt'=>$interrupt, 'order_id'=>0];
        set_transient(self::transient($key), $grant, 30 * MINUTE_IN_SECONDS);
        return add_query_arg('bl_test_invite', $key, home_url('/'));
    }

    private static function transient(string $key): string
    {
        return 'bl_invite_' . hash('sha256', $key);
    }

    public static function active(): ?array
    {
        if (!StagingLink::role('hub') || !is_ssl() || !function_exists('WC') || !WC()->session) {
            return null;
        }
        $key = WC()->session->get(self::SESSION);
        if (!is_string($key) || !preg_match('/^[a-f0-9]{48}$/D', $key)) {
            return null;
        }
        $grant = get_transient(self::transient($key));
        return is_array($grant) ? $grant : null;
    }

    private static function owns(\WC_Product $product): bool
    {
        $grant = self::active();
        return $grant && $product->get_id() === $grant['product_id'] && $product->get_meta(HostedPilot::PRODUCT_KEY) === $grant['sku'];
    }

    public static function begin(): void
    {
        $grant = self::active();
        if (!$grant) {
            return;
        }
        global $wpdb;
        $lock = 'bl-checkout-' . substr(hash('sha256', DB_NAME . $grant['reference']), 0, 45);
        if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)', $lock)) !== 1) {
            throw new \RuntimeException('Ista proba već je u obradi.');
        }
        register_shutdown_function(static fn() => $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)));
        add_filter('pre_wp_mail', '__return_true', PHP_INT_MAX);
        add_filter('woocommerce_webhook_should_deliver', '__return_false', PHP_INT_MAX);
        add_filter('woocommerce_defer_transactional_emails', '__return_false', PHP_INT_MAX);
        add_filter('pre_http_request', static function ($pre, $args, string $url) {
            $base = StagingLink::SUPPLIER . '/wp-json/' . StagingLink::NAMESPACE;
            return in_array($url, [$base . '/catalog', $base . '/pilot/reserve', $base . '/pilot/commit'], true)
                ? $pre : new \WP_Error('bl_hosted_test', 'Vanjski pozivi su isključeni za ovu probu.');
        }, PHP_INT_MAX, 3);
    }

    public static function buyer(array $data): array
    {
        if (!self::active()) {
            return $data;
        }
        return array_replace($data, [
            'billing_first_name'=>'Barberland', 'billing_last_name'=>'Test',
            'billing_address_1'=>'Probna ulica 1', 'billing_address_2'=>'', 'billing_company'=>'',
            'billing_city'=>'Zagreb', 'billing_country'=>'HR', 'billing_state'=>'HR-21', 'billing_postcode'=>'10000',
            'billing_email'=>'barberland-checkout@example.invalid', 'billing_phone'=>'000000000',
            'ship_to_different_address'=>0, 'createaccount'=>0, 'order_comments'=>'', 'payment_method'=>self::GATEWAY,
        ]);
    }

    public static function existing($id)
    {
        $grant = self::active();
        return $grant && $grant['order_id'] > 0 ? $grant['order_id'] : $id;
    }

    public static function identify(\WC_Order $order): void
    {
        $grant = self::active();
        if (!$grant) {
            return;
        }
        $order->set_customer_id(0);
        $order->set_created_via('barberland-staging-checkout');
        $order->set_status('bl-poc');
        $order->update_meta_data('_barberland_origin', 'barberland');
        $order->update_meta_data('_bl_hosted_pilot_ref', $grant['reference']);
        foreach ($order->get_items('fee') as $id => $fee) {
            if ($fee->get_name() === 'Probna dostava') {
                $shipping = new \WC_Order_Item_Shipping();
                $shipping->set_method_title('Probna dostava');
                $shipping->set_total($fee->get_total());
                $order->remove_item($id);
                $order->add_item($shipping);
            }
        }
    }

    public static function remember(\WC_Order $order): void
    {
        $grant = self::active();
        if ($grant && $order->get_meta('_bl_hosted_pilot_ref') === $grant['reference']) {
            $grant['order_id'] = $order->get_id();
            set_transient(self::transient(WC()->session->get(self::SESSION)), $grant, 30 * MINUTE_IN_SECONDS);
        }
    }

    public static function page(): void
    {
        if (!isset($_GET['bl_test_invite']) && !isset($_GET['bl_test_checkout']) && !isset($_GET['bl_test_receipt'])) {
            return;
        }
        nocache_headers();
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');
        if (isset($_GET['bl_test_invite'])) {
            $raw = $_GET['bl_test_invite'];
            $key = is_string($raw) ? wp_unslash($raw) : '';
            $grant = preg_match('/^[a-f0-9]{48}$/D', $key) ? get_transient(self::transient($key)) : false;
            if (!is_array($grant) || is_user_logged_in() || !WC()->cart->is_empty()) {
                wp_die('Pozivnica nije valjana ili košarica već ima sadržaj.', '', ['response'=>403]);
            }
            WC()->session->set_customer_session_cookie(true);
            WC()->session->set(self::SESSION, $key);
            if (!WC()->cart->add_to_cart($grant['product_id'], 1)) {
                wp_die('Probni artikl nije dodan u Woo košaricu.', '', ['response'=>409]);
            }
            wp_safe_redirect(wc_get_checkout_url(), 303);
            exit;
        }
        $grant = self::active();
        if (!$grant) {
            wp_die('Potrebna je važeća pozivnica za probnu blagajnu.', '', ['response'=>403]);
        }
        echo '<!doctype html><html lang="hr"><head><meta charset="utf-8"><title>Probna blagajna</title></head><body><main>';
        if (isset($_GET['bl_test_receipt'])) {
            $pilot = new HostedPilot();
            if (isset($_POST['bl_cancel'])) {
                check_admin_referer('bl_cancel_' . $grant['reference']);
                $pilot->cancel($grant['reference']);
            }
            $record = $pilot->state()['orders'][$grant['reference']] ?? [];
            printf('<h1>Probni Woo nalog #%d</h1><p>Dobavljački nalog #%d</p><p>Stanje: %s</p>',
                $grant['order_id'], $record['supplier_order_id'] ?? 0, esc_html($record['stage'] ?? 'nepotvrđen'));
            if (($record['stage'] ?? '') === 'checkout_confirmed') {
                echo '<form method="post">';
                wp_nonce_field('bl_cancel_' . $grant['reference']);
                echo '<button name="bl_cancel" value="1">Otkaži ovu probu</button></form>';
            }
            if (isset($record['stock_released'])) {
                printf('<p>Zaliha nakon otkaza: %d</p>', $record['stock_released']);
            }
        } else {
            echo '<h1>Barberland probna blagajna</h1>';
            echo do_shortcode('[woocommerce_checkout]');
        }
        echo '</main></body></html>';
        exit;
    }
}
