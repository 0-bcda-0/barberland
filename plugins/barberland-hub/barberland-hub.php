<?php
/**
 * Plugin Name: Barberland Hub — lokalni POC
 * Description: Lokalni Woo POC i administratorska HTTPS provjera i pregled kataloga Nishman staginga.
 * Version: 1.0.0-rc.9
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce, barberland-supplier
 */
declare(strict_types=1);

namespace Barberland\Poc;

defined('ABSPATH') || exit;

add_action('before_woocommerce_init', static function (): void {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

register_activation_hook(__FILE__, static function (): void {
    if (class_exists(StagingLink::class) && StagingLink::role('hub')) {
        return;
    }
    if (!function_exists(__NAMESPACE__ . '\\local_only') || !local_only()) {
        wp_die('Hub POC zahtijeva lokalnu kopiju i Barberland Supplier POC.');
    }
});

add_action('plugins_loaded', static function (): void {
    if (class_exists(StagingLink::class) && StagingLink::role('hub') && class_exists('WooCommerce')) {
        require_once __DIR__ . '/includes/LocalSupplierClient.php';
        require_once __DIR__ . '/includes/ShipmentSimulation.php';
        require_once __DIR__ . '/includes/HostedPilot.php';
        require_once __DIR__ . '/includes/HostedCheckout.php';
        require_once __DIR__ . '/includes/StagingLinkAdmin.php';
        HostedCheckout::register();
        StagingLinkAdmin::register();
        return;
    }
    if (!function_exists(__NAMESPACE__ . '\\local_only') || !local_only() || !class_exists('WooCommerce')) {
        return;
    }
    require_once __DIR__ . '/includes/Workflow.php';
    require_once __DIR__ . '/includes/ShipmentSimulation.php';
    require_once __DIR__ . '/includes/MyGlsSearchExport.php';
    require_once __DIR__ . '/includes/MyGlsTrackingImport.php';
    require_once __DIR__ . '/includes/CodRemittance.php';
    require_once __DIR__ . '/includes/PackageCancellation.php';
    require_once __DIR__ . '/includes/Settlement.php';
    require_once __DIR__ . '/includes/SupplierLink.php';
    require_once __DIR__ . '/includes/OrderQueue.php';
    require_once __DIR__ . '/includes/HubApi.php';
    require_once __DIR__ . '/includes/MyGlsApiTracking.php';
    require_once __DIR__ . '/includes/RemoteAdmin.php';
    if (Protocol::role('hub')) {
        (new RemoteAdmin())->register();
        require_once __DIR__ . '/includes/MyGlsTracker.php';
        MyGlsTracker::register();
        require_once __DIR__ . '/includes/ShipmentAdmin.php';
        ShipmentAdmin::register();
        require_once __DIR__ . '/includes/SettlementAdmin.php';
        SettlementAdmin::register();
        require_once __DIR__ . '/includes/Checkout.php';
        require_once __DIR__ . '/includes/CheckoutGateway.php';
        Checkout::register();
        if (defined('BARBERLAND_POC_WP_QUEUE') && BARBERLAND_POC_WP_QUEUE) {
            require_once __DIR__ . '/includes/LocalSupplierClient.php';
            OrderQueue::register();
        }
    }
    add_action('rest_api_init', static function (): void { if (Protocol::role('hub')) (new HubApi())->register(); });
    require_once __DIR__ . '/includes/Admin.php';
    add_action('init', static function (): void {
        register_post_status('wc-bl-wait', ['label'=>'Lokalna provjera zalihe','public'=>false,'show_in_admin_all_list'=>true,'show_in_admin_status_list'=>true]);
        register_post_status('wc-bl-poc', ['label' => 'Barberland POC', 'public' => false, 'show_in_admin_all_list' => true, 'show_in_admin_status_list' => true, 'label_count' => _n_noop('Barberland POC (%s)', 'Barberland POC (%s)', 'barberland-poc')]);
    });
    add_filter('wc_order_statuses', static function (array $statuses): array {
        $statuses['wc-bl-wait'] = 'Lokalna provjera zalihe';
        $statuses['wc-bl-poc'] = 'Barberland POC';
        return $statuses;
    });
    (new Admin())->register();
    add_filter('woocommerce_is_purchasable', static function (bool $purchasable, $product): bool {
        return $product->get_meta('_barberland_poc_fixture') ? false : $purchasable;
    }, 99, 2);
}, 30);
