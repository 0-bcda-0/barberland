<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc !== 2) {
    exit(1);
}
$site = realpath($argv[1]);
$config = $site ? file_get_contents($site . '/wp-config.php') : '';
if (!str_contains($config, "define('BARBERLAND_LOCAL_POC', true)")
    || !str_contains($config, "define('WP_ENVIRONMENT_TYPE', 'local')")
    || !preg_match("~define\('DB_HOST', '127\.0\.0\.1:[0-9]{1,5}'\)~", $config)) {
    throw new RuntimeException('Use a prepared local Woo peer.');
}

$_SERVER['HTTP_HOST'] = '127.0.0.1:9447';
$_SERVER['REQUEST_URI'] = '/wp-admin/';
require $site . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/template.php';

use Barberland\SitePilot\Admin;
use Barberland\SitePilot\Money;
use function Barberland\SitePilot\pilot_repository;

$checks = 0;
function check(bool $valid, string $message): void
{
    global $checks;
    if (!$valid) {
        throw new RuntimeException($message);
    }
    ++$checks;
}

wp_set_current_user(get_user_by('login', 'barberland_poc')->ID);
$file = 'barberland-site-pilot/barberland-site-pilot.php';
check(activate_plugin($file) === null, 'Pilot activation');
$admin = new Admin();
$admin->register();
foreach (['wc-bl-site-test', 'wc-bl-site-void'] as $status) {
    register_post_status($status, ['public' => false]);
}
$foreignHome = static fn (): string => 'https://nishman.hr';
add_filter('home_url', $foreignHome);
check(!Barberland\SitePilot\pilot_site_allowed(), 'Other production URL refused');
remove_filter('home_url', $foreignHome);
$barberland = static fn (): string => 'https://barberland.hr';
add_filter('home_url', $barberland);
add_filter('site_url', $barberland);
check(Barberland\SitePilot\pilot_site_allowed(), 'Barberland HTTPS allowed');
remove_filter('home_url', $barberland);
remove_filter('site_url', $barberland);

global $wpdb;
$tables = ['posts', 'postmeta', 'comments', 'commentmeta', 'woocommerce_order_items', 'woocommerce_order_itemmeta',
    'wc_orders', 'wc_order_addresses', 'wc_order_operational_data', 'wc_orders_meta'];
foreach ($tables as $suffix) {
    check($wpdb->query("ALTER TABLE {$wpdb->prefix}{$suffix} ENGINE=MyISAM") !== false, 'Model Barberland storage');
}

