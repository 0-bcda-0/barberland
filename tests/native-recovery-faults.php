<?php
declare(strict_types=1);

/** Test-only. Interrupt once between a Woo write and its journal update. */
if (!defined('BARBERLAND_LOCAL_POC') || !BARBERLAND_LOCAL_POC
    || !defined('BARBERLAND_POC_ROLE') || wp_get_environment_type() !== 'local') {
    return;
}

$action = BARBERLAND_POC_ROLE === 'supplier'
    ? 'barberland_poc_supplier_order_saved'
    : 'barberland_poc_checkout_saved';
add_action($action, static function (): void {
    $directory = getenv('BARBERLAND_POC_FAULT_DIR');
    $file = $directory ? $directory . '/' . BARBERLAND_POC_ROLE . '.armed' : null;
    if ($file && is_file($file) && rename($file, $file . '.fired')) {
        throw new RuntimeException('Deliberate local interruption after Woo write.');
    }
});

if (BARBERLAND_POC_ROLE === 'supplier') {
    add_action('woocommerce_reduce_order_item_stock', static function ($item, array $change, WC_Order $order): void {
        if ($order->get_created_via() !== 'barberland-remote-poc') {
            return;
        }
        $directory = getenv('BARBERLAND_POC_FAULT_DIR');
        $file = $directory ? $directory . '/stock.armed' : null;
        if ($file && is_file($file) && rename($file, $file . '.fired')) {
            throw new RuntimeException('Deliberate interruption after the first Woo stock write.');
        }
    }, 10, 3);
}

if (BARBERLAND_POC_ROLE === 'supplier') {
    // Hold supplier releases while the file exists, so a GLS scan can arrive during a package cancellation.
    add_filter('rest_pre_dispatch', static function ($result, $server, WP_REST_Request $request) {
        $directory = getenv('BARBERLAND_POC_FAULT_DIR');
        if ($directory && is_file($directory . '/cancel-hold.armed')
            && $request->get_route() === '/barberland-supplier/v1/cancel') {
            return new WP_Error('barberland_test_hold', 'Deliberate local hold of the supplier release.', ['status' => 503]);
        }
        return $result;
    }, 10, 3);
}

if (BARBERLAND_POC_ROLE === 'hub') {
    // Stop once after Woo saved the package refund and before the Hub recorded its ID.
    add_action('barberland_poc_package_refund_saved', static function (): void {
        $directory = getenv('BARBERLAND_POC_FAULT_DIR');
        $file = $directory ? $directory . '/refund.armed' : null;
        if ($file && is_file($file) && rename($file, $file . '.fired')) {
            throw new RuntimeException('Deliberate local interruption after the Woo refund write.');
        }
    });
}
