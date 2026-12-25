<?php
/** Local POC isolation: never copy onto the live website. */
if (!defined('BARBERLAND_LOCAL_POC') || !BARBERLAND_LOCAL_POC) { exit; }
add_filter('pre_http_request', static function ($preempt, array $request, string $url) {
 if (defined('BARBERLAND_POC_SELECTED_CATALOGUE') && BARBERLAND_POC_SELECTED_CATALOGUE
     && defined('BARBERLAND_POC_ROLE') && BARBERLAND_POC_ROLE === 'hub' && $request['redirection'] === 0
     && $request['method'] === 'GET'
     && preg_match('~^http://127[.]0[.]0[.]1:(?:944[89]|9450)/wp-json/barberland-catalog/v1/(products|stock)$~D', $url)) return $preempt;
 if (PHP_SAPI === 'cli' && defined('BARBERLAND_POC_WP_QUEUE') && BARBERLAND_POC_WP_QUEUE
     && defined('BARBERLAND_POC_ROLE') && BARBERLAND_POC_ROLE === 'hub' && $request['redirection'] === 0) {
  $route = match ($request['method']) {
   'GET' => 'catalog|reservation/[a-zA-Z0-9._:-]{1,120}',
   'POST' => 'reserve|commit|cancel|label',
   default => '',
  };
  $ports = defined('BARBERLAND_POC_SUPPLIER_KEYS') ? '(?:944[89]|9450)' : '9448';
  if ($route && preg_match('~^http://127\.0\.0\.1:'.$ports.'/wp-json/barberland-supplier/v1/(?:'.$route.')$~D', $url)) {
   return $preempt;
  }
 }
 return new WP_Error('barberland_poc_offline', 'External HTTP disabled in local POC.');
}, PHP_INT_MAX, 3);
add_filter('pre_wp_mail', '__return_false', PHP_INT_MAX);
add_filter('pre_option_active_plugins', function () { if (defined('BARBERLAND_IMPORTING')) return [];
 if (defined('BARBERLAND_POC_ROLE') && BARBERLAND_POC_ROLE === 'supplier') {
   $plugins=['woocommerce/woocommerce.php','barberland-supplier/barberland-supplier.php'];
   if (defined('BARBERLAND_POC_SELECTED_CATALOGUE') && BARBERLAND_POC_SELECTED_CATALOGUE) $plugins[]='barberland-catalog-bridge/barberland-catalog-bridge.php';
   return $plugins;
 }
 $plugins=['woocommerce/woocommerce.php','barberland-supplier/barberland-supplier.php','barberland-hub/barberland-hub.php'];
 if (defined('BARBERLAND_POC_SELECTED_CATALOGUE') && BARBERLAND_POC_SELECTED_CATALOGUE) $plugins[]='barberland-catalog-bridge/barberland-catalog-bridge.php';
 if (!is_admin() && !getenv('BARBERLAND_NATIVE_PHP')) foreach (['elementor/elementor.php','lte-ext/lte-ext.php','contact-form-7/wp-contact-form-7.php'] as $file) if (is_file(WP_PLUGIN_DIR.'/'.$file)) $plugins[]=$file;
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

// Playground's first-visit cookie is shared across localhost ports. Let each
// local admin establish its own WordPress session; never auto-login API requests.
add_action('init', static function () {
 if (!defined('BARBERLAND_POC_ROLE') || !defined('PLAYGROUND_AUTO_LOGIN_AS_USER') || is_user_logged_in()) return;
 $path=parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
 if (is_string($path) && (str_starts_with($path,'/wp-admin/') || $path==='/wp-login.php')) {
  unset($_COOKIE['playground_auto_login_already_happened']);
 } else {
  remove_action('init', 'playground_auto_login', 1);
 }
}, 0);
