<?php
declare(strict_types=1);

use Barberland\CatalogBridge\Catalogue;
use Barberland\CatalogBridge\Connection;
use Barberland\CatalogBridge\Admin;

if (PHP_SAPI !== 'cli' || $argc !== 3 || !in_array($argv[2], ['export', 'import', 'update', 'refresh'], true)) {
    exit(1);
}
$site = realpath($argv[1]);
$config = $site ? file_get_contents($site . '/wp-config.php') : '';
if (!str_contains($config, "define('BARBERLAND_LOCAL_POC', true)")
    || !str_contains($config, "define('WP_ENVIRONMENT_TYPE', 'local')")
    || !preg_match("~define\('DB_HOST', '127\.0\.0\.1:[0-9]{1,5}'\)~", $config)
    || !preg_match("~define\('WP_HOME', 'http://(127\.0\.0\.1:(9447|9448))'\)~", $config, $matches)) {
    throw new RuntimeException('Use a prepared loopback peer.');
}
$_SERVER['HTTP_HOST'] = $matches[1];
$_SERVER['REQUEST_URI'] = '/';
require $site . '/wp-load.php';

$key = getenv('BL_CATALOG_TEST_KEY');
if (!$key || !preg_match('/^[a-f0-9]{64}$/D', $key)) {
    throw new RuntimeException('A disposable test key is required.');
}

$connection = new Connection();
$catalogue = new Catalogue($connection);
if ($connection->role() !== (in_array($argv[2], ['export', 'update'], true) ? 'export' : 'import')) {
    throw new RuntimeException('Unexpected catalogue role.');
}

if ($argv[2] === 'update') {
    $item = wc_get_product(wc_get_product_id_by_sku('BL-SUPPLIER-FIXTURE'));
    $item->set_stock_quantity(0);
    $item->set_stock_status('outofstock');
    $item->set_regular_price('99.00');
    $item->set_description('Novi opis s izvora.');
    $item->set_image_id(0);
    $item->save();
    exit;
}

if ($argv[2] === 'export') {
    update_option('woocommerce_manage_stock', 'yes');
    $items = [];
    foreach (['BL-SUPPLIER-FIXTURE', '8000000000033', 'BL-PRIVATE-FIXTURE'] as $index => $code) {
        $product = new WC_Product_Simple();
        $product->set_name('Probni dobavljačev proizvod ' . ($index + 1));
        $product->set_description('<p>Izmišljeni opis.</p>');
        $product->set_status($index === 2 ? 'draft' : 'publish');
        $product->set_regular_price('17.00');
        if ($index === 1) {
            $product->set_global_unique_id($code);
        } else {
            $product->set_sku($code);
            $product->set_manage_stock(true);
            $product->set_stock_quantity(8);
        }
        $bytes = file_get_contents(dirname(__DIR__) . '/plugins/barberland-supplier/fixtures/poc-a-wax.png');
        $upload = wp_upload_bits('catalogue-fixture.png', null, $bytes);
        if ($upload['error']) {
            throw new RuntimeException('Could not prepare fixture image.');
        }
        $image = wp_insert_attachment(['post_title' => 'Fixture', 'post_mime_type' => 'image/png'], $upload['file'], 0, true);
        $product->set_image_id($image);
        $items[$product->save()] = $code;
    }
    $public = array_slice($items, 0, 2, true);
    $lines = implode("\n", array_map(static fn ($id, $sku) => $id . ':' . $sku, array_keys($public), $public));
    $connection->save(['enabled' => '1', 'key' => $key, 'items' => $lines]);
    echo json_encode(['lines' => $lines, 'ids' => array_keys($public)]);
    exit;
}

$checks = 0;
function check(bool $valid, string $message): void
{
    global $checks;
    if (!$valid) {
        throw new RuntimeException($message);
    }
    ++$checks;
}

$origin = 'http://127.0.0.1:9448';
$url = $origin . '/wp-json' . Connection::ROUTE;
$stockUrl = $origin . '/wp-json' . Connection::STOCK_ROUTE;
$time = time();
$headers = ['X-BL-Catalog-Time' => (string) $time, 'X-BL-Catalog-Signature' => Connection::signature($origin, $key, $time)];
$settings = ['enabled' => '1', 'key' => $key, 'origin' => $origin, 'items' => getenv('BL_CATALOG_TEST_ITEMS')];

