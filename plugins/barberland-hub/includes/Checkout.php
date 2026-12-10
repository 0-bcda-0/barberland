<?php
declare(strict_types=1);

namespace Barberland\Poc;

final class Checkout
{
    public static function register(): void
    {
        add_filter('woocommerce_payment_gateways', static function (array $gateways): array {
            $gateways[] = CheckoutGateway::class;
            return $gateways;
        });
        add_filter('woocommerce_available_payment_gateways', static fn(array $gateways) => array_intersect_key($gateways, ['barberland_poc_cod' => true]));
        add_filter('woocommerce_is_purchasable', static function (bool $allowed, \WC_Product $product): bool {
            return $product->get_meta('_bl_remote_source') !== '' && $product->get_status() === 'publish' && $product->get_price() !== '';
        }, 100, 2);
        add_filter('woocommerce_payment_complete_reduce_order_stock', static function (bool $allow, int $id): bool {
            $order = wc_get_order($id);
            return $allow && (!$order || $order->get_payment_method() !== 'barberland_poc_cod');
        }, 10, 2);
        add_filter('woocommerce_can_reduce_order_stock', static fn(bool $allow, \WC_Order $order) => $order->get_payment_method() !== 'barberland_poc_cod' && $allow, 10, 2);
        add_filter('woocommerce_order_hold_stock_minutes', static fn(int $minutes, \WC_Order $order) => $order->get_payment_method() === 'barberland_poc_cod' ? 0 : $minutes, 10, 2);
        add_filter('woocommerce_cart_needs_payment', '__return_true');
        add_action('woocommerce_review_order_before_submit', [self::class, 'preview']);
        add_action('woocommerce_checkout_create_order', [self::class, 'identify'], 10, 2);
        add_action('template_redirect', [self::class, 'pendingPage'], 1);
        add_action('woocommerce_thankyou_barberland_poc_cod', [self::class, 'receipt']);
    }

    private static function cart(iterable $items): array
    {
        $cart = [];
        foreach ($items as $item) {
            $product = $item instanceof \WC_Order_Item_Product ? $item->get_product() : $item['data'];
            $quantity = $item instanceof \WC_Order_Item_Product ? $item->get_quantity() : $item['quantity'];
            $sku = $product ? $product->get_meta('_bl_remote_source') : '';
            $cart[$sku] = ($cart[$sku] ?? 0) + $quantity;
        }
        return Protocol::cart($cart);
    }

    public static function preview(): void
    {
        try {
            $cart = self::cart(WC()->cart->get_cart());
            $plan = HubApi::quote((new HubApi())->listing()['catalogue'], $cart);
            self::packages($plan);
            echo '<input type="hidden" name="bl_offer" value="' . esc_attr(hash('sha256', wp_json_encode($plan))) . '">';
            echo '<input type="hidden" name="bl_attempt" value="' . esc_attr(wp_generate_uuid4()) . '">';
        } catch (\DomainException|\InvalidArgumentException $error) {
            echo '<p>' . esc_html($error->getMessage()) . '</p>';
        }
    }

    private static function packages(array $plan): void
    {
        echo '<p><strong>Isporuka i pouzeće po paketu</strong></p><ul>';
        foreach ($plan['packages'] as $package) {
            $label = $package['mode'] === 'direct' ? 'Izravna dostava' : 'Objedinjena dostava';
            printf('<li>%s · %s € · %s radnih dana</li>', esc_html($label), esc_html(Money::decimal($package['cod_minor'])), esc_html(implode('–', $package['delivery_business_days'])));
        }
        echo '</ul>';
    }

    public static function identify(\WC_Order $order, array $data): void
    {
        if (($data['payment_method'] ?? '') !== 'barberland_poc_cod') {
            throw new \DomainException('Odaberite pouzeće za lokalnu probnu kupnju.');
        }
        $attempt = sanitize_text_field(wp_unslash($_POST['bl_attempt'] ?? ''));
        if (!wp_is_uuid($attempt, 4)) {
            throw new \DomainException('Osvježite pregled dostave prije potvrde.');
        }
        $order->set_status('bl-wait');
        $order->update_meta_data('_barberland_poc', '1');
        $order->update_meta_data('_barberland_poc_role', 'customer');
        $order->update_meta_data('_barberland_origin', 'barberland');
        $order->update_meta_data('_barberland_poc_reservation', 'checkout-' . $attempt);
    }

