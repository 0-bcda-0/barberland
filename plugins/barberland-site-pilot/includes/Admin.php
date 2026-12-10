<?php
declare(strict_types=1);

namespace Barberland\SitePilot;

final class Admin
{
    private const PAGE = 'barberland-site-pilot';
    private const ACTION = 'barberland_site_pilot';

    public function register(): void
    {
        add_action('admin_menu', function (): void {
            add_submenu_page('woocommerce', 'Barberland proba', 'Barberland proba', 'manage_options', self::PAGE, [$this, 'page']);
        });
        add_action('admin_post_' . self::ACTION, [$this, 'handle']);
        add_action('woocommerce_admin_order_data_after_order_details', [$this, 'orderDetails']);
    }

    private function requireAccess(): void
    {
        if (!pilot_site_allowed() || !current_user_can('manage_options')) {
            wp_die('Za Barberlandovu probu potreban je administratorski pristup.', '', ['response' => 403]);
        }
    }

    public function handle(): void
    {
        $this->requireAccess();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_die('Radnja zahtijeva slanje obrasca.', '', ['response' => 405]);
        }
        check_admin_referer(self::ACTION);
        $action = sanitize_key(wp_unslash($_POST['operation'] ?? ''));
        try {
            $this->perform($action, wp_unslash($_POST));
        } catch (\Throwable $error) {
            wp_die(esc_html($error->getMessage()), 'Barberland proba', ['response' => 400, 'back_link' => true]);
        }
        wp_safe_redirect(admin_url('admin.php?page=' . self::PAGE . '&result=ok'));
        exit;
    }

    public function perform(string $action, array $fields): void
    {
        $this->requireAccess();
        $blockHttp = static fn () => new \WP_Error('barberland_pilot_offline', 'Vanjski pozivi su isključeni tijekom probe.');
        $blockDelivery = static fn (): bool => false;
        add_filter('pre_http_request', $blockHttp, PHP_INT_MAX);
        add_filter('pre_wp_mail', $blockDelivery, PHP_INT_MAX);
        add_filter('woocommerce_webhook_should_deliver', $blockDelivery, PHP_INT_MAX);
        try {
            $workflow = new Workflow(true);
            if ($action === 'seed') {
                $workflow->seed();
                return;
            }
            if ($action === 'create') {
                $cart = [];
                $raw = $fields['qty'] ?? null;
                $reference = $fields['reference'] ?? '';
                if (!is_array($raw) || !is_string($reference) || !preg_match('/^site-[0-9a-f-]{36}$/D', $reference)) {
                    throw new \InvalidArgumentException('Neispravan obrazac probne kupnje.');
                }
                foreach ($raw as $sku => $qty) {
                    if (!array_key_exists($sku, Fixtures::catalogue()) || !is_string($qty) || !preg_match('/^[0-5]$/D', $qty)) {
                        throw new \InvalidArgumentException('Odaberi probne artikle i količine od 0 do 5.');
                    }
                    if ($qty !== '0') {
                        $cart[$sku] = (int) $qty;
                    }
                }
                $workflow->create($cart, $reference);
                return;
            }
            if ($action === 'cancel_simulated' && is_string($fields['reference'] ?? null)
                && preg_match('/^site-[0-9a-f-]{36}$/D', $fields['reference'])) {
                $workflow->cancelSimulated($fields['reference']);
                return;
            }
            if ($action !== 'cancel' || !is_string($fields['order_id'] ?? null) || !ctype_digit($fields['order_id'])) {
                throw new \InvalidArgumentException('Nepoznata radnja probne narudžbe.');
            }
            $workflow->cancel((int) $fields['order_id']);
        } finally {
            remove_filter('pre_http_request', $blockHttp, PHP_INT_MAX);
            remove_filter('pre_wp_mail', $blockDelivery, PHP_INT_MAX);
            remove_filter('woocommerce_webhook_should_deliver', $blockDelivery, PHP_INT_MAX);
        }
    }

    private function startForm(string $operation): void
    {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field(self::ACTION);
        echo '<input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '">';
        echo '<input type="hidden" name="operation" value="' . esc_attr($operation) . '">';
    }

    public function page(): void
    {
        $this->requireAccess();
        $state = pilot_repository()->read()['state'];
        echo '<div class="wrap"><h1>Barberland proba</h1><p>Privatni probni artikli i odvojena zaliha. Dostava i pouzeće su simulirani.</p>';
        if (($_GET['result'] ?? '') === 'ok') {
            echo '<div class="notice notice-success inline"><p>Probna radnja je izvršena.</p></div>';
        }
        $this->startForm('seed');
        submit_button('Pripremi probne artikle', 'secondary');
        echo '</form><h2>Probna kupnja</h2>';
        $this->startForm('create');
        echo '<input type="hidden" name="reference" value="' . esc_attr('site-' . wp_generate_uuid4()) . '">';
        echo '<table class="widefat striped"><thead><tr><th>Artikl</th><th>Dobavljač</th><th>Cijena</th><th>Probna zaliha</th><th>Količina</th></tr></thead><tbody>';
        foreach ($state['catalogue'] as $sku => $item) {
            echo '<tr><td>' . esc_html($item['name']) . '</td><td>' . esc_html($item['supplier_id']) . '</td><td>' . esc_html(Money::decimal($item['price_minor'])) . ' €</td><td>' . esc_html((string) $item['quantity']) . '</td><td><input aria-label="' . esc_attr($item['name'] . ' – količina') . '" type="number" min="0" max="5" step="1" name="qty[' . esc_attr($sku) . ']" value="0"></td></tr>';
        }
        echo '</tbody></table>';
        submit_button('Kreiraj probnu narudžbu');
        echo '</form><h2>Probne narudžbe</h2>';
        foreach (array_reverse($state['reservations']) as $reference => $record) {
            $id = (int) $record['woo_order_id'];
            $plan = $record['plan'];
            $simulated = ($record['simulated'] ?? false) === true;
            $status = ['committed' => 'Potvrđena', 'cancelled' => 'Otkazana', 'creating' => 'Prekinuta obrada', 'reserved' => 'Rezervirana'];
            echo '<section style="margin-bottom:20px"><h3>' . esc_html($reference) . '</h3><p>' . esc_html($status[$record['status']] ?? $record['status']) . ' · ' . esc_html(Money::decimal($plan['total_minor'])) . ' € ukupno</p><p>Kupčeva narudžba ';
            if ($simulated) {
                echo '· probni zapis dodatka';
                $suppliers = [];
                foreach ($plan['packages'] as $package) {
                    foreach ($package['lines'] as $line) {
                        $suppliers[$line['supplier_id']] = ($suppliers[$line['supplier_id']] ?? 0) + $line['quantity'];
                    }
                }
                foreach ($suppliers as $supplier => $quantity) {
                    echo '<br>' . esc_html($supplier . ' · ' . $quantity . ' kom. · simulirani podnalog');
                }
            } else {
                $this->orderLink($id);
            }
            foreach ($record['supplier_order_ids'] as $supplier => $child) {
                echo '<br>' . esc_html($supplier) . ' ';
                $this->orderLink($child);
            }
            foreach ($plan['packages'] as $package) {
                echo '<br>' . esc_html($package['reference_suffix'] . ' · ' . ($package['mode'] === 'direct' ? 'Izravno' : 'Objedinjeno') . ' · ' . Money::decimal($package['cod_minor'])) . ' € pouzećem';
            }
            echo '</p>';
            if ($record['status'] === 'committed') {
                $this->startForm($simulated ? 'cancel_simulated' : 'cancel');
                if ($simulated) {
                    echo '<input type="hidden" name="reference" value="' . esc_attr($reference) . '">';
                } else {
                    echo '<input type="hidden" name="order_id" value="' . esc_attr((string) $id) . '">';
                }
                submit_button('Otkaži probnu narudžbu', 'secondary');
                echo '</form>';
            }
            echo '</section>';
        }
        echo '</div>';
    }

    private function orderLink(int $id): void
    {
        $order = wc_get_order($id);
        if ($order && $order->get_meta('_barberland_site_pilot') === '1') {
            echo '<a href="' . esc_url($order->get_edit_order_url()) . '">#' . esc_html((string) $id) . '</a>';
        }
    }

    public function orderDetails(\WC_Order $order): void
    {
        if ($order->get_meta('_barberland_site_pilot') !== '1') {
            return;
        }
        echo '<div class="order_data_column" style="width:100%;clear:both"><h3>Barberland probni nalog</h3>';
        $instruction = $order->get_meta('_barberland_poc_instruction');
        if (is_array($instruction)) {
            $label = $instruction['mode'] === 'DIRECT_TO_CUSTOMER' ? 'Simulirano izravno slanje' : 'Simulirano preuzimanje za objedinjavanje';
            echo '<p>' . esc_html($label) . ' · ' . esc_html(Money::decimal($instruction['cod_minor'])) . ' € pouzećem</p>';
        }
        echo '</div>';
    }
}
