<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc !== 3 || !in_array($argv[2], ['wordpress', 'commerce'], true)) {
    exit(1);
}
$site = realpath($argv[1]);
$config = file_get_contents($site . '/wp-config.php');
if (!str_contains($config, "define('BARBERLAND_LOCAL_POC', true)")
    || !str_contains($config, "define('WP_ENVIRONMENT_TYPE', 'local')")
    || !preg_match("~define\('DB_HOST', '127\.0\.0\.1:[0-9]{1,5}'\)~", $config)
    || !preg_match("~define\('WP_HOME', '(http://127\.0\.0\.1:(944[789]|9450))'\)~", $config, $matches)) {
    throw new RuntimeException('Use a prepared local peer.');
}
$url = $matches[1];
$_SERVER['HTTP_HOST'] = '127.0.0.1:' . $matches[2];
$_SERVER['REQUEST_URI'] = '/';
if ($argv[2] === 'wordpress') {
    define('WP_INSTALLING', true);
}
require $site . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
if ($argv[2] === 'wordpress') {
    if (is_blog_installed()) {
        throw new RuntimeException('Use a fresh peer database.');
    }
    $password = getenv('BARBERLAND_NATIVE_ADMIN_PASSWORD');
    if (!$password) {
        throw new RuntimeException('Generated local admin password is missing.');
    }
    wp_install('Barberland — lokalni Woo test', 'barberland_poc', 'admin@example.invalid', false, '', $password);
    update_option('siteurl', $url);
    update_option('home', $url);
    return;
}
if (!class_exists('WC_Install') || !is_blog_installed()) {
    throw new RuntimeException('Install local WordPress first.');
}
update_option('permalink_structure', '/%postname%/');
update_option('woocommerce_currency', 'EUR');
update_option('woocommerce_custom_orders_table_enabled', getenv('BARBERLAND_NATIVE_HPOS') === '1' ? 'yes' : 'no');
update_option('woocommerce_custom_orders_table_data_sync_enabled', 'no');
switch_theme('twentytwentyfive');
WC_Install::install();
$hpos = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
if ($hpos !== (getenv('BARBERLAND_NATIVE_HPOS') === '1')) {
    throw new RuntimeException('Unexpected WooCommerce order storage mode.');
}
foreach (['cart' => 'kosarica', 'checkout' => 'blagajna'] as $page => $slug) {
    $id = wp_insert_post([
        'post_title' => ucfirst($slug), 'post_name' => $slug, 'post_status' => 'publish',
        'post_type' => 'page', 'post_content' => '[woocommerce_' . $page . ']',
    ], true);
    if (is_wp_error($id)) {
        throw new RuntimeException('Cannot create Woo page.');
    }
    update_option('woocommerce_' . $page . '_page_id', $id);
}
rest_api_register_rewrites();
WC()->query->add_endpoints();
flush_rewrite_rules(false);
global $wpdb;
echo json_encode(['wp' => $GLOBALS['wp_version'], 'woo' => WC_VERSION, 'hpos' => $hpos, 'php' => PHP_VERSION, 'database' => $wpdb->get_var('SELECT VERSION()')]), PHP_EOL;
