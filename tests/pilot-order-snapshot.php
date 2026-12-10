<?php
declare(strict_types=1);

use Barberland\Poc\Money;

if (PHP_SAPI !== 'cli' || $argc !== 3 || !ctype_digit($argv[2])) {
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
    || !preg_match("~define\('WP_HOME', 'http://(127\.0\.0\.1:(9447|9448))'\)~", $config, $matches)) {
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
    'supplier_orders' => $order->get_meta('_bl_remote_supplier_orders'),
    'lines' => $lines,
], JSON_THROW_ON_ERROR), PHP_EOL;
