<?php
declare(strict_types=1);

namespace Barberland\Poc;

final class Admin
{
    public function register(): void
    {
        add_action('admin_menu', function (): void {
            add_menu_page('Barberland POC', 'Barberland POC', 'manage_woocommerce', 'barberland-poc', [$this, 'page'], 'dashicons-store', 56);
        });
        add_action('admin_post_barberland_poc', [$this, 'handle']);
        add_action('woocommerce_admin_order_data_after_order_details', [$this, 'orderDetails']);
    }

    public function handle(): void
    {
        if (!current_user_can('manage_woocommerce') || !local_only()) {
            wp_die('Nemate pristup lokalnom POC-u.', '', ['response' => 403]);
        }
        check_admin_referer('barberland_poc');
        try {
            $action = sanitize_key(wp_unslash($_POST['poc_action'] ?? ''));
            $workflow = new Workflow();
            if ($action === 'seed') {
                $workflow->seed();
            } elseif ($action === 'settings') {
                $config = Fixtures::config();
                $config['shipping_minor'] = Money::parse((string) wp_unslash($_POST['shipping'] ?? ''));
                $config['pickup_minor'] = Money::parse((string) wp_unslash($_POST['pickup'] ?? ''));
                $config['minimum_minor'] = Money::parse((string) wp_unslash($_POST['minimum'] ?? ''));
                update_option('barberland_poc_config', $config, false);
            } elseif ($action === 'create') {
                $raw = wp_unslash($_POST['qty'] ?? []);
                if (!is_array($raw)) {
                    throw new \InvalidArgumentException('Neispravne količine.');
                }
                $cart = [];
                foreach ($raw as $sku => $qty) {
                    if (!is_string($qty) || !preg_match('/^[0-5]$/D', $qty)) {
                        throw new \InvalidArgumentException('Količina mora biti cijeli broj 0–5.');
                    }
                    if ((int) $qty > 0) {
                        $cart[sanitize_text_field($sku)] = (int) $qty;
                    }
                }
                $reference = sanitize_text_field(wp_unslash($_POST['reference'] ?? ''));
                $workflow->create($cart, $reference);
            } elseif ($action === 'cancel') {
                $workflow->cancel(absint($_POST['order_id'] ?? 0));
            } else {
                throw new \InvalidArgumentException('Nepoznata POC radnja.');
            }
            $query = ['page' => 'barberland-poc', 'poc_result' => 'ok'];
        } catch (\Throwable $e) {
            $query = ['page' => 'barberland-poc', 'poc_error' => $e->getMessage()];
        }
        wp_safe_redirect(add_query_arg($query, admin_url('admin.php')));
        exit;
    }

    private function form(string $action, string $label, array $hidden = []): void
    {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('barberland_poc');
        echo '<input type="hidden" name="action" value="barberland_poc"><input type="hidden" name="poc_action" value="' . esc_attr($action) . '">';
        foreach ($hidden as $key => $value) {
            echo '<input type="hidden" name="' . esc_attr($key) . '" value="' . esc_attr((string) $value) . '">';
        }
        submit_button($label, 'secondary', 'submit', false);
        echo '</form>';
    }

