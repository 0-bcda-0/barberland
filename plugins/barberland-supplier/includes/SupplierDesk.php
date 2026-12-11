<?php
declare(strict_types=1);

namespace Barberland\Poc;

/**
 * The supplier's whole job in the standard Woo order screen: read the order,
 * print the label Barberland created, stick it on the box and confirm handover.
 */
final class SupplierDesk
{
    /** Standalone forms printed in the admin footer, outside Woo's own order form. */
    private static array $forms = [];

    public static function register(): void
    {
        add_action('woocommerce_admin_order_data_after_order_details', [self::class, 'panel']);
        add_action('admin_footer', [self::class, 'printForms']);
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
        // The panel sits inside Woo's order form, and HTML does not allow nested forms: a nested
        // <form> tag is dropped and its button would save the Woo order instead. The controls below
        // point to standalone forms printed in the admin footer through the form attribute.
        if ($direct && is_array($labels) && $labels) {
            $form = self::form('barberland_supplier_label', $order);
            echo '<p style="margin:.5em 0">GLS ' . esc_html($order->get_meta('_bl_gls_client_reference'))
                . ' · A4 početna pozicija <select name="position" form="' . esc_attr($form) . '">';
            foreach ([1, 2, 3, 4] as $position) {
                echo '<option value="' . $position . '">' . $position . '</option>';
            }
            echo '</select> <button type="submit" class="button" form="' . esc_attr($form) . '">Ispiši GLS naljepnicu</button></p>';
        } elseif ($direct) {
            echo '<p>GLS naljepnica još se izrađuje. Osvježi stranicu za minutu.</p>';
        }
        if ($order->get_meta('_bl_handover_at') !== '') {
            echo '<p><strong>Predano ' . esc_html(wp_date('j.n.Y. H:i', (int) $order->get_meta('_bl_handover_at'))) . '.</strong></p>';
        } elseif (!$direct || (is_array($labels) && $labels)) {
            $form = self::form('barberland_supplier_handover', $order);
            echo '<p><button type="submit" class="button button-primary" form="' . esc_attr($form) . '">'
                . ($direct ? 'Predano GLS-u' : 'Predano Barberlandu') . '</button></p>';
        }
        echo '</div>';
    }

    private static function form(string $action, \WC_Order $order): string
    {
        $id = 'bl-' . str_replace('_', '-', $action) . '-' . $order->get_id();
        self::$forms[$id] = [$action, $order->get_id()];
        return $id;
    }

    public static function printForms(): void
    {
        foreach (self::$forms as $id => [$action, $orderId]) {
            printf('<form id="%s" method="post" action="%s" hidden><input type="hidden" name="action" value="%s">'
                . '<input type="hidden" name="order_id" value="%d"><input type="hidden" name="bl_desk_nonce" value="%s"></form>',
                esc_attr($id), esc_url(admin_url('admin-post.php')), esc_attr($action), $orderId,
                esc_attr(wp_create_nonce($action . '_' . $orderId)));
        }
        self::$forms = [];
    }

    private static function authorizedOrder(string $action): \WC_Order
    {
        $id = absint($_POST['order_id'] ?? 0);
        if (!Protocol::role('supplier') || !current_user_can('edit_shop_orders')) {
            wp_die('Nemaš pristup Barberlandovim nalozima.', '', ['response' => 403]);
        }
        check_admin_referer($action . '_' . $id, 'bl_desk_nonce');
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