$admin->perform('seed', []);
$admin->perform('seed', []);
$baseline = pilot_repository()->read()['state']['catalogue'];
check(count($baseline) === 5, 'Five fixture products');
foreach (array_keys($baseline) as $sku) {
    $product = wc_get_product(wc_get_product_id_by_sku('BL-SITE-' . $sku));
    check($product && $product->get_status() === 'private' && !$product->get_manage_stock()
        && !$product->is_purchasable() && $product->get_meta('_barberland_site_pilot') === '1', 'Private pilot SKU');
}
$checkedHooks = false;
$checkHooks = static function () use (&$checkedHooks): void {
    check(wp_remote_get('https://supplier.example.invalid')->get_error_code() === 'barberland_pilot_offline', 'Outbound HTTP blocked');
    check(apply_filters('pre_wp_mail', null, []) === false, 'Email blocked');
    check(apply_filters('woocommerce_webhook_should_deliver', true, null, null) === false, 'Webhook blocked');
    $checkedHooks = true;
};
add_action('woocommerce_new_order', $checkHooks);
$reference = 'site-' . wp_generate_uuid4();
$cart = ['reference' => $reference, 'qty' => ['POC-A-WAX' => '1', 'POC-B-BRUSH' => '1']];
$admin->perform('create', $cart);
remove_action('woocommerce_new_order', $checkHooks);
check($checkedHooks && apply_filters('woocommerce_webhook_should_deliver', true, null, null), 'Delivery guard scoped to pilot action');
$snapshot = pilot_repository()->read()['state'];
$record = $snapshot['reservations'][$reference];
$admin->perform('create', $cart);
check($record === pilot_repository()->read()['state']['reservations'][$reference], 'Duplicate submission retains Woo IDs');
check($record['plan']['mode'] === 'consolidated' && $record['plan']['total_minor'] === 4100, 'Quoted package and COD');
$buyer = wc_get_order($record['woo_order_id']);
check($buyer && $buyer->has_status('bl-site-test') && Money::parse((string) $buyer->get_total()) === 4100 && count($buyer->get_items()) === 2, 'Marked Woo order and amount');
check(count($record['supplier_order_ids']) === 2, 'Two supplier records');
foreach ($record['supplier_order_ids'] as $id) {
    $suborder = wc_get_order($id);
    check($suborder && $suborder->get_parent_id() === $buyer->get_id() && $suborder->has_status('bl-site-test'), 'Woo supplier order links to buyer');
    check($suborder->get_meta('_barberland_poc_instruction')['mode'] === 'HOLD_FOR_BARBERLAND_PICKUP', 'Supplier fulfilment instruction');
}
check($snapshot['catalogue']['POC-A-WAX']['quantity'] === 99 && $snapshot['catalogue']['POC-B-BRUSH']['quantity'] === 99, 'Own quantities reduced');
$admin->perform('cancel', ['order_id' => (string) $buyer->get_id()]);
$admin->perform('cancel', ['order_id' => (string) $buyer->get_id()]);
check(pilot_repository()->read()['state']['catalogue'] === $baseline, 'Cancellation restores stock exactly once');
foreach ([$buyer->get_id(), ...array_values($record['supplier_order_ids'])] as $id) {
    check(wc_get_order($id)->has_status('bl-site-void'), 'Custom void status saved');
}
$failure = static function (\WC_Order $target): void {
    if ($target->get_meta('_barberland_poc_role') === 'supplier') {
        throw new RuntimeException('Injected Woo persistence failure');
    }
};
$failedReference = 'site-' . wp_generate_uuid4();
$priorOrders = count(wc_get_orders(['limit' => -1, 'status' => 'bl-site-test', 'return' => 'ids']));
add_action('woocommerce_before_order_object_save', $failure);
try {
    $admin->perform('create', array_replace($cart, ['reference' => $failedReference]));
    throw new LogicException('Failure injection did not run');
} catch (RuntimeException $error) {
    check($error->getMessage() === 'Injected Woo persistence failure', 'Woo failure propagated');
} finally {
    remove_action('woocommerce_before_order_object_save', $failure);
}
check(count(wc_get_orders(['limit' => -1, 'status' => 'bl-site-test', 'return' => 'ids'])) === $priorOrders, 'Incomplete buyer order voided through Woo');
$restored = pilot_repository()->read()['state'];
check($restored['catalogue'] === $baseline && $restored['reservations'][$failedReference]['status'] === 'cancelled', 'Failed reservation repaired once');
try {
    $admin->perform('create', array_replace($cart, ['reference' => $failedReference]));
    throw new LogicException('A compensated order was recreated');
} catch (DomainException) {
    check(true, 'Replayed failed reference cannot create another order');
}

ob_start();
$admin->page();
$html = ob_get_clean();
check(str_contains($html, 'Barberland proba') && str_contains($html, $reference) && str_contains($html, '41.00'), 'Admin page and saved order displayed');

$simReference = 'site-' . wp_generate_uuid4();
pilot_repository()->transact(static function (array &$state) use ($simReference): void {
    $record = Barberland\SitePilot\SupplierEngine::reserve($state, $simReference, ['POC-A-WAX' => 1], Barberland\SitePilot\Fixtures::config(), time());
    $state['reservations'][$simReference] = array_replace($record, ['status' => 'committed', 'simulated' => true]);
});
$admin->perform('cancel_simulated', ['reference' => $simReference]);
$admin->perform('cancel_simulated', ['reference' => $simReference]);
check(pilot_repository()->read()['state']['catalogue'] === $baseline, 'Old simulated order can still be cancelled');
foreach ($tables as $suffix) {
    $engine = $wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $wpdb->prefix . $suffix));
    check(strcasecmp($engine, 'MyISAM') === 0, 'Pilot retained original Woo storage engines');
}
echo json_encode(['passed' => $checks, 'hpos' => \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled(), 'production_requests' => 0]), PHP_EOL;
