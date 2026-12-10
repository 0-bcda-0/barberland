<?php
/**
 * Plugin Name: Barberland — probne narudžbe
 * Description: Administratorska simulacija narudžbi, paketa i dobavljačke zalihe na Barberlandu.
 * Version: 0.1.2
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 */
declare(strict_types=1);

namespace Barberland\SitePilot;

defined('ABSPATH') || exit;

function pilot_site_allowed(): bool
{
    $home = untrailingslashit(home_url('/'));
    $site = untrailingslashit(site_url('/'));
    if ($home === 'https://barberland.hr' && $site === $home) {
        return true;
    }
    return defined('BARBERLAND_LOCAL_POC') && BARBERLAND_LOCAL_POC === true
        && wp_get_environment_type() === 'local'
        && $home === $site && preg_match('~^http://127\.0\.0\.1:[0-9]{1,5}$~D', $home) === 1;
}

function pilot_repository(): Repository
{
    return new Repository('barberland_site_pilot');
}

if (!pilot_site_allowed()) {
    register_activation_hook(__FILE__, static function (): void {
        wp_die('Proba je namijenjena domeni barberland.hr.', '', ['response' => 403]);
    });
    return;
}

require_once __DIR__ . '/includes/Domain.php';
require_once __DIR__ . '/includes/Repository.php';
require_once __DIR__ . '/includes/Workflow.php';
require_once __DIR__ . '/includes/Admin.php';

register_activation_hook(__FILE__, static function (): void {
    pilot_repository()->install();
});

add_action('before_woocommerce_init', static function (): void {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

add_action('init', static function (): void {
    foreach (['wc-bl-site-test' => 'Barberland proba', 'wc-bl-site-void' => 'Barberland proba otkazana'] as $status => $label) {
        register_post_status($status, [
            'label' => $label,
            'public' => false,
            'exclude_from_search' => true,
            'show_in_admin_all_list' => true,
            'show_in_admin_status_list' => true,
            'label_count' => _n_noop($label . ' (%s)', $label . ' (%s)', 'barberland-site-pilot'),
        ]);
    }
});

add_filter('wc_order_statuses', static function (array $statuses): array {
    return $statuses + [
        'wc-bl-site-test' => 'Barberland proba',
        'wc-bl-site-void' => 'Barberland proba otkazana',
    ];
});

add_filter('woocommerce_analytics_excluded_order_statuses', static function (array $statuses): array {
    return array_values(array_unique([...$statuses, 'bl-site-test', 'bl-site-void']));
});

add_filter('woocommerce_is_purchasable', static function (bool $purchasable, \WC_Product $product): bool {
    return $purchasable && $product->get_meta('_barberland_site_pilot') !== '1';
}, 99, 2);

add_action('plugins_loaded', static function (): void {
    if (class_exists('WooCommerce')) {
        (new Admin())->register();
    }
}, 30);
