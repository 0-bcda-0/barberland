<?php
declare(strict_types=1);

use Barberland\Poc\Money;

if (PHP_SAPI !== 'cli' || !in_array($argc, [3, 4], true) || !ctype_digit($argv[2])
    || ($argc === 4 && $argv[3] !== 'rest')) {
    exit(1);
}
$site = realpath($argv[1]);
$configPath = $site ? $site . '/wp-config.php' : '';
if (!is_file($configPath)) {
    throw new RuntimeException('Use a prepared local Woo peer.');
}
$config = file_get_contents($configPath);
if (!str_contains($config, "define('BARBERLAND_LOCAL_POC', true)")
    || !str_contains($config, "define('WP_ENVIRONMENT_TYPE', 'local')")
    || !preg_match("~define\('DB_HOST', '127\.0\.0\.1:[0-9]{1,5}'\)~", $config)
    || !preg_match("~define\('WP_HOME', 'http://(127\.0\.0\.1:(944[789]|9450))'\)~", $config, $matches)) {
    throw new RuntimeException('Use a prepared local Woo peer.');
}
$_SERVER['HTTP_HOST'] = $matches[1];
$_SERVER['REQUEST_URI'] = '/';
require $site . '/wp-load.php';

$order = wc_get_order((int) $argv[2]);
if (!$order || $order->get_meta('_barberland_poc') !== '1' || $order->get_meta('_barberland_origin') !== 'barberland') {
    throw new RuntimeException('A marked local Barberland order is required.');
}

$role = $order->get_meta('_barberland_poc_role');
if ($argc === 4) {
    $admin = get_user_by('login', 'barberland_poc');
    if ($role !== 'customer' || $matches[1] !== '127.0.0.1:9447' || !$admin) {
        throw new RuntimeException('Use the marked customer order on the local Hub.');
    }
    wp_set_current_user($admin->ID);
    $lists = [];
    foreach (['processing', 'on-hold'] as $status) {
        $request = new WP_REST_Request('GET', '/wc/v3/orders');
        $request->set_query_params([
            'include' => [$order->get_id()],
            'status' => $status,
            '_fields' => 'id,status,total,shipping_total,line_items',
        ]);
        $response = rest_do_request($request);
        if ($response->is_error()) {
            throw new RuntimeException('Woo REST order query failed for status ' . $status . '.');
        }
        $lists[$status] = $response->get_data();
    }
    echo json_encode($lists, JSON_THROW_ON_ERROR), PHP_EOL;
    exit;
}

$lines = [];
foreach ($order->get_items() as $item) {
    $product = $item->get_product();
    if (!$product) {
        throw new RuntimeException('The local Woo order item has no product.');
    }
    $sourceSku = $product->get_meta($role === 'customer' ? '_bl_remote_source' : '_bl_supplier_fixture');
    if (!is_string($sourceSku) || $sourceSku === '') {
        throw new RuntimeException('A test order item is missing its source SKU.');
    }
    $lines[$sourceSku] = ['quantity' => $item->get_quantity(), 'total_minor' => Money::parse((string) $item->get_total())];
}

echo json_encode([
    'role' => $role,
    'reference' => $order->get_meta('_barberland_poc_reservation'),
    'status' => $order->get_status(),
    'total_minor' => Money::parse((string) $order->get_total()),
    'refunded_minor' => array_sum(array_map(static fn ($refund): int => Money::parse((string) $refund->get_amount()), $order->get_refunds())),
    'package_refunds' => $order->get_meta('_bl_package_refunds'),
    'customer_note' => $order->get_customer_note(),
    'refunds' => array_map(static fn ($refund): array => [
        'id' => $refund->get_id(), 'amount_minor' => Money::parse((string) $refund->get_amount()),
        'package' => $refund->get_meta('_bl_package_refund'),
    ], $order->get_refunds()),
    'label_reference' => $order->get_meta('_bl_gls_client_reference'),
    'handover_at' => $order->get_meta('_bl_handover_at'),
    'supplier_orders' => $order->get_meta('_bl_remote_supplier_orders'),
    'instruction' => $order->get_meta('_barberland_poc_instruction'),
    'shipping' => $order->get_address('shipping'),
    'billing_company' => $order->get_billing_company(),
    'billing_email' => $order->get_billing_email(),
    'lines' => $lines,
], JSON_THROW_ON_ERROR), PHP_EOL;
