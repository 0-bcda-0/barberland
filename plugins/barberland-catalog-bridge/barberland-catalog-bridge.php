<?php
/**
 * Plugin Name: Barberland — veza kataloga
 * Description: Čitajući izvoz kataloga, uvoz WooCommerce skica i osvježavanje izvorne zalihe.
 * Version: 0.2.0
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 */
declare(strict_types=1);

namespace Barberland\CatalogBridge;

defined('ABSPATH') || exit;

require_once __DIR__ . '/includes/Connection.php';
require_once __DIR__ . '/includes/Catalogue.php';
require_once __DIR__ . '/includes/Admin.php';

register_deactivation_hook(__FILE__, [Admin::class, 'clearStockSchedule']);

add_action('plugins_loaded', static function (): void {
    if (!class_exists('WooCommerce')) {
        return;
    }
    $connection = new Connection();
    $catalogue = new Catalogue($connection);
    (new Admin($connection, $catalogue))->register();
    add_action('rest_api_init', [$catalogue, 'register']);
});
