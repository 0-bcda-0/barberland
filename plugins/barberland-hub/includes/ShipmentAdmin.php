<?php
declare(strict_types=1);

namespace Barberland\Poc;

final class ShipmentAdmin
{
    private const PAGE = 'barberland-gls-simulation';
    public static function register(): void
    {
        add_action('admin_menu', static function (): void {
            $screen = add_submenu_page('barberland-poc', 'GLS simulacija', 'GLS simulacija', 'manage_woocommerce', self::PAGE, [self::class, 'page']);
            if ($screen) {
                add_action('load-' . $screen, static function (): void {
                    if (self::isSearchUpload()) {
                        self::authorize();
                        check_admin_referer('barberland_poc_search_export');
                    }
                });
            }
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
            $operation = sanitize_key(wp_unslash($_POST['operation'] ?? ''));
            if ($operation === 'mygls_settings') {
                MyGlsTracker::save([
                    'client' => wp_unslash($_POST['mygls_client'] ?? ''), 'username' => wp_unslash($_POST['mygls_username'] ?? ''),
                    'password' => wp_unslash($_POST['mygls_password'] ?? ''), 'environment' => wp_unslash($_POST['mygls_environment'] ?? ''),
                    'clear' => !empty($_POST['mygls_clear']),
                ]);
                wp_safe_redirect(add_query_arg('bl_mygls', 'saved', $url));
                exit;
            }
            if ($operation === 'mygls_poll') {
                MyGlsTracker::run();
                wp_safe_redirect(add_query_arg('bl_mygls', 'polled', $url));
                exit;
            }
            $ref = Protocol::reference(wp_unslash($_POST['reference'] ?? ''));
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
        } catch (\DomainException|\InvalidArgumentException|\RuntimeException $error) {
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
        self::apiTracking();
        self::searchExport();
        echo '<table class="widefat striped"><thead><tr><th>Woo nalog</th><th>Paketi</th><th>Naljepnice</th></tr></thead><tbody>';
        foreach (array_reverse((new HubApi())->listing()['jobs']) as $reference => $job) {
            if ($job['status'] !== 'committed' && empty($job['shipments'])) {
                continue;
            }
            printf('<tr><td>#%d</td><td>', $job['woo_order_id']);
            foreach ($job['shipments'] ?? [] as $suffix => $shipment) {
                printf('<p><strong>%s</strong> · %s € · %s</p>', esc_html($shipment['number']), esc_html(Money::decimal($shipment['cod_minor'])), esc_html(ShipmentSimulation::STATUS_LABELS[$shipment['status']]));
                printf('<p>Referenca klijenta <code>%s</code></p>', esc_html($shipment['client_reference']
                    ?? ShipmentSimulation::clientReference($job['woo_order_id'], $suffix)));
                if (isset($shipment['gls_parcel_number'])) {
                    printf('<p>Broj GLS paketa <code>%s</code></p>', esc_html($shipment['gls_parcel_number']));
                }
                $cancellation = $job['package_cancellations'][$suffix] ?? null;
                if ($cancellation) {
                    $labels = ['cancelling' => 'otkaz u tijeku', 'cancelled' => 'otkazan prije predaje',
                        'refused' => 'otkaz odbijen', 'conflict' => 'SUKOB: skeniran tijekom otkaza'];
                    printf('<p>Otkaz paketa: <strong>%s</strong>%s</p>', esc_html($labels[$cancellation['status']] ?? $cancellation['status']),
                        isset($cancellation['reason']) ? ' — ' . esc_html($cancellation['reason']) : '');
                    if (isset($cancellation['late_scan'])) {
                        printf('<p><strong>SUKOB: GLS je skenirao otkazani paket (%s).</strong> Roba je oslobođena i povrat kupcu upisan; provjeri ručno gdje je paket.</p>',
                            esc_html(ShipmentSimulation::STATUS_LABELS[$cancellation['late_scan']['status']] ?? $cancellation['late_scan']['status']));
                    }
                }
                foreach ($job['plan']['packages'] ?? [] as $package) {
                    if ($package['reference_suffix'] !== $suffix) {
                        continue;
                    }
                    foreach (array_unique(array_column($package['lines'], 'supplier_id')) as $supplier) {
                        $part = $job['parts'][$supplier] ?? [];
                        printf('<p>%s: naljepnica %s · %s</p>', esc_html($supplier),
                            !empty($part['label']) ? 'kod dobavljača' : ($package['mode'] === 'direct' ? 'čeka slanje' : 'nije potrebna'),
                            !empty($part['handover']) ? 'predano ' . esc_html(wp_date('j.n. H:i', $part['handover']['at'])) : 'nije predano');
                    }
                }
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

    private static function searchExport(): void
    {
        $preview = null;
        $summary = null;
        if (self::isSearchUpload()) {
            $file = $_FILES['bl_gls_csv'] ?? [];
            try {
                if (($file['error'] ?? null) !== UPLOAD_ERR_OK
                    || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
                    throw new \InvalidArgumentException('Odaberi MyGLS CSV.');
                }
                $contents = file_get_contents($file['tmp_name'], false, null, 0, MyGlsSearchExport::MAX_BYTES + 1);
                if ($contents === false) {
                    throw new \RuntimeException('CSV se ne može pročitati.');
                }
                $preview = MyGlsSearchExport::preview($contents);
                if (($_POST['bl_search_export'] ?? '') === 'apply') {
                    $summary = (new HubApi())->importMyGlsTracking($preview['rows']);
                }
            } catch (\DomainException|\RuntimeException|\InvalidArgumentException $error) {
                echo '<div class="notice notice-error"><p>' . esc_html($error->getMessage()) . '</p></div>';
            }
        }
        echo '<h2>Pregled MyGLS popisa paketa</h2>';
        echo '<p>Paketi se povezuju prema polju Referenca klijenta. Iznosi u CSV-u su planirana pouzeća iz adresnica.</p>';
        echo '<form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin.php?page=' . self::PAGE)) . '">';
        wp_nonce_field('barberland_poc_search_export');
        echo '<p><label>MyGLS SearchExport CSV <input type="file" name="bl_gls_csv" accept=".csv,text/csv" required></label></p>';
        echo '<p><button class="button" name="bl_search_export" value="preview">Prikaži pakete</button> ';
        echo '<button class="button button-primary" name="bl_search_export" value="apply">Ažuriraj statuse</button></p>';
        echo '</form>';
        if ($preview === null) {
            return;
        }
        printf('<p>Pronađeno %d jedinstvenih paketa u %d redaka. Dostavljeno %d.</p>',
            count($preview['rows']), $preview['scanned'], $preview['delivered']);
        if ($summary !== null) {
            printf('<p>Povezano %d · promijenjeno %d · bez pripremljenog paketa %d · nepoznati GLS status %d.</p>',
                $summary['linked'], $summary['updated'], $summary['unmatched'], $summary['unmapped']);
            if ($summary['conflicts'] > 0) {
                printf('<p><strong>SUKOB: %d otkazanih paketa GLS i dalje prevozi. Provjeri ih ručno.</strong></p>', $summary['conflicts']);
            }
        }
        foreach ($preview['reported_cod_minor'] as $currency => $amount) {
            printf('<p>Iznos pouzeća iz adresnica %s %s</p>', esc_html(Money::decimal($amount)), esc_html($currency));
        }
        if (!$preview['rows']) {
            return;
        }
        echo '<table class="widefat striped"><thead><tr><th>Broj paketa</th><th>Status</th><th>Datum isporuke</th><th>Pouzeće</th><th>Referenca klijenta</th><th>Referenca pouzeća</th></tr></thead><tbody>';
        foreach (array_slice($preview['rows'], 0, 200) as $row) {
            printf('<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
                esc_html($row['number']), esc_html($row['status']), esc_html($row['delivered_on'] ?: '—'),
                esc_html(trim(Money::decimal($row['cod_minor']) . ' ' . $row['currency'])),
                esc_html($row['client_reference']), esc_html($row['cod_reference'] ?: '—'));
        }
        echo '</tbody></table>';
        if (count($preview['rows']) > 200) {
            echo '<p>Tablica prikazuje prvih 200 pronađenih paketa. Ukupni iznosi uključuju sve pronađene pakete.</p>';
        }
    }

    private static function apiTracking(): void
    {
        $settings = MyGlsTracker::settings();
        $last = MyGlsTracker::last();
        echo '<h2>Automatsko praćenje (MyGLS API)</h2>';
        echo '<p>Hub svakih 30 minuta pita MyGLS za statuse otvorenih paketa. Povezuje ih prema Referenci klijenta <code>BL-…</code>. Lozinka ostaje samo u postavkama ovog Huba.</p>';
        if (($_GET['bl_mygls'] ?? '') === 'saved') {
            echo '<div class="notice notice-success"><p>MyGLS postavke su spremljene.</p></div>';
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('barberland_poc_shipment');
        echo '<input type="hidden" name="action" value="barberland_poc_shipment"><input type="hidden" name="operation" value="mygls_settings">';
        printf('<p><label>ClientNumber <input name="mygls_client" inputmode="numeric" value="%s"></label> ', esc_attr((string) ($settings['client'] ?? '')));
        printf('<label>API korisnik (e-mail) <input name="mygls_username" type="email" value="%s" autocomplete="off"></label> ', esc_attr($settings['username'] ?? ''));
        printf('<label>Lozinka <input name="mygls_password" type="password" value="" autocomplete="new-password" placeholder="%s"></label> ',
            esc_attr(isset($settings['password']) ? 'spremljena; prazno je zadržava' : ''));
        echo '<label>Okruženje <select name="mygls_environment">';
        foreach (['test' => 'MyGLS test', 'production' => 'MyGLS produkcija'] as $value => $label) {
            printf('<option value="%s"%s>%s</option>', esc_attr($value), selected($settings['environment'] ?? 'test', $value, false), esc_html($label));
        }
        echo '</select></label></p><p><label><input type="checkbox" name="mygls_clear" value="1"> Obriši postavke i zaustavi praćenje</label></p>';
        submit_button('Spremi MyGLS postavke', 'secondary', 'submit', false);
        echo '</form>';
        if (!MyGlsTracker::configured()) {
            echo '<p>Praćenje je isključeno dok se ne upišu podaci API korisnika.</p>';
            return;
        }
        $next = function_exists('as_next_scheduled_action') ? as_next_scheduled_action(MyGlsTracker::HOOK, [], OrderQueue::GROUP) : false;
        printf('<p>Sljedeća provjera: %s</p>', is_int($next) ? esc_html(wp_date('j.n. H:i', $next)) : 'nije zakazana');
        if ($last) {
            printf('<p>Zadnja provjera %s (%s): praćeno %d paketa, %d upita prema MyGLS-u.</p>', esc_html(wp_date('j.n. H:i', $last['at'])),
                esc_html($last['environment']), (int) ($last['watched'] ?? 0), (int) $last['requests']);
            if (isset($last['error'])) {
                echo '<div class="notice notice-error inline"><p>MyGLS: ' . esc_html($last['error']) . '</p></div>';
            } elseif (isset($last['summary'])) {
                $summary = $last['summary'];
                printf('<p>MyGLS API: povezano %d · promijenjeno %d · nepoznati GLS status %d.</p>',
                    $summary['linked'], $summary['updated'], $summary['unmapped']);
                if ($summary['conflicts'] > 0) {
                    printf('<p><strong>SUKOB: %d otkazanih paketa GLS i dalje prevozi. Provjeri ih ručno.</strong></p>', $summary['conflicts']);
                }
            }
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('barberland_poc_shipment');
        echo '<input type="hidden" name="action" value="barberland_poc_shipment"><input type="hidden" name="operation" value="mygls_poll">';
        submit_button('Provjeri MyGLS sada', 'secondary', 'submit', false);
        echo '</form>';
    }

    private static function isSearchUpload(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['bl_search_export']);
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
