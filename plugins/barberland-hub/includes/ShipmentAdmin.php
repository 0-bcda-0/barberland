<?php
declare(strict_types=1);

namespace Barberland\Poc;

final class ShipmentAdmin
{
    private const PAGE = 'barberland-gls-simulation';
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
            } elseif ($operation === 'remittance') {
                $csv = wp_unslash($_POST['csv'] ?? '');
                $date = wp_unslash($_POST['received_on'] ?? '');
                $amount = wp_unslash($_POST['net_eur'] ?? '');
                if (!is_string($csv) || !is_string($amount)) {
                    throw new \InvalidArgumentException('Dostavi valjani popis i neto iznos doznake.');
                }
                $hub->registerRemittance([
                    'reference' => $ref, 'received_on' => $date, 'net_minor' => Money::parse($amount),
                    'entries' => CodRemittance::readCsv($csv),
                ]);
                $url = add_query_arg('bl_remittance', $ref, $url);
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
        if (isset($_GET['bl_remittance'])) {
            echo '<div class="notice notice-success"><p>Probna doznaka je evidentirana.</p></div>';
        }
        echo '<table class="widefat striped"><thead><tr><th>Woo nalog</th><th>Paketi</th><th>Naljepnice</th></tr></thead><tbody>';
        foreach (array_reverse((new HubApi())->listing()['jobs']) as $reference => $job) {
            if ($job['status'] !== 'committed' && empty($job['shipments'])) {
                continue;
            }
            printf('<tr><td>#%d</td><td>', $job['woo_order_id']);
            foreach ($job['shipments'] ?? [] as $suffix => $shipment) {
                printf('<p><strong>%s</strong> · %s € · %s</p>', esc_html($shipment['number']), esc_html(Money::decimal($shipment['cod_minor'])), esc_html(ShipmentSimulation::STATUS_LABELS[$shipment['status']]));
                if (isset($shipment['remittance'])) {
                    $paid = $shipment['remittance'];
                    printf('<p>Doznačeno %s € (%s) · odbitak %s € · %s</p>', esc_html(Money::decimal($paid['net_minor'])),
                        esc_html($paid['received_on']), esc_html(Money::decimal($paid['fee_minor'])), esc_html($paid['reference']));
                } elseif ($shipment['status'] === 'delivered') {
                    echo '<p>Čeka doznaku</p>';
                }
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
        echo '</tbody></table>';
        self::remittanceForm();
        echo '</div>';
    }

    private static function remittanceForm(): void
    {
        echo '<h2>Probna doznaka pouzeća</h2>';
        echo '<p>Zalijepi CSV za pakete obuhvaćene istom probnom doznakom. U CSV-u iznose unesi u centima.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('barberland_poc_shipment');
        echo '<input type="hidden" name="action" value="barberland_poc_shipment"><input type="hidden" name="operation" value="remittance">';
        echo '<p><label>Referenca doznake <input name="reference" minlength="8" maxlength="100" required></label></p>';
        echo '<p><label>Datum doznake <input name="received_on" type="date" required></label></p>';
        echo '<p><label>Neto iznos doznake u eurima <input name="net_eur" inputmode="decimal" required></label></p>';
        echo '<p><label for="bl-remittance-csv">CSV popis paketa</label><br>';
        echo '<textarea id="bl-remittance-csv" class="large-text code" name="csv" rows="5" required>parcel_number,gross_minor,fee_minor,net_minor</textarea></p>';
        submit_button('Evidentiraj probnu doznaku', 'secondary');
        echo '</form>';
    }
}
