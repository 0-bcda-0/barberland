<?php
/**
 * Plugin Name: Barberland Supplier — lokalni POC
 * Description: Izmišljeni dobavljači i odvojena zaliha za izoliranu kopiju Barberlanda. Nema vanjskih API-ja.
 * Version: 0.1.0
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 */
declare(strict_types=1);

namespace Barberland\Poc;

defined('ABSPATH') || exit;
require_once __DIR__ . '/includes/Domain.php';
require_once __DIR__ . '/includes/Repository.php';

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
    // Deliberately no REST endpoints, cron jobs, checkout hooks or remote connections in POC 0.1.
});
