<?php
declare(strict_types=1);

namespace Barberland\Poc;

/** Monthly statement screen: draft, close once, add linked corrections, export per supplier. */
final class SettlementAdmin
{
    private const PAGE = 'barberland-settlement';

    public static function register(): void
    {
        add_action('admin_menu', static function (): void {
            add_submenu_page('barberland-poc', 'Obračun', 'Obračun', 'manage_woocommerce', self::PAGE, [self::class, 'page']);
        }, 21);
        add_action('admin_post_barberland_settlement', [self::class, 'handle']);
    }

    private static function authorize(): void
    {
        if (!Protocol::role('hub') || !current_user_can('manage_woocommerce')) {
            wp_die('Nemate pristup obračunu.', '', ['response' => 403]);
        }
    }

    /** Lines "naziv;iznos" in EUR, one per common cost. */
    public static function parseCosts(string $text): array
    {
        $costs = [];
        foreach (preg_split('/\r\n|\n|\r/', trim($text)) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $parts = explode(';', $line);
            if (count($parts) !== 2) {
                throw new \InvalidArgumentException('Svaki zajednički trošak unesi kao „naziv;iznos”.');
            }
            $costs[] = ['label' => trim($parts[0]), 'amount_minor' => Money::parse($parts[1])];
        }
        return $costs;
    }

    private static function options(): array
    {
        $fee = trim((string) wp_unslash($_REQUEST['jan_fee'] ?? ''));
        return Settlement::options([
            'common_costs' => self::parseCosts((string) wp_unslash($_REQUEST['common_costs'] ?? '')),
            'jan_fee_minor' => $fee === '' ? 0 : Money::parse($fee),
            'odd_cent_owner' => sanitize_key(wp_unslash($_REQUEST['odd_cent_owner'] ?? 'ivan')),
        ]);
    }

    public static function handle(): void
    {
        self::authorize();
        check_admin_referer('barberland_settlement');
        $period = Settlement::period(sanitize_text_field(wp_unslash($_POST['period'] ?? '')));
        $url = add_query_arg(['page' => self::PAGE, 'period' => $period], admin_url('admin.php'));
        $hub = new HubApi();
        try {
            $operation = sanitize_key(wp_unslash($_POST['operation'] ?? ''));
            if ($operation === 'close') {
                $hub->settlement($period, self::options(), true);
            } elseif ($operation === 'correction') {
                $hub->addSettlementCorrection([
                    'id' => 'corr-' . wp_generate_uuid4(), 'period' => $period,
                    'type' => sanitize_key(wp_unslash($_POST['type'] ?? '')),
                    'amount_minor' => Money::parse((string) wp_unslash($_POST['amount'] ?? '')),
                    'reason' => sanitize_text_field(wp_unslash($_POST['reason'] ?? '')),
                    'job' => sanitize_text_field(wp_unslash($_POST['job'] ?? '')),
                    'package' => sanitize_text_field(wp_unslash($_POST['package'] ?? '')),
                    'supplier_id' => sanitize_text_field(wp_unslash($_POST['supplier_id'] ?? '')),
                ]);
            } elseif ($operation === 'csv') {
                $supplier = sanitize_text_field(wp_unslash($_POST['supplier_id'] ?? ''));
                $csv = Settlement::supplierCsv($hub->settlement($period, self::options()), $supplier);
                nocache_headers();
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="barberland-' . $period . '-' . sanitize_file_name($supplier) . '.csv"');
                echo $csv;
                exit;
            } else {
                throw new \InvalidArgumentException('Nepoznata radnja.');
            }
        } catch (\DomainException|\InvalidArgumentException $error) {
            $url = add_query_arg('bl_notice', rawurlencode($error->getMessage()), $url);
        }
        wp_safe_redirect($url);
        exit;
    }

