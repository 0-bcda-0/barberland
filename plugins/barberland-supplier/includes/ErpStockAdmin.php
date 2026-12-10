<?php
declare(strict_types=1);

namespace Barberland\Poc;

final class ErpStockAdmin
{
    private const PAGE = 'barberland-erp-stock-poc';
    private const ACTION = 'barberland_poc_verify_erp_stock';

    public static function register(): void
    {
        add_action('admin_menu', static function (): void {
            add_submenu_page('woocommerce', 'Usklađivanje zalihe', 'Usklađivanje zalihe', 'manage_woocommerce',
                self::PAGE, [self::class, 'page']);
        });
        add_action('admin_post_' . self::ACTION, [self::class, 'submit']);
    }

    private static function request(string $method, array $params = []): \WP_REST_Response
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die('Nemate pristup usklađivanju zalihe.', '', ['response' => 403]);
        }
        $id = wc_get_product_id_by_sku('SOURCE-' . BARBERLAND_POC_ERP_SKU);
        $request = new \WP_REST_Request($method, '/barberland-supplier/v1/erp-reconciliations/' . $id);
        $request->set_body_params($params);
        return rest_do_request($request);
    }

    public static function submit(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_die('Radnja zahtijeva slanje obrasca.', '', ['response' => 405]);
        }
        check_admin_referer(self::ACTION);
        $response = self::request('POST', [
            'incident' => wp_unslash($_POST['incident'] ?? ''),
            'verified_quantity' => wp_unslash($_POST['verified_quantity'] ?? ''),
            'verification_ref' => wp_unslash($_POST['verification_ref'] ?? ''),
        ]);
        if ($response->is_error()) {
            wp_die(esc_html($response->as_error()->get_error_message()), 'Usklađivanje zalihe',
                ['response' => $response->get_status(), 'back_link' => true]);
        }
        wp_safe_redirect(admin_url('admin.php?page=' . self::PAGE));
        exit;
    }

    public static function page(): void
    {
        $response = self::request('GET');
        echo '<div class="wrap"><h1>Usklađivanje zalihe</h1>';
        $result = $response->get_data();
        $record = $result['reconciliation'] ?? null;
        if ($response->is_error() && $response->get_status() !== 404) {
            printf('<p>%s</p></div>', esc_html($response->as_error()->get_error_message()));
            return;
        }
        if (!$record) {
            echo '<p>Nema evidentiranih neslaganja probne zalihe.</p></div>';
            return;
        }
        printf('<p><strong>%s</strong> · trenutačno u WooCommerceu %d</p>', esc_html(BARBERLAND_POC_ERP_SKU),
            (int) $result['current_woo_quantity']);
        printf('<p>Prijavljeno stanje %d · Woo stanje pri prijavi %d</p>', $record['reported_quantity'], $record['woo_quantity']);
        if ($record['state'] === 'resolved') {
            printf('<p>Usklađeno prema dokumentu %s.</p></div>', esc_html($record['resolution']['verification_ref']));
            return;
        }
        echo '<p>Prodaja artikla pauzirana je do usklađivanja. Potvrdi podatak iz svježeg izvještaja nakon obrade otvorenih narudžbi.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field(self::ACTION);
        printf('<input type="hidden" name="action" value="%s"><input type="hidden" name="incident" value="%s">',
            esc_attr(self::ACTION), esc_attr($record['incident']));
        echo '<p><label>Provjerena količina <input type="number" min="0" name="verified_quantity" required></label></p>';
        echo '<p><label>Referenca izvještaja <input name="verification_ref" maxlength="48" pattern="[a-zA-Z0-9_\-]+" required></label></p>';
        submit_button('Potvrdi usklađivanje');
        echo '</form></div>';
    }
}
