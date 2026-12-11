<?php
declare(strict_types=1);

namespace Barberland\Poc;

/**
 * The supplier's whole job in the standard Woo order screen: read the order,
 * print the label Barberland created, stick it on the box and confirm handover.
 */
final class SupplierDesk
{
    public static function register(): void
    {
        add_action('woocommerce_admin_order_data_after_order_details', [self::class, 'panel']);
        add_action('admin_post_barberland_supplier_label', [self::class, 'download']);
        add_action('admin_post_barberland_supplier_handover', [self::class, 'confirmHandover']);
    }

    private static function remote(mixed $order): ?\WC_Order
    {
        return $order instanceof \WC_Order && $order->get_meta('_barberland_remote') === '1'
            && $order->get_meta('_barberland_poc_role') === 'supplier' ? $order : null;
    }

    public static function panel(mixed $order): void
    {
        $order = self::remote($order);
        $instruction = $order ? $order->get_meta('_barberland_poc_instruction') : null;
        if (!$order || !is_array($instruction)) {
            return;
        }
        $direct = $instruction['mode'] === 'DIRECT_TO_CUSTOMER';
        echo '<div class="order_data_column" style="width:100%;clear:both"><h3>Barberland — što napraviti</h3>';
        echo '<p>Nije prava narudžba ili pošiljka.</p><ol>';
        echo '<li>Uzmi artikle s popisa ispod i stavi ih u kutiju.</li>';
        if ($direct) {
            echo '<li>Ispiši GLS naljepnicu i zalijepi je na kutiju. Pouzeće na naljepnici: <strong>'
                . esc_html(Money::decimal($instruction['cod_minor'])) . ' €</strong>.</li>';
        } else {
            echo '<li><strong>Ne šalji kupcu.</strong> Pripremi kutiju za Barberlandovo preuzimanje.</li>';
        }
        echo '<li>Kad kutija ode, potvrdi predaju.</li></ol>';
        echo '<p>Iznos ovog Woo naloga je nabavna vrijednost za Hogar. Pouzeće naplaćuje GLS za Hogar.<br>Referenca '
            . esc_html($order->get_meta('_barberland_poc_reservation')) . '</p>';
        if ($order->has_status('cancelled')) {
            echo '<p><strong>Barberland je otkazao ovaj nalog. Ne šalji robu.</strong></p></div>';
            return;
        }
        $labels = $order->get_meta('_bl_gls_labels');
        if ($direct && is_array($labels) && $labels) {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin:.5em 0">';
            wp_nonce_field('barberland_supplier_label_' . $order->get_id());
            echo '<input type="hidden" name="action" value="barberland_supplier_label"><input type="hidden" name="order_id" value="' . (int) $order->get_id() . '">';
            echo 'GLS ' . esc_html($order->get_meta('_bl_gls_client_reference')) . ' · A4 početna pozicija <select name="position">';
            foreach ([1, 2, 3, 4] as $position) {
                echo '<option value="' . $position . '">' . $position . '</option>';
            }
            echo '</select> <button class="button">Ispiši GLS naljepnicu</button></form>';
        } elseif ($direct) {
            echo '<p>GLS naljepnica još se izrađuje. Osvježi stranicu za minutu.</p>';
        }
        if ($order->get_meta('_bl_handover_at') !== '') {
            echo '<p><strong>Predano ' . esc_html(wp_date('j.n.Y. H:i', (int) $order->get_meta('_bl_handover_at'))) . '.</strong></p>';
        } elseif (!$direct || (is_array($labels) && $labels)) {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('barberland_supplier_handover_' . $order->get_id());
            echo '<input type="hidden" name="action" value="barberland_supplier_handover"><input type="hidden" name="order_id" value="' . (int) $order->get_id() . '">';
            echo '<button class="button button-primary">' . ($direct ? 'Predano GLS-u' : 'Predano Barberlandu') . '</button></form>';
        }
        echo '</div>';
    }

    private static function authorizedOrder(string $action): \WC_Order
    {
        $id = absint($_POST['order_id'] ?? 0);
        if (!Protocol::role('supplier') || !current_user_can('edit_shop_orders')) {
            wp_die('Nemaš pristup Barberlandovim nalozima.', '', ['response' => 403]);
        }
        check_admin_referer($action . '_' . $id);
        $order = self::remote(wc_get_order($id));
        if (!$order) {
            wp_die('Nalog nije Barberlandov.', '', ['response' => 404]);
        }
        return $order;
    }

    public static function labelPdf(\WC_Order $order, int $position): string
    {
        $labels = $order->get_meta('_bl_gls_labels');
        if ($order->has_status('cancelled') || !is_array($labels) || !isset($labels[$position])) {
            throw new \DomainException('Naljepnica nije dostupna.');
        }
        return base64_decode($labels[$position], true) ?: throw new \DomainException('Naljepnica nije dostupna.');
    }

    public static function download(): void
    {
        $order = self::authorizedOrder('barberland_supplier_label');
        try {
            $pdf = self::labelPdf($order, (int) ($_POST['position'] ?? 0));
        } catch (\DomainException $error) {
            wp_die(esc_html($error->getMessage()), '', ['response' => 409]);
        }
        nocache_headers();
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="gls-' . sanitize_file_name($order->get_meta('_bl_gls_client_reference')) . '.pdf"');
        echo $pdf;
        exit;
    }

    public static function handover(\WC_Order $order): array
    {
        return (new SupplierApi())->handover($order->get_meta('_barberland_poc_reservation'));
    }

    public static function confirmHandover(): void
    {
        $order = self::authorizedOrder('barberland_supplier_handover');
        try {
            self::handover($order);
        } catch (\DomainException $error) {
            wp_die(esc_html($error->getMessage()), '', ['response' => 409]);
        }
        wp_safe_redirect($order->get_edit_order_url());
        exit;
    }
}