    public static function page(): void
    {
        self::authorize();
        $period = sanitize_text_field(wp_unslash($_GET['period'] ?? wp_date('Y-m')));
        echo '<div class="wrap"><h1>Obračun razdoblja</h1>';
        echo '<p>Paket ulazi u razdoblje potvrđene doznake pouzeća. Isporuka bez doznake ostaje otvorena stavka. Zaključeno razdoblje se ne mijenja; kasnije promjene su korekcije s vezom na izvorni paket. Ovo je upravljački pregled, ne račun ni isplata.</p>';
        if (isset($_GET['bl_notice'])) {
            echo '<div class="notice notice-error"><p>' . esc_html(rawurldecode((string) wp_unslash($_GET['bl_notice']))) . '</p></div>';
        }
        try {
            $statement = (new HubApi())->settlement($period, [
                'common_costs' => self::parseCosts((string) wp_unslash($_GET['common_costs'] ?? '')),
                'jan_fee_minor' => isset($_GET['jan_fee']) && $_GET['jan_fee'] !== '' ? Money::parse((string) wp_unslash($_GET['jan_fee'])) : 0,
            ]);
        } catch (\DomainException|\InvalidArgumentException $error) {
            echo '<div class="notice notice-error"><p>' . esc_html($error->getMessage()) . '</p></div></div>';
            return;
        }
        $t = $statement['totals'];
        $rows = [
            'Naplaćeno pouzeće (doznačeno)' => $t['gross_minor'], 'GLS odbitci doznake' => -$t['cod_fees_minor'],
            'Nabava dobavljača' => -$t['purchase_minor'], 'Standard dostave po paketu' => -$t['shipping_standard_minor'],
            'Standard prikupa' => -$t['pickup_standard_minor'], 'Korekcije' => $t['corrections_minor'],
            'Doprinos' => $t['contribution_minor'], 'Zajednički troškovi' => -$t['common_costs_minor'],
            'Za podjelu' => $t['distributable_minor'], 'Ivan (50 %)' => $statement['shares']['ivan_minor'],
            'Jan (50 %, prije naknade)' => $statement['shares']['jan_before_fee_minor'],
            'Janova naknada Hogaru' => -$statement['shares']['jan_fee_minor'],
            'Jan nakon naknade' => $statement['shares']['jan_after_fee_minor'],
        ];
        printf('<h2>%s · %s</h2><table class="widefat striped" style="max-width:40rem"><tbody>', esc_html($statement['period']),
            $statement['status'] === 'closed' ? 'zaključeno ' . esc_html($statement['closed_at']) : 'nacrt');
        foreach ($rows as $label => $amount) {
            printf('<tr><th>%s</th><td style="text-align:right">%s €</td></tr>', esc_html($label), esc_html(Money::decimal($amount)));
        }
        echo '</tbody></table><h2>Dobavljači</h2><table class="widefat striped" style="max-width:40rem"><thead><tr><th>Dobavljač</th><th>Nabava</th><th>Odobrenja</th><th>Obveza</th><th></th></tr></thead><tbody>';
        foreach ($statement['suppliers'] as $supplier => $line) {
            printf('<tr><td>%s</td><td>%s €</td><td>%s €</td><td><strong>%s €</strong></td><td>', esc_html($supplier),
                esc_html(Money::decimal($line['purchase_minor'])), esc_html(Money::decimal($line['credits_minor'])), esc_html(Money::decimal($line['payable_minor'])));
            self::form($period, 'csv', 'CSV za dobavljača', ['supplier_id' => $supplier]);
            echo '</td></tr>';
        }
        echo '</tbody></table><h2>Paketi u razdoblju</h2><table class="widefat striped"><thead><tr><th>Referenca</th><th>Doznaka</th><th>Pouzeće</th><th>Odbitak</th><th>Nabava</th><th>Doprinos</th></tr></thead><tbody>';
        foreach ($statement['packages'] as $line) {
            printf('<tr><td>%s%s</td><td>%s %s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>', esc_html($line['client_reference']),
                $line['carried_from'] ? ' (preneseno iz ' . esc_html($line['carried_from']) . ')' : '', esc_html($line['remittance']), esc_html($line['received_on']),
                esc_html(Money::decimal($line['gross_minor'])), esc_html(Money::decimal($line['cod_fee_minor'])),
                esc_html(Money::decimal(array_sum($line['purchase']))), esc_html(Money::decimal($line['contribution_minor'])));
        }
        echo '</tbody></table>';
        if ($statement['open_items']) {
            echo '<h2>Otvorene stavke (nisu u rezultatu)</h2><ul>';
            foreach ($statement['open_items'] as $item) {
                printf('<li>%s · %s · pouzeće %s € · nabava %s €</li>', esc_html($item['client_reference']),
                    esc_html(ShipmentSimulation::STATUS_LABELS[$item['status']] ?? $item['status']),
                    esc_html(Money::decimal($item['cod_minor'])), esc_html(Money::decimal($item['purchase_minor'])));
            }
            echo '</ul>';
        }
        if ($statement['status'] !== 'closed') {
            echo '<h2>Zaključi razdoblje</h2>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('barberland_settlement');
            echo '<input type="hidden" name="action" value="barberland_settlement"><input type="hidden" name="operation" value="close"><input type="hidden" name="period" value="' . esc_attr($period) . '">';
            echo '<p><label>Zajednički troškovi (redak „naziv;iznos”)<br><textarea name="common_costs" rows="3" cols="50"></textarea></label></p>';
            echo '<p><label>Janova naknada Hogaru (EUR) <input name="jan_fee" size="8"></label> <label>Neparni cent <select name="odd_cent_owner"><option value="ivan">Ivan</option><option value="jan">Jan</option></select></label></p>';
            echo '<p><button class="button button-primary">Zaključi ' . esc_html($period) . '</button></p></form>';
            echo '<h2>Korekcija</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('barberland_settlement');
            echo '<input type="hidden" name="action" value="barberland_settlement"><input type="hidden" name="operation" value="correction"><input type="hidden" name="period" value="' . esc_attr($period) . '">';
            echo '<select name="type">';
            foreach (Settlement::CORRECTIONS as $type => $label) {
                echo '<option value="' . esc_attr($type) . '">' . esc_html($label) . '</option>';
            }
            echo '</select> Narudžba <input name="job" size="30" placeholder="referenca posla"> Paket <input name="package" size="3" placeholder="P1"> Dobavljač <input name="supplier_id" size="8"> Iznos <input name="amount" size="7"> Razlog <input name="reason" size="30"> <button class="button">Dodaj korekciju</button></form>';
        }
        echo '</div>';
    }

    private static function form(string $period, string $operation, string $label, array $fields): void
    {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline">';
        wp_nonce_field('barberland_settlement');
        echo '<input type="hidden" name="action" value="barberland_settlement"><input type="hidden" name="operation" value="' . esc_attr($operation) . '"><input type="hidden" name="period" value="' . esc_attr($period) . '">';
        foreach ($fields as $name => $value) {
            echo '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '">';
        }
        echo '<button class="button">' . esc_html($label) . '</button></form>';
    }
}
