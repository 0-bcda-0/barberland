<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc !== 3) {
    exit(1);
}
$site = realpath($argv[1]);
$config = $site ? file_get_contents($site . '/wp-config.php') : '';
if (!str_contains($config, "define('BARBERLAND_LOCAL_POC', true)")
    || !str_contains($config, "define('WP_ENVIRONMENT_TYPE', 'local')")
    || !str_contains($config, "define('BARBERLAND_POC_ERP_SKU', 'POC-B-CLIPPER')")
    || !preg_match("~define\('DB_HOST', '127\.0\.0\.1:[0-9]{1,5}'\)~", $config)
    || !preg_match("~define\('WP_HOME', 'http://(127\.0\.0\.1:944[89])'\)~", $config, $matches)) {
    throw new RuntimeException('Use a prepared local ERP simulation.');
}
$_SERVER['HTTP_HOST'] = $matches[1];
$_SERVER['REQUEST_URI'] = '/';
$input = json_decode($argv[2], true, 16, JSON_THROW_ON_ERROR);
if ($input['type'] === 'admin-page') {
    define('WP_ADMIN', true);
}
require $site . '/wp-load.php';

$productId = wc_get_product_id_by_sku('SOURCE-' . $input['sku']);
$type = $input['type'];
if ($productId < 1 || !in_array($type, ['woo-update', 'woo-batch', 'view', 'reconcile', 'admin-page'], true)) {
    throw new RuntimeException('Invalid fixture or test request.');
}
if (empty($input['guest'])) {
    wp_set_current_user(get_user_by('login', 'barberland_poc')->ID);
}
if ($type === 'admin-page') {
    require_once ABSPATH . 'wp-admin/includes/template.php';
    ob_start();
    Barberland\Poc\ErpStockAdmin::page();
    echo wp_json_encode(['html' => ob_get_clean()], JSON_THROW_ON_ERROR);
    exit;
}
$route = match ($type) {
    'view', 'reconcile' => '/barberland-supplier/v1/erp-reconciliations/' . $productId,
    'woo-batch' => '/wc/v3/products/batch',
    default => '/wc/v' . match ($input['version'] ?? 3) {1 => 1, 2 => 2, default => 3} . '/products/' . $productId,
};
$request = new WP_REST_Request($type === 'view' ? 'GET' : 'POST', $route);
if (isset($input['data'])) {
    $body = $type === 'woo-batch' ? ['update' => [$input['data'] + ['id' => $productId]]] : $input['data'];
    $request->set_header('Content-Type', 'application/json');
    $request->set_body(wp_json_encode($body, JSON_THROW_ON_ERROR));
}
$response = rest_do_request($request);
$product = wc_get_product($productId);
echo wp_json_encode([
    'status' => $response->get_status(), 'response' => $response->get_data(),
    'stored_quantity' => $product->get_stock_quantity('edit'), 'available' => $product->is_in_stock(),
], JSON_THROW_ON_ERROR), PHP_EOL;