    public static function submit(\WC_Order $order): array
    {
        if (!$order->has_status('bl-wait') || $order->get_meta('_barberland_poc') !== '1') {
            throw new \DomainException('Ovaj nalog nije dostupan za probnu kupnju.');
        }
        $offer = sanitize_text_field(wp_unslash($_POST['bl_offer'] ?? ''));
        if (!preg_match('/^[a-f0-9]{64}$/D', $offer)) {
            throw new \DomainException('Ponovno pregledajte plan dostave.');
        }
        (new HubApi())->queue([
            'reference' => $order->get_meta('_barberland_poc_reservation'),
            'cart' => self::cart($order->get_items()),
            'expected_plan_hash' => $offer,
        ], $order);
        return ['result' => 'success', 'redirect' => self::statusUrl($order)];
    }

    private static function statusUrl(\WC_Order $order): string
    {
        return add_query_arg(['bl_checkout' => $order->get_id(), 'key' => $order->get_order_key()], home_url('/'));
    }

    public static function pendingPage(): void
    {
        if (!isset($_GET['bl_checkout']) && !is_wc_endpoint_url('order-received')) {
            return;
        }
        $id = absint($_GET['bl_checkout'] ?? get_query_var('order-received'));
        $order = wc_get_order($id);
        if (!$order || $order->get_payment_method() !== 'barberland_poc_cod') {
            if (isset($_GET['bl_checkout'])) {
                wp_die('Narudžba nije pronađena.', '', ['response' => 404]);
            }
            return;
        }

        $key = sanitize_text_field(wp_unslash($_GET['key'] ?? ''));
        if (!hash_equals($order->get_order_key(), $key)
            || ($order->get_customer_id() && $order->get_customer_id() !== get_current_user_id())) {
            wp_die('Narudžba nije pronađena.', '', ['response' => 404]);
        }
        nocache_headers();
        $confirmed = $order->get_meta('_bl_remote_supplier_orders') && $order->has_status(['on-hold', 'processing', 'completed']);
        if ($confirmed) {
            if (isset($_GET['bl_checkout'])) {
                if (WC()->cart && WC()->cart->get_cart_hash() === $order->get_cart_hash()) {
                    WC()->cart->empty_cart();
                }
                wp_safe_redirect($order->get_checkout_order_received_url());
                exit;
            }
            return;
        }
        $cancelled = $order->has_status(['cancelled', 'failed']);
        $title = $cancelled ? 'Kupnja nije potvrđena' : 'Provjeravamo dostupnost';
        $message = $cancelled
            ? 'Dobavljač nije mogao potvrditi cijelu košaricu. Ništa nije naplaćeno.'
            : 'Završavamo provjeru zalihe za tvoju kupnju. Potvrda se otvara nakon što dobavljač potvrdi artikle.';
        echo '<!doctype html><html lang="hr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="referrer" content="no-referrer"><title>' . esc_html($title) . '</title>';
        if (!$cancelled) {
            echo '<meta http-equiv="refresh" content="3;url=' . esc_attr(self::statusUrl($order)) . '">';
        }
        echo '</head><body style="font:1rem system-ui;max-width:38rem;margin:10vh auto;padding:0 1.25rem"><main><h1>' . esc_html($title) . '</h1><p>' . esc_html($message) . '</p>';
        if ($cancelled) {
            echo '<a href="' . esc_url(wc_get_checkout_url()) . '">Vrati se na blagajnu</a>';
        } else {
            echo '<a href="' . esc_url(self::statusUrl($order)) . '">Osvježi status</a>';
        }
        echo '</main></body></html>';
        exit;
    }

    public static function receipt(int $id): void
    {
        $order = wc_get_order($id);
        $plan = $order ? $order->get_meta('_barberland_poc_plan') : null;
        if (is_array($plan)) {
            self::packages($plan);
        }
    }
}
