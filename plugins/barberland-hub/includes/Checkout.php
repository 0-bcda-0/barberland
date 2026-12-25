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
        // The bridge is fail-closed unless this selected-catalogue Hub verifies the mapping.
        add_filter('barberland_catalog_checkout_authorized', static function (bool $allowed, \WC_Product $product): bool {
            return CatalogueContract::enabled() && self::selectedPurchasable($product);
        }, 10, 2);
        add_filter('woocommerce_is_purchasable', static function (bool $allowed, \WC_Product $product): bool {
            $key = $product->get_meta('_bl_remote_source');
            if (CatalogueContract::enabled()) {
                return $allowed && self::selectedPurchasable($product);
            }
            return $key !== '' && $product->get_status() === 'publish' && $product->get_price() !== '';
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

    private static function selectedPurchasable(\WC_Product $product): bool
    {
        $key = $product->get_meta('_bl_remote_source');
        if (!is_string($key) || !CatalogueContract::validKey($key)) return false;
        $state = (new HubApi())->listing();
        if (!CatalogueContract::fresh($state,time())) return false;
        $entry = $state['catalogue'][$key] ?? null;
        return $entry && ($entry['hub_product_id'] ?? null) === $product->get_id()
            && $entry['quantity'] > 0 && $product->get_status() === 'publish'
            && CatalogueContract::matches((array) $product->get_meta('_bl_catalog_source'), $entry['origin'], $entry);
    }

    private static function cart(iterable $items): array
    {
        $cart = [];
        foreach ($items as $item) {
            $product = $item instanceof \WC_Order_Item_Product ? $item->get_product() : $item['data'];
            $quantity = $item instanceof \WC_Order_Item_Product ? $item->get_quantity() : $item['quantity'];
            $sku = $product ? $product->get_meta('_bl_remote_source') : '';
            if (CatalogueContract::enabled()) {
                $entry = (new HubApi())->listing()['catalogue'][$sku] ?? null;
                if (!$product || !$entry || !self::selectedPurchasable($product)) {
                    throw new \DomainException('Artikl nije povezan s odobrenim dobavljačem.');
                }
            }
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

    private static function packages(array $plan, array $shipments = []): void
    {
        echo '<p><strong>Isporuka i pouzeće po paketu</strong></p>';
        if ($shipments) {
            $delivered = count(array_filter($shipments, static fn (array $shipment): bool => $shipment['status'] === 'delivered'));
            printf('<p>Dostavljeno %d od %d paketa.</p>', $delivered, count($plan['packages']));
        }
        echo '<ul>';
        foreach ($plan['packages'] as $package) {
            $label = $package['mode'] === 'direct' ? 'Izravna dostava' : 'Objedinjena dostava';
            $shipment = $shipments[$package['reference_suffix']] ?? [];
            $status = $shipment['status'] ?? '';
            printf('<li>%s · %s € · %s radnih dana%s%s</li>', esc_html($label), esc_html(Money::decimal($package['cod_minor'])),
                esc_html(implode('–', $package['delivery_business_days'])),
                isset(ShipmentSimulation::STATUS_LABELS[$status]) ? ' · ' . esc_html(ShipmentSimulation::STATUS_LABELS[$status]) : '',
                isset($shipment['gls_parcel_number']) ? ' · GLS ' . esc_html($shipment['gls_parcel_number']) : '');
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
        $hub = new HubApi();
        $job = $hub->listing()['jobs'][$order->get_meta('_barberland_poc_reservation')] ?? [];
        if (isset($_POST['bl_package'])) {
            self::packageCancellation($order, $hub, $job);
        }
        if (isset($_POST['bl_cancel'])) {
            if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['bl_cancel'])), self::cancelNonce($order))) {
                wp_die('Zahtjev za otkaz nije valjan.', '', ['response' => 403]);
            }
            if (!self::canCancel($job)) {
                wp_die('Za otkaz ove narudžbe javi se Barberlandu.', '', ['response' => 409]);
            }
            try {
                $hub->event(['reference' => $job['reference'], 'event' => 'cancelling', 'cancelled_by_customer' => true]);
            } catch (\DomainException $error) {
                wp_die('Za otkaz ove narudžbe javi se Barberlandu.', '', ['response' => 409]);
            }
            wp_safe_redirect(self::statusUrl($order), 303);
            exit;
        }
        $confirmed = ($job['status'] ?? '') === 'committed' && ($job['woo_order_id'] ?? 0) === $id
            && $order->get_meta('_bl_remote_supplier_orders') && $order->has_status(['on-hold', 'processing', 'completed']);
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
        $cancelling = ($job['status'] ?? '') === 'cancelling';
        $title = $cancelled ? 'Kupnja nije potvrđena' : ($cancelling ? 'Otkaz je zatražen' : 'Provjeravamo dostupnost');
        $message = $cancelled
            ? 'Dobavljač nije mogao potvrditi cijelu košaricu. Ništa nije naplaćeno.'
            : 'Završavamo provjeru zalihe za tvoju kupnju. Potvrda se otvara nakon što dobavljač potvrdi artikle.';
        if ($cancelled && !empty($job['cancelled_by_customer'])) {
            $title = 'Narudžba je otkazana';
            $message = 'Tvoj zahtjev za otkaz je obrađen.';
        }
        if ($cancelling && !$cancelled) {
            $message = 'Potvrdu otkaza prikazat ćemo kad dobavljač oslobodi artikle.';
        }
        echo '<!doctype html><html lang="hr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="referrer" content="no-referrer"><title>' . esc_html($title) . '</title>';
        if (!$cancelled) {
            echo '<meta http-equiv="refresh" content="3;url=' . esc_attr(self::statusUrl($order)) . '">';
        }
        echo '</head><body style="font:1rem system-ui;max-width:38rem;margin:10vh auto;padding:0 1.25rem"><main><h1>' . esc_html($title) . '</h1><p>' . esc_html($message) . '</p>';
        if ($cancelled) {
            echo '<a href="' . esc_url(wc_get_checkout_url()) . '">Vrati se na blagajnu</a>';
        } else {
            echo '<a href="' . esc_url(self::statusUrl($order)) . '">Osvježi status</a>';
            self::cancelForm($order, $job);
        }
        echo '</main></body></html>';
        exit;
    }

    private static function packageNonce(\WC_Order $order, string $suffix): string
    {
        return 'bl_package_' . $order->get_id() . '_' . $order->get_order_key() . '_' . $suffix;
    }

    /** Two steps: preview the remaining packages, then confirm. Nothing changes on the first POST. */
    private static function packageCancellation(\WC_Order $order, HubApi $hub, array $job): void
    {
        $suffix = sanitize_text_field(wp_unslash($_POST['bl_package']));
        if (!preg_match('/^P[1-9][0-9]{0,2}$/D', $suffix)
            || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['bl_package_nonce'] ?? '')), self::packageNonce($order, $suffix))) {
            wp_die('Zahtjev za otkaz paketa nije valjan.', '', ['response' => 403]);
        }
        $requestId = sanitize_text_field(wp_unslash($_POST['bl_request'] ?? ''));
        if (isset($_POST['bl_confirm'])) {
            try {
                $hub->cancelPackage($job['reference'] ?? '', $suffix, $requestId);
            } catch (\DomainException|\InvalidArgumentException $error) {
                wp_die(esc_html($error->getMessage()), '', ['response' => 409]);
            }
            wp_safe_redirect(self::statusUrl($order), 303);
            exit;
        }
        $reason = PackageCancellation::refusal($job, $suffix);
        if ($reason !== null) {
            wp_die(esc_html($reason), '', ['response' => 409]);
        }
        $package = PackageCancellation::package($job, $suffix);
        $remaining = PackageCancellation::openCod($job) - $package['cod_minor'];
        nocache_headers();
        echo '<!doctype html><html lang="hr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="referrer" content="no-referrer"><title>Otkaz paketa</title></head>';
        echo '<body style="font:1rem system-ui;max-width:38rem;margin:10vh auto;padding:0 1.25rem"><main><h1>Otkazati paket?</h1><ul>';
        foreach ($package['lines'] as $line) {
            printf('<li>%s × %d</li>', esc_html($line['name']), (int) $line['quantity']);
        }
        echo '</ul><p>Ovaj paket se neće poslati i nećeš ga plaćati. Ostali paketi stižu kako je dogovoreno.</p>';
        printf('<p>Novo ukupno pouzeće: <strong>%s €</strong> (umjesto %s €). Dostava se ne mijenja.</p>',
            esc_html(Money::decimal($remaining)), esc_html(Money::decimal(PackageCancellation::openCod($job))));
        echo '<form method="post" action="' . esc_url(self::statusUrl($order)) . '">';
        echo '<input type="hidden" name="bl_package" value="' . esc_attr($suffix) . '">';
        echo '<input type="hidden" name="bl_package_nonce" value="' . esc_attr(wp_create_nonce(self::packageNonce($order, $suffix))) . '">';
        echo '<input type="hidden" name="bl_request" value="' . esc_attr(wp_generate_uuid4()) . '">';
        echo '<button type="submit" name="bl_confirm" value="1">Potvrdi otkaz paketa</button> <a href="' . esc_url(self::statusUrl($order)) . '">Odustani</a></form>';
        echo '</main></body></html>';
        exit;
    }

    private static function packageForms(\WC_Order $order, array $job): void
    {
        foreach ($job['plan']['packages'] ?? [] as $package) {
            $suffix = $package['reference_suffix'];
            $cancellation = $job['package_cancellations'][$suffix]['status'] ?? null;
            if ($cancellation === 'cancelled') {
                printf('<p>Paket %s je otkazan.</p>', esc_html($suffix));
            } elseif ($cancellation === 'cancelling') {
                printf('<p>Otkaz paketa %s je zatražen; potvrdu prikazujemo kad dobavljač zaustavi slanje.</p>', esc_html($suffix));
            } elseif ($cancellation !== null) {
                printf('<p>Paket %s nije bilo moguće otkazati; Barberland će se javiti.</p>', esc_html($suffix));
            } elseif (PackageCancellation::refusal($job, $suffix) === null) {
                echo '<form method="post" action="' . esc_url(self::statusUrl($order)) . '" style="display:inline">';
                echo '<input type="hidden" name="bl_package" value="' . esc_attr($suffix) . '">';
                echo '<input type="hidden" name="bl_package_nonce" value="' . esc_attr(wp_create_nonce(self::packageNonce($order, $suffix))) . '">';
                printf('<button type="submit">Otkaži paket %s</button></form> ', esc_html($suffix));
            }
        }
    }

    private static function cancelNonce(\WC_Order $order): string
    {
        return 'bl_cancel_' . $order->get_id() . '_' . $order->get_order_key();
    }

    private static function canCancel(array $job): bool
    {
        return in_array($job['status'] ?? '', ['queued', 'dispatching', 'committed'], true)
            && !ShipmentSimulation::hasHandover($job);
    }

    private static function cancelForm(\WC_Order $order, array $job): void
    {
        if (!self::canCancel($job)) {
            return;
        }
        echo '<form method="post" action="' . esc_url(self::statusUrl($order)) . '">';
        wp_nonce_field(self::cancelNonce($order), 'bl_cancel', false);
        echo '<button type="submit">Otkaži cijelu narudžbu</button></form>';
    }

    public static function receipt(int $id): void
    {
        $order = wc_get_order($id);
        $plan = $order ? $order->get_meta('_barberland_poc_plan') : null;
        if (is_array($plan)) {
            $job = (new HubApi())->listing()['jobs'][$order->get_meta('_barberland_poc_reservation')] ?? [];
            self::packages($plan, $job['shipments'] ?? []);
            self::packageForms($order, $job);
            self::cancelForm($order, $job);
        }
    }
}
