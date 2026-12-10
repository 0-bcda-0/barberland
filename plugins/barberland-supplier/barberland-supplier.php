<?php
/**
 * Plugin Name: Barberland Supplier — lokalni POC
 * Description: Dobavljački lokalni POC: potpisani API, probna zaliha i Woo radni nalozi. Bez produkcijskih veza.
 * Version: 0.6.0
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 */
declare(strict_types=1);

namespace Barberland\Poc;

defined('ABSPATH') || exit;
require_once __DIR__ . '/includes/Domain.php';
require_once __DIR__ . '/includes/Repository.php';
require_once __DIR__ . '/includes/Protocol.php';
require_once __DIR__ . '/includes/SupplierApi.php';
require_once __DIR__ . '/includes/Shop.php';
add_action('plugins_loaded', static function (): void {
    if (Protocol::role('hub') || Protocol::role('supplier')) Shop::register();
}, 25);
add_action('rest_api_init', static function (): void { if (Protocol::role('supplier')) (new SupplierApi())->register(); });

add_action('before_woocommerce_init', static function (): void {
    if (class_exists('\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

function local_only(): bool
{
    return defined('BARBERLAND_LOCAL_POC') && BARBERLAND_LOCAL_POC === true
        && function_exists('wp_get_environment_type') && wp_get_environment_type() === 'local'
        && in_array(wp_parse_url(home_url(), PHP_URL_HOST), ['127.0.0.1', 'localhost'], true);
}

register_activation_hook(__FILE__, static function (): void {
    if (!local_only()) {
        wp_die('Barberland POC smije se aktivirati samo na izoliranoj lokalnoj kopiji.');
    }
    (new Repository())->install();
});

add_action('plugins_loaded', static function (): void {
    if (!local_only()) {
        add_action('admin_notices', static function (): void {
            echo '<div class="notice notice-error"><p>Barberland Supplier POC je neaktivan: ova instalacija nije potvrđena lokalna kopija.</p></div>';
        });
        return;
    }
    // No production connections, real checkout stock hooks or cron jobs in this local prototype.
});

add_action('init', static function (): void {
 if (!Protocol::role('supplier')) return;
 register_post_status('wc-bl-poc',['label'=>'Barberland POC','public'=>false,'show_in_admin_all_list'=>true,'show_in_admin_status_list'=>true]);
 add_filter('wc_order_statuses',static function(array $s):array{$s['wc-bl-poc']='Barberland POC';return $s;});
 add_action('woocommerce_admin_order_data_after_order_details',static function($order):void{
  if($order->get_meta('_barberland_remote')!=='1')return;
  $i=$order->get_meta('_barberland_poc_instruction');
  if (!is_array($i)) return;
  $label=$i['mode']==='DIRECT_TO_CUSTOMER'?'Pošalji kupcu':'Pripremi za Barberlandovo preuzimanje — ne šalji kupcu';
  echo '<div class="order_data_column" style="width:100%;clear:both"><h3>Barberland — lokalni Supplier POC</h3><p>Nije prava narudžba ili pošiljka.</p><p><strong>'.esc_html($label).'</strong><br><code>'.esc_html($i['mode']).'</code><br>Pouzeće '.esc_html(Money::decimal($i['cod_minor'])).' €<br>Referenca '.esc_html($order->get_meta('_barberland_poc_reservation')).'</p><p>Iznos Woo naloga predstavlja nabavnu vrijednost; za kupčev paket vrijedi zasebno prikazano pouzeće. Naplata je za Hogar u ovoj simulaciji.</p></div>';
 });
});
