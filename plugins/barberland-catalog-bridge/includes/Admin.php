<?php
declare(strict_types=1);

namespace Barberland\CatalogBridge;

final class Admin
{
    private const PAGE = 'barberland-catalog-bridge';
    private const ACTION = 'barberland_catalog_bridge';

    public function __construct(private Connection $connection, private Catalogue $catalogue) {}

    public function register(): void
    {
        add_action('admin_menu', function (): void {
            add_submenu_page('woocommerce', 'Barberland katalog', 'Barberland katalog', 'manage_options', self::PAGE, [$this, 'page']);
        });
        add_action('admin_post_' . self::ACTION, [$this, 'handle']);
        if ($this->connection->role() === 'import') {
            add_filter('woocommerce_is_purchasable', static function (bool $allowed, \WC_Product $product): bool {
                return $allowed && !$product->get_meta('_bl_catalog_source_key');
            }, 99, 2);
        }
    }

    private function authorize(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Potreban je administratorski pristup.', '', ['response' => 403]);
        }
    }

    public function handle(): void
    {
        $this->authorize();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_die('Radnja zahtijeva slanje obrasca.', '', ['response' => 405]);
        }
        check_admin_referer(self::ACTION);
        $operation = $_POST['operation'] ?? '';
        if (!in_array($operation, ['settings', 'import'], true)) {
            wp_die('Nepoznata radnja.', '', ['response' => 400]);
        }
        try {
            if ($operation === 'settings') {
                $this->connection->save(wp_unslash($_POST));
                delete_transient('bl_catalog_result_' . get_current_user_id());
            } else {
                $result = $this->catalogue->import();
                set_transient('bl_catalog_result_' . get_current_user_id(), $result, HOUR_IN_SECONDS);
            }
        } catch (\InvalidArgumentException|\RuntimeException|\JsonException $error) {
            wp_die(esc_html($error->getMessage()), 'Barberland katalog', ['response' => 400, 'back_link' => true]);
        }
        wp_safe_redirect(admin_url('admin.php?page=' . self::PAGE . '&result=ok'));
        exit;
    }

    private function form(string $operation): void
    {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field(self::ACTION);
        echo '<input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '">';
        echo '<input type="hidden" name="operation" value="' . esc_attr($operation) . '">';
    }

    public function page(): void
    {
        $this->authorize();
        $config = $this->connection->config();
        $import = $this->connection->role() === 'import';
        echo '<div class="wrap"><h1>Barberland katalog</h1><p>' . esc_html(
            $import ? 'Ručno povlačenje dogovorenih proizvoda u WooCommerce skice.' : 'Čitajući izvoz odabranih objavljenih proizvoda.'
        ) . '</p>';
        if (($_GET['result'] ?? '') === 'ok') {
            echo '<div class="notice notice-success inline"><p>Radnja je izvršena.</p></div>';
        }
        $this->form('settings');
        if ($import) {
            echo '<p><label for="bl-origin">Glavna adresa dobavljačeve trgovine</label><br>';
            echo '<input type="url" id="bl-origin" class="regular-text" name="origin" value="' . esc_attr($config['origin']) . '"></p>';
        }
        $items = [];
        foreach ($config['items'] as $id => $code) {
            $items[] = $id . ':' . $code;
        }
        echo '<p><label for="bl-items">Dopušteni proizvodi, jedan ID:SKU ili ID:EAN po retku</label><br>';
        echo '<textarea id="bl-items" class="large-text" name="items" rows="3">' . esc_textarea(implode("\n", $items)) . '</textarea></p>';
        echo '<p><label for="bl-key">Ključ veze</label><br><input type="password" id="bl-key" name="key" class="regular-text" autocomplete="new-password"></p>';
        if ($config['key'] !== '') {
            echo '<p>Ključ je spremljen. Prazno polje zadržava postojeći ključ.</p>';
        }
        echo '<p><label><input type="checkbox" name="enabled" value="1" ' . checked($config['enabled'], true, false) . '> Uključi vezu kataloga</label></p>';
        submit_button('Spremi postavke');
        echo '</form>';
        if ($import && $config['enabled']) {
            $this->form('import');
            submit_button('Uvezi u skice', 'secondary');
            echo '</form>';
            $result = get_transient('bl_catalog_result_' . get_current_user_id());
            if (is_array($result)) {
                echo '<h2>Rezultat posljednjeg uvoza</h2><ul>';
                foreach ($result as $sourceId => $id) {
                    $product = wc_get_product($id);
                    if ($product && $product->get_meta('_bl_catalog_source_key')) {
                        printf('<li>Izvor %s · <a href="%s">%s</a></li>', esc_html((string) $sourceId), esc_url(get_edit_post_link($id, 'raw')), esc_html($product->get_name()));
                    }
                }
                echo '</ul>';
            }
        }
        echo '</div>';
    }
}
