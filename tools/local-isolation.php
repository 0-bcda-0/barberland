<?php
/** Local POC isolation: never copy onto the live website. */
if (!defined('BARBERLAND_LOCAL_POC') || !BARBERLAND_LOCAL_POC) { exit; }
add_filter('pre_http_request', function () { return new WP_Error('barberland_poc_offline', 'External HTTP disabled in local POC.'); }, PHP_INT_MAX);
add_filter('pre_wp_mail', '__return_false', PHP_INT_MAX);
add_filter('pre_option_active_plugins', function () { if (defined('BARBERLAND_IMPORTING')) return [];
 $plugins=['woocommerce/woocommerce.php','barberland-supplier/barberland-supplier.php','barberland-hub/barberland-hub.php'];
 if (!is_admin()) foreach (['elementor/elementor.php','lte-ext/lte-ext.php','contact-form-7/wp-contact-form-7.php'] as $file) if (is_file(WP_PLUGIN_DIR.'/'.$file)) $plugins[]=$file;
 return $plugins; }, PHP_INT_MAX);
add_filter('pre_site_option_active_sitewide_plugins', '__return_empty_array', PHP_INT_MAX);
add_filter('pre_option_blog_public', function () { return '0'; });
$barberland_poc_headers = static function () {
 header("X-Robots-Tag: noindex, nofollow, noarchive");
 header("Content-Security-Policy: default-src 'self' data: blob:; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; frame-src 'none'; form-action 'self'; frame-ancestors 'self'");
};
foreach (['init', 'send_headers', 'admin_init', 'login_init'] as $barberland_poc_hook) {
 add_action($barberland_poc_hook, $barberland_poc_headers, PHP_INT_MAX);
}

if (defined('BARBERLAND_POC_HPOS_TEST') && BARBERLAND_POC_HPOS_TEST) { add_filter('pre_option_woocommerce_custom_orders_table_enabled', static fn() => 'yes'); }
