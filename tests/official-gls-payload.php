<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc !== 3) {
    exit(1);
}
$site = realpath($argv[1]);
$gls = realpath($argv[2]);
$config = file_get_contents($site . '/wp-config.php');
if (!str_contains($config, "define('BARBERLAND_LOCAL_POC', true)")
    || !str_contains($config, "define('WP_ENVIRONMENT_TYPE', 'local')")
    || !str_contains($config, "define('WP_HOME', 'http://127.0.0.1:9447')")
    || !preg_match("~define\('DB_HOST', '127\.0\.0\.1:[0-9]{1,5}'\)~", $config)) {
    throw new RuntimeException('Use an isolated, prepared native Hub.');
}
$plugin = file_get_contents($gls . '/gls-shipping-for-woocommerce.php');
if (!preg_match('/Version:\s*1\.5\.8\b/', $plugin)) {
    throw new RuntimeException('Expected official GLS Shipping 1.5.8.');
}
$_SERVER['HTTP_HOST'] = '127.0.0.1:9447';
$_SERVER['REQUEST_URI'] = '/';
require $site . '/wp-load.php';
foreach (['LOCKER', 'SHOP', 'LOCKER_ZONES', 'SHOP_ZONES'] as $name) {
    define("GLS_SHIPPING_METHOD_PARCEL_{$name}_ID", 'gls_shipping_method_parcel_' . strtolower($name));
}
foreach (['helpers/class-gls-shipping-account-helper.php', 'helpers/class-gls-shipping-sender-address-helper.php',
    'helpers/class-gls-shipping-weight-helper.php', 'api/class-gls-shipping-api-data.php'] as $file) {
    require $gls . '/includes/' . $file;
}
add_filter('pre_option_woocommerce_gls_shipping_method_settings', static fn() => [
    'mode' => 'test', 'client_id' => '1234', 'client_reference_format' => 'BLTEST-{{order_id}}', 'type_of_printer' => 'A4_2x2',
]);
add_filter('gls_shipping_for_woocommerce_api_get_pickup_address', static function ($address, $order) {
    $address['Street'] = 'Fixture ' . $order->get_meta('_bl_test_pickup');
    return $address;
}, 10, 2);

function makeOrder(string $method, string $total, string $origin, string $ref): int
{
    $order = wc_create_order(['created_via' => 'barberland-gls-offline-check']);
    $order->set_shipping_country('HR');
    $order->set_shipping_address_1('Fixture street 3');
    $order->set_shipping_first_name('Fixture');
    $order->set_shipping_last_name('Buyer');
    $order->set_payment_method($method);
    $order->set_total($total);
    $order->update_meta_data('_bl_test_pickup', $origin);
    $order->update_meta_data('_gls_cod_reference', $ref);
    $order->save();
    return $order->get_id();
}
$assertions = 0;
function check(bool $value, string $message): void
{
    global $assertions;
    if (!$value) {
        throw new RuntimeException($message);
    }
    $assertions++;
}
$hub = makeOrder('barberland_poc_cod', '134.00', 'A', 'BLTEST-HUB');
$plain = makeOrder('cod', '134.00', 'A', 'BLTEST-PARENT');
$a = makeOrder('cod', '100.00', 'A', 'BLTEST-AAA');
$b = makeOrder('cod', '34.00', 'B', 'BLTEST-BBB');
$hubPayload = (new GLS_Shipping_API_Data($hub))->generate_post_fields(2, 4, 'BLTEST-HUB', [], [1, 2]);
check(!isset($hubPayload['ParcelList'][0]['CODAmount']), 'Custom Hub COD is not recognized in the vendor mapper.');
$parentPayload = (new GLS_Shipping_API_Data($plain))->generate_post_fields(2, 4, 'BLTEST-PARENT', [], [1, 2]);
check(count($parentPayload['ParcelList']) === 1 && $parentPayload['ParcelList'][0]['Count'] === 2, 'Two labels on the same Woo order use a single ParcelList entry.');
check($parentPayload['ParcelList'][0]['CODAmount'] === '134.00' && $parentPayload['ParcelList'][0]['PickupAddress']['Street'] === 'Fixture A', 'One total COD and one pickup on the parent request.');
check($parentPayload['PrintPosition'] === 4 && $parentPayload['TypeOfPrinter'] === 'A4_2x2', 'Vendor request accepts A4 starting position four.');
$separate = (new GLS_Shipping_API_Data([$a, $b]))->generate_post_fields_multi()['ParcelList'];
check(array_column($separate, 'CODAmount') === ['100.00','34.00'] && array_column($separate, 'CODReference') === ['BLTEST-AAA','BLTEST-BBB'], 'Separate Woo orders produce different COD amounts and references.');
check(array_map(static fn($parcel) => $parcel['PickupAddress']['Street'], $separate) === ['Fixture A','Fixture B'], 'Separate order payloads use the per-order pickup filter.');
echo json_encode(['passed' => $assertions, 'wordpress' => get_bloginfo('version'), 'woocommerce' => WC_VERSION, 'vendor' => '1.5.8', 'scope' => 'unmodified vendor payload mapper on real local Woo order objects', 'external_requests' => 0], JSON_THROW_ON_ERROR), PHP_EOL;
