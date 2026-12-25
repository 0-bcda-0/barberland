<?php
declare(strict_types=1);

namespace Barberland\Poc;

/** Explicit source selection and purchase-price agreement. */
final class SelectedCatalogueAdmin
{
    private const PAGE = 'barberland-selected-catalogue';
    private const OPTION = 'barberland_poc_selected_items';

    public static function parse(string $supplier, string $input): array
    {
        if (strlen($input) > 50000) throw new \InvalidArgumentException('Popis je prevelik za lokalni pilot.');
        $entries = [];
        foreach (preg_split('/\r\n|\r|\n/', $input) as $line) {
            if (trim($line) === '') continue;
            $fields = array_map('trim', explode(';', $line));
            if (count($fields) !== 5 || !preg_match('/^[1-9][0-9]{0,17}$/D', $fields[0])
                || !in_array($fields[4], ['yes','no'], true)) {
                throw new \InvalidArgumentException('Red mora sadržavati ID;SKU ili EAN;nabavna cijena;lokacija;yes ili no.');
            }
            $entries[] = [
                'id'=>(int) $fields[0], 'identifier'=>$fields[1], 'cost_minor'=>Money::parse($fields[2]),
                'location_id'=>$fields[3], 'collectable'=>$fields[4]==='yes',
            ];
        }
        CatalogueContract::selection($supplier, $entries);
        return $entries;
    }

    private static function allowed(): bool
    {
        return self::enabled() && current_user_can('manage_woocommerce');
    }

    private static function enabled(): bool
    {
        return StagingLink::role('supplier') || (CatalogueContract::enabled() && Protocol::role('supplier'));
    }

    private static function option(): string
    {
        return StagingLink::role('supplier') ? StagingLink::CATALOGUE_OPTION : self::OPTION;
    }

    private static function supplier(): string
    {
        if (StagingLink::role('supplier')) {
            return StagingLink::SOURCE;
        }
        return defined('BARBERLAND_POC_SUPPLIER_ID') ? BARBERLAND_POC_SUPPLIER_ID : 'local-supplier';
    }

    public static function register(): void
    {
        if (!self::enabled()) return;
        add_action('admin_menu', static function (): void {
            add_submenu_page('woocommerce', 'Barberland odabir artikala', 'Barberland odabir artikala',
                'manage_woocommerce', self::PAGE, [self::class,'page']);
        });
    }

    public static function page(): void
    {
        if (!self::allowed()) wp_die('Nemate pristup odabiru kataloga.', '', ['response'=>403]);
        $notice = ''; $error = '';
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            check_admin_referer(self::PAGE);
            try {
                $input = wp_unslash($_POST['bl_selected_items'] ?? '');
                if (!is_string($input)) throw new \InvalidArgumentException('Neispravan popis artikala.');
                $entries = self::parse(self::supplier(), $input);
                // Validate every line before the single atomic option update. Never edit Woo products.
                foreach (CatalogueContract::selection(self::supplier(), $entries) as $entry) {
                    SelectedCatalogue::snapshot($entry);
                }
                update_option(self::option(), $entries, false);
                $notice = StagingLink::role('supplier') ? 'Odabir spremljen za ručni pregled s Huba.'
                    : 'Odabir spremljen. Hub sljedećom sinkronizacijom osvježava raspoloživost.';
            } catch (\DomainException|\InvalidArgumentException $exception) {
                $error = $exception->getMessage();
            }
        }
        $lines = [];
        foreach (get_option(self::option(), []) as $entry) {
            $lines[] = implode(';', [$entry['id'],$entry['identifier'],Money::decimal($entry['cost_minor']),
                $entry['location_id'],$entry['collectable']?'yes':'no']);
        }
        echo '<div class="wrap"><h1>Barberland — odobreni artikli</h1>';
        echo '<p>Svaki red predstavlja jedan Woo artikl ili varijaciju. Nabavna cijena u EUR mora biti izričito dogovorena. Ovaj odabir ne mijenja Woo zalihe ni cijene.</p>';
        if ($notice) echo '<div class="notice notice-success"><p>'.esc_html($notice).'</p></div>';
        if ($error) echo '<div class="notice notice-error"><p>'.esc_html($error).'</p></div>';
        echo '<form method="post">';
        wp_nonce_field(self::PAGE);
        echo '<label for="bl_selected_items">ID;SKU ili EAN;nabavna cijena;lokacija;moguće preuzimanje (yes/no)</label>';
        echo '<textarea class="large-text code" id="bl_selected_items" name="bl_selected_items" rows="12">'.esc_textarea(implode("\n", $lines)).'</textarea>';
        echo '<p>Primjer sintetičkog retka: 42;SKU-1;63.50;zg-a;yes. Prazan popis uklanja sve artikle iz odabira.</p>';
        submit_button('Spremi odabir');
        echo '</form></div>';
    }
}