if ($argv[2] === 'refresh') {
    $connection->save($settings);
    $admin = new Admin($connection, $catalogue);
    $action = 'barberland_catalog_refresh_stock';
    $group = 'barberland-catalog-bridge';
    $id = wc_get_product_id_by_sku('BL-SUPPLIER-FIXTURE');
    $before = wc_get_product($id);
    $snapshot = $before->get_meta('_bl_catalog_source');
    check($snapshot['quantity'] === '8' && $before->get_image_id(), 'Pre-existing imported stock and local image present');
    check(wp_remote_retrieve_response_code(wp_remote_get($stockUrl, ['headers' => $headers])) === 401, 'Catalogue signature cannot request the stock route');
    $values = $connection->fetch(null, true);
    check($values[0]['quantity'] === '0' && $values[0]['stock_status'] === 'outofstock' && $values[1]['quantity'] === null,
        'Stock endpoint reads updated stock and unknown stock separately');
    check(array_keys($values[0]) === ['id', 'identifier', 'quantity', 'stock_status'], 'Stock route returns no editorial fields or images');
    check($catalogue->refreshStock(true) === [] && !as_has_scheduled_action($action, [], $group), 'Automatic refresh is initially off');
    $connection->save($settings + ['auto_stock' => '1']);
    $admin->scheduleStock();
    $admin->scheduleStock();
    check(count(as_get_scheduled_actions(['hook' => $action, 'group' => $group, 'status' => 'pending'])) === 1,
        'Automatic refresh schedules one recurring job');
    do_action($action);
    $after = wc_get_product($id);
    $source = $after->get_meta('_bl_catalog_source');
    check($source['quantity'] === '0' && $source['stock_status'] === 'outofstock' && $source['stock_checked_at'] > 0,
        'The scheduled action writes stock and observation time');
    check($after->get_status() === 'publish' && $after->get_description() === 'Ručni opis urednika'
        && $after->get_price() === '17.00' && $snapshot['price'] === $source['price']
        && $after->get_image_id() === $before->get_image_id() && !$after->is_purchasable() && !$after->managing_stock(),
        'Stock refresh preserves all local editorial fields and cannot enable purchase');
    $stockResult = get_option('barberland_catalog_stock_result');
    check(in_array($id, $stockResult['items'], true), 'Administrator can see the successful stock result');
    $connection->save(array_replace($settings, ['items' => '900000:OUTSIDE-ALLOWLIST', 'auto_stock' => '1']));
    try {
        do_action($action);
        throw new LogicException('A different stock allowlist was accepted.');
    } catch (RuntimeException) {
        check(isset(get_option('barberland_catalog_stock_result')['error'])
            && wc_get_product($id)->get_meta('_bl_catalog_source') === $source, 'Stock failure is reported and preserves last valid data');
    }
    Admin::clearStockSchedule();
    check(!as_has_scheduled_action($action, [], $group), 'Stock schedule can be stopped');
    echo json_encode(['passed' => $checks, 'wordpress_peers' => 2, 'production_requests' => 0]), PHP_EOL;
    exit;
}

check(wp_remote_retrieve_response_code(wp_remote_get($url)) === 401, 'Anonymous request refused');
check(wp_remote_retrieve_response_code(wp_remote_get($url, ['headers' => array_replace($headers, ['X-BL-Catalog-Signature' => str_repeat('0', 64)])])) === 401, 'Invalid signature refused');
check(wp_remote_retrieve_response_code(wp_remote_get($url . '?product=1', ['headers' => $headers])) === 401, 'Query overrides refused');
$old = $time - 300;
check(wp_remote_retrieve_response_code(wp_remote_get($url, ['headers' => ['X-BL-Catalog-Time' => (string) $old, 'X-BL-Catalog-Signature' => Connection::signature($origin, $key, $old)]])) === 401, 'Expired signature refused');
check(wp_remote_retrieve_response_code(wp_remote_post($url, ['headers' => $headers])) !== 200, 'Write requests refused');

$connection->save($settings);
$export = $connection->fetch();
check(count($export) === 2, 'Only the two allowed products exported');
check($export[0]['quantity'] === '8' && $export[1]['quantity'] === null, 'Stock and unknown stock distinguished: ' . json_encode(array_column($export, 'quantity')));
check($export[1]['sku'] === '' && $export[1]['ean'] === '8000000000033', 'EAN supported separately from SKU');
$first = $catalogue->import();
$second = $catalogue->import();
check($first === $second && count($first) === 2, 'One persistent draft per source product');
$attachments = [];
foreach ($first as $source => $id) {
    $product = wc_get_product($id);
    check($product && $product->get_status() === 'draft' && !$product->is_purchasable(), 'Imported as an unavailable draft');
    check($product->get_price() === '17.00' && $product->get_image_id(), 'Price and local image imported');
    check($product->get_meta('_bl_catalog_source')['id'] === $source && !$product->managing_stock(), 'Source mapping and detached stock');
    $attachments[$id] = $product->get_image_id();
}
$catalogue->import();
foreach ($attachments as $productId => $imageId) {
    check(wc_get_product($productId)->get_image_id() === $imageId, 'Repeat import reuses attachment');
    check(count(get_attached_media('image', $productId)) === 1, 'No extra attachment was produced');
}

try {
    $connection->save(array_replace($settings, ['items' => '900000:OUTSIDE-ALLOWLIST']));
    $catalogue->import();
    throw new LogicException('A different allowlist was accepted.');
} catch (RuntimeException) {
    check(true, 'Importer rejects an unexpected product set');
}
$connection->save($settings);
$product = wc_get_product(reset($first));
$product->set_status('publish');
$product->set_description('Ručni opis urednika');
$product->save();
try {
    $catalogue->import();
    throw new LogicException('Published product overwritten.');
} catch (RuntimeException) {
    check(wc_get_product($product->get_id())->get_description() === 'Ručni opis urednika', 'Published product protected from overwrite');
}
$connection->save(['enabled' => '0']);
try {
    $catalogue->import();
    throw new LogicException('Disabled connection still working.');
} catch (RuntimeException) {
    check(true, 'Disabled connection refuses import');
}
echo json_encode(['passed' => $checks, 'wordpress_peers' => 2, 'production_requests' => 0]), PHP_EOL;
