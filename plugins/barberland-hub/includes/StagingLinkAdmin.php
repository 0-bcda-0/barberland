<?php
declare(strict_types=1);

namespace Barberland\Poc;

final class StagingLinkAdmin
{
    private const PAGE = 'barberland-staging-link';

    public static function register(): void
    {
        add_action('admin_menu', static function (): void {
            add_management_page('Barberland staging veza', 'Barberland staging veza', 'manage_woocommerce', self::PAGE, [self::class, 'render']);
        });
    }

    public static function render(): void
    {
        if (!StagingLink::role('hub') || !current_user_can('manage_woocommerce')) {
            wp_die('Nemate pristup ovoj postavci.', '', ['response' => 403]);
        }
        $status = '';
        $catalogue = null;
        $invites = [];
        $pilot = new HostedPilot();
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            check_admin_referer(self::PAGE);
            try {
                $client = new LocalSupplierClient();
                if (isset($_POST['invite_checkout'])) {
                    $sku = self::field('pilot_sku');
                    $invites = [HostedCheckout::invite($sku, false), HostedCheckout::invite($sku, false),
                        HostedCheckout::invite($sku, true)];
                    $status = 'Pripremljene su tri odvojene pozivnice za gostujuću probnu blagajnu.';
                } elseif (isset($_POST['sync_pilot'])) {
                    $synced = $pilot->synchronize();
                    $status = sprintf('Sinkronizirano probnih Woo skica: %d.', count($synced));
                } elseif (isset($_POST['run_pilot'])) {
                    $order = $pilot->run(self::field('pilot_reference'), self::field('pilot_sku'), (int) self::field('pilot_quantity'));
                    $status = sprintf('Proba je zabilježena u Woo nalozima Hub #%d i Supplier #%d.', $order['hub_order_id'], $order['supplier_order_id'] ?? 0);
                } elseif (isset($_POST['cancel_pilot'])) {
                    $order = $pilot->cancel(self::field('pilot_reference'));
                    $status = sprintf('Proba za Hub #%d je zatvorena.', $order['hub_order_id']);
                } elseif (isset($_POST['read_catalogue'])) {
                    $catalogue = $client->stagingCatalogue();
                    $status = sprintf('Broj odobrenih artikala na Nishman stagingu: %d.', count($catalogue));
                } else {
                    $client->stagingHealth();
                    $status = 'Nishman staging je potvrdio potpisanu HTTPS vezu.';
                }
            } catch (\Throwable $error) {
                $status = 'Radnja nije dovršena. ' . $error->getMessage();
            }
        }
        echo '<div class="wrap"><h1>Barberland staging veza</h1>';
        if ($status !== '') {
            echo '<p role="status">' . esc_html($status) . '</p>';
        }
        echo '<form method="post">';
        wp_nonce_field(self::PAGE);
        submit_button('Provjeri Nishman staging vezu', 'primary', 'check_health');
        submit_button('Prikaži odobreni staging katalog', 'secondary', 'read_catalogue');
        submit_button('Sinkroniziraj probne Woo skice', 'secondary', 'sync_pilot');
        echo '</form>';
        if ($catalogue) {
            echo '<table class="widefat"><thead><tr><th>Artikl</th><th>Woo ID</th><th>Raspoloživo</th><th>Nabava (EUR)</th></tr></thead><tbody>';
            foreach ($catalogue as $item) {
                printf('<tr><td>%s</td><td>%d</td><td>%d</td><td>%s</td></tr>', esc_html($item['name']), $item['id'],
                    $item['quantity'], esc_html(Money::decimal($item['cost_minor'])));
            }
            echo '</tbody></table>';
        }
        self::pilot($pilot->state());
        if ($invites) {
            echo '<ol id="bl-checkout-invites">';
            foreach ($invites as $index => $invite) {
                printf('<li><a href="%s" rel="noreferrer">%s</a></li>', esc_url($invite),
                    esc_html($index === 2 ? 'Proba prekida' : 'Odvojena proba ' . ($index + 1)));
            }
            echo '</ol>';
        }
        echo '</div>';
    }

    private static function field(string $name): string
    {
        $value = $_POST[$name] ?? '';
        return is_string($value) ? wp_unslash($value) : '';
    }

    private static function pilot(array $state): void
    {
        echo '<h2>Probne narudžbe na hostingu</h2>';
        if ($state['catalogue']) {
            echo '<form method="post">';
            wp_nonce_field(self::PAGE);
            echo '<input type="hidden" name="pilot_reference" value="bl-stage-' . esc_attr(bin2hex(random_bytes(16))) . '">';
            echo '<label for="pilot_sku">Odobreni artikl</label> <select id="pilot_sku" name="pilot_sku">';
            foreach ($state['catalogue'] as $sku => $item) {
                printf('<option value="%s">%s — %d raspoloživo (skica #%d)</option>',
                    esc_attr($sku), esc_html($item['name']), $item['quantity'], $item['hub_id']);
            }
            echo '</select> <label for="pilot_quantity">Količina</label> <input type="number" min="1" max="5" id="pilot_quantity" name="pilot_quantity" value="1" required>';
            submit_button('Pokreni probnu narudžbu', 'secondary', 'run_pilot');
            submit_button('Pripremi pozivnice za probnu blagajnu', 'secondary', 'invite_checkout');
            echo '</form>';
        }
        foreach (array_reverse($state['orders']) as $order) {
            printf('<h3>Hub #%d · Supplier #%s</h3>', $order['hub_order_id'],
                isset($order['supplier_order_id']) ? esc_html((string) $order['supplier_order_id']) : '—');
            printf('<p>Referenca %s · stanje %s · pouzeće %s EUR · simulacija dostave %s</p>',
                esc_html($order['reference']), esc_html($order['stage']), esc_html(Money::decimal($order['plan']['total_minor'])),
                esc_html($order['shipment']['status'] ?? '—'));
            printf('<p>Zaliha prije %d · rezervirano %s · potvrđeno %s · nakon otpuštanja %s</p>',
                $order['stock_before'], esc_html((string) ($order['stock_reserved'] ?? '—')),
                esc_html((string) ($order['stock_committed'] ?? '—')), esc_html((string) ($order['stock_released'] ?? '—')));
            if (in_array($order['stage'], ['cancelled','rejected'], true)) {
                continue;
            }
            echo '<form method="post">';
            wp_nonce_field(self::PAGE);
            printf('<input type="hidden" name="pilot_reference" value="%s"><input type="hidden" name="pilot_sku" value="%s"><input type="hidden" name="pilot_quantity" value="%d">',
                esc_attr($order['reference']), esc_attr($order['sku']), $order['quantity']);
            if ($order['stage'] !== 'simulated') {
                submit_button('Nastavi obradu iste probe', 'secondary', 'run_pilot', false);
            }
            submit_button('Zatvori probu i otpusti staging zalihu', 'secondary', 'cancel_pilot', false);
            echo '</form>';
        }
    }
}