    public function page(): void
    {
        if (!current_user_can('manage_woocommerce') || !local_only()) {
            wp_die('Nemate pristup POC-u.');
        }
        echo '<div class="wrap"><h1>Barberland POC</h1><div class="notice notice-warning inline"><p><strong>LOKALNA SIMULACIJA.</strong> Tri izmišljena dobavljača, pet testnih artikala. Nema povezivanja na produkciju, GLS-a, pravih računa ili naplate.</p></div>';
        if (isset($_GET['poc_error'])) {
            echo '<div class="notice notice-error"><p>' . esc_html(wp_unslash($_GET['poc_error'])) . '</p></div>';
        } elseif (isset($_GET['poc_result'])) {
            echo '<div class="notice notice-success"><p>POC radnja je izvršena.</p></div>';
        }
        $repository = new Repository();
        try {
            $state = $repository->read()['state'];
        } catch (\Throwable $e) {
            echo '<p>Najprije pripremite lokalni katalog i POC evidenciju.</p>';
            $this->form('seed', 'Pripremi testne artikle');
            echo '</div>';
            return;
        }
        $config = get_option('barberland_poc_config', Fixtures::config());
        echo '<h2>Probne postavke</h2><p>Minimalni doprinos max(5 €, 8 % robe) i trošak ture 2 € probne su pretpostavke. Besplatna dostava: roba &gt; 40 €; na točno 40 € naplaćuje se dostava.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('barberland_poc');
        echo '<input type="hidden" name="action" value="barberland_poc"><input type="hidden" name="poc_action" value="settings">';
        foreach (['shipping' => ['Dostava po paketu (€)', 'shipping_minor'], 'pickup' => ['Trošak ture (€)', 'pickup_minor'], 'minimum' => ['Minimalni doprinos (€)', 'minimum_minor']] as $name => [$label, $key]) {
            echo '<label style="display:inline-block;margin:0 20px 12px 0">' . esc_html($label) . '<br><input name="' . esc_attr($name) . '" type="number" min="0" max="999999.99" step="0.01" required value="' . esc_attr(Money::decimal($config[$key])) . '"></label>';
        }
        submit_button('Spremi probne postavke', 'secondary');
        echo '</form><h2>Testna kupnja</h2><p>Artikli su privatni i nisu kupivi kroz javni checkout. Ovaj prvi POC kreira označene Woo naloge iz administratorskog obrasca.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('barberland_poc');
        echo '<input type="hidden" name="action" value="barberland_poc"><input type="hidden" name="poc_action" value="create"><input type="hidden" name="reference" value="' . esc_attr('poc-' . wp_generate_uuid4()) . '">';
        echo '<table class="widefat striped"><thead><tr><th>SKU / proizvod</th><th>Dobavljač</th><th>Prodaja / interna nabava</th><th>Simulirana zaliha</th><th>Količina</th></tr></thead><tbody>';
        foreach ($state['catalogue'] as $sku => $item) {
            echo '<tr><td><strong>' . esc_html($sku) . '</strong><br>' . esc_html($item['name']) . '</td><td>' . esc_html($item['supplier_id']) . ($item['collectable'] ? ' · ZG preuzimanje' : ' · samo izravno') . '</td><td>' . esc_html(Money::decimal($item['price_minor']) . ' / ' . Money::decimal($item['cost_minor'])) . ' €</td><td>' . esc_html((string) $item['quantity']) . '</td><td><input aria-label="Količina ' . esc_attr($sku) . '" type="number" name="qty[' . esc_attr($sku) . ']" min="0" max="5" step="1" value="0"></td></tr>';
        }
        echo '</tbody></table>';
        submit_button('Kreiraj POC narudžbu');
        echo '</form><h2>POC narudžbe i rezervacije</h2><table class="widefat striped"><thead><tr><th>Referenca / stanje</th><th>Woo nalog</th><th>Plan i pouzeće</th><th>Rezultat i udjeli</th><th>Radnja</th></tr></thead><tbody>';
        foreach (array_reverse($state['reservations']) as $reference => $r) {
            $p = $r['plan'];
            $activeContribution = in_array($r['status'], ['cancelled', 'expired'], true) ? 0 : $p['contribution_minor'];
            $shares = Money::shares($activeContribution, 0, hexdec(substr(hash('sha256', $reference), -1)) % 2 ? 'ivan' : 'jan');
            $order = $r['woo_order_id'] ? wc_get_order($r['woo_order_id']) : false;
            echo '<tr><td><code>' . esc_html($reference) . '</code><br>' . esc_html($r['status']) . '</td><td>';
            if ($order) {
                echo '<a href="' . esc_url($order->get_edit_order_url()) . '">#' . esc_html((string) $order->get_id()) . '</a>';
            }
            foreach ($r['supplier_order_ids'] as $supplier => $id) {
                $child = wc_get_order($id);
                if ($child) {
                    echo '<br>' . esc_html($supplier) . ': <a href="' . esc_url($child->get_edit_order_url()) . '">#' . esc_html((string) $id) . '</a>';
                }
            }
            echo '</td><td><strong>' . esc_html($p['mode']) . '</strong><br>Ukupno ' . esc_html(Money::decimal($p['total_minor'])) . ' €';
            foreach ($p['packages'] as $package) {
                echo '<br>' . esc_html($package['reference_suffix'] . ': ' . Money::decimal($package['cod_minor']) . ' € · ' . implode('–', $package['delivery_business_days']) . ' radnih dana');
            }
            echo '</td><td>' . esc_html(Money::decimal($activeContribution)) . ' €<br>Ivan ' . esc_html(Money::decimal($shares['ivan_minor'])) . ' €<br>Jan ' . esc_html(Money::decimal($shares['jan_before_fee_minor'])) . ' €<br><small>Procjena prije poreznog obračuna; Janova naknada Hogaru još nije određena. Stornirani nalog ne ulazi u rezultat.</small></td><td>';
            if ($r['status'] === 'committed' && $order) {
                $this->form('cancel', 'Otkaži POC nalog', ['order_id' => $order->get_id()]);
            }
            echo '</td></tr>';
        }
        echo '</tbody></table><p>creating označava prekinutu ili trenutačnu internu obradu; ne pokušava se automatski stvoriti druga narudžba. Dovršeni/otkazani nalog čuva izvorni financijski plan radi audita.</p></div>';
    }

    public function orderDetails($order): void
    {
        if (!$order || $order->get_meta('_barberland_poc') !== '1') {
            return;
        }
        echo '<div class="order_data_column" style="clear:both;width:100%"><h3>Barberland — lokalni POC</h3><p>Nije prava narudžba ni pošiljka.</p><p>Uloga: <strong>' . esc_html($order->get_meta('_barberland_poc_role')) . '</strong><br>Referenca: ' . esc_html($order->get_meta('_barberland_poc_reservation')) . '</p>';
        $instruction = $order->get_meta('_barberland_poc_instruction');
        if (is_array($instruction)) {
            echo '<p><strong>' . esc_html($instruction['mode']) . '</strong><br>Pouzeće paketa: ' . esc_html(Money::decimal($instruction['cod_minor'])) . ' €<br>Iznosi Woo stavki ovog internog naloga predstavljaju nabavu, ne kupčevo pouzeće.</p>';
        }
        echo '</div>';
    }
}
