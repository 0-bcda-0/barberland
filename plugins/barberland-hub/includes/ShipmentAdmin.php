<?php
declare(strict_types=1);

namespace Barberland\Poc;

final class ShipmentAdmin
{
    private const PAGE = 'barberland-gls-simulation';
    private const STATUS = [
        'prepared' => 'Pripremljeno', 'in_transit' => 'U dostavi', 'delivered' => 'Dostavljeno',
        'returned' => 'Vraćeno', 'void' => 'Poništeno',
    ];

    public static function register(): void
    {
        add_action('admin_menu', static function (): void {
            add_submenu_page('barberland-poc', 'GLS simulacija', 'GLS simulacija', 'manage_woocommerce', self::PAGE, [self::class, 'page']);
        }, 20);
        add_action('admin_post_barberland_poc_shipment', [self::class, 'handle']);
    }

    private static function authorize(): void
    {
        if (!Protocol::role('hub') || !current_user_can('manage_woocommerce')) {
            wp_die('Nemate pristup simulaciji.', '', ['response' => 403]);
        }
    }

    public static function handle(): void
    {
        self::authorize();
        check_admin_referer('barberland_poc_shipment');
        $url = admin_url('admin.php?page=' . self::PAGE);
        try {
            $ref = Protocol::reference(wp_unslash($_POST['reference'] ?? ''));
            $operation = sanitize_key(wp_unslash($_POST['operation'] ?? ''));
            $hub = new HubApi();
            if ($operation === 'track') {
                $hub->shipmentEvent([
                    'reference' => $ref, 'package' => wp_unslash($_POST['package'] ?? ''),
                    'status' => sanitize_key(wp_unslash($_POST['status'] ?? '')), 'event_id' => wp_generate_uuid4(),
                ]);
            } elseif ($operation === 'prepare') {
                $hub->shipments($ref);
            } elseif ($operation === 'pdf') {
                $job = $hub->job($ref);
                $pdf = $hub->shipmentPdf($ref, (int) ($_POST['position'] ?? 0));
                nocache_headers();
                header('Content-Type: application/pdf');
                header('Content-Disposition: attachment; filename="barberland-test-' . (int) $job['woo_order_id'] . '.pdf"');
                echo $pdf;
                exit;
            } else {
                throw new \InvalidArgumentException('Nepoznata radnja.');
            }
        } catch (\DomainException|\InvalidArgumentException $error) {
            $url = add_query_arg('bl_notice', $error->getMessage(), $url);
        }
        wp_safe_redirect($url);
        exit;
    }

    private static function form(string $ref, string $operation, string $label, array $fields = []): void
    {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('barberland_poc_shipment');
        $fields += ['action' => 'barberland_poc_shipment', 'operation' => $operation, 'reference' => $ref];
        foreach ($fields as $name => $value) {
            printf('<input type="hidden" name="%s" value="%s">', esc_attr($name), esc_attr($value));
        }
        if ($operation === 'pdf') {
            echo '<label>Početna pozicija na A4 <select name="position">';
            for ($slot = 1; $slot <= 4; ++$slot) {
                printf('<option value="%d">%d</option>', $slot, $slot);
            }
            echo '</select></label> ';
        }
        submit_button($label, 'secondary', 'submit', false);
        echo '</form>';
    }

    public static function page(): void
    {
        self::authorize();
        echo '<div class="wrap"><h1>GLS simulacija</h1><p>Probne naljepnice i statusi dostave. SIMULACIJA — NE SLATI.</p>';
        if (isset($_GET['bl_notice'])) {
            echo '<div class="notice notice-error"><p>' . esc_html(wp_unslash($_GET['bl_notice'])) . '</p></div>';
        }
        echo '<table class="widefat striped"><thead><tr><th>Woo nalog</th><th>Paketi</th><th>Naljepnice</th></tr></thead><tbody>';
        foreach (array_reverse((new HubApi())->listing()['jobs']) as $reference => $job) {
            if ($job['status'] !== 'committed' && empty($job['shipments'])) {
                continue;
            }
            printf('<tr><td>#%d</td><td>', $job['woo_order_id']);
            foreach ($job['shipments'] ?? [] as $suffix => $shipment) {
                printf('<p><strong>%s</strong> · %s € · %s</p>', esc_html($shipment['number']), esc_html(Money::decimal($shipment['cod_minor'])), esc_html(self::STATUS[$shipment['status']]));
                $actions = match ($shipment['status']) {
                    'prepared' => ['in_transit' => 'Simuliraj predaju'],
                    'in_transit' => ['delivered' => 'Simuliraj dostavu', 'returned' => 'Simuliraj povrat'],
                    'delivered' => ['returned' => 'Simuliraj povrat'],
                    default => [],
                };
                foreach ($actions as $status => $label) {
                    self::form($reference, 'track', $label, ['package' => $suffix, 'status' => $status]);
                }
            }
            echo '</td><td>';
            if ($job['status'] === 'committed') {
                if (isset($job['shipments'])) {
                    self::form($reference, 'pdf', 'Preuzmi A4 PDF');
                } else {
                    self::form($reference, 'prepare', 'Pripremi probne pakete');
                }
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
}
