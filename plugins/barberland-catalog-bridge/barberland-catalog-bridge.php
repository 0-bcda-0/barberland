<?php
/**
 * Plugin Name: Barberland — veza kataloga
 * Description: Ograničeni čitajući izvoz kataloga i ručni uvoz proizvoda kao WooCommerce skica.
 * Version: 0.1.0
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 */
declare(strict_types=1);

namespace Barberland\CatalogBridge;

defined('ABSPATH') || exit;

require_once __DIR__ . '/includes/Connection.php';
require_once __DIR__ . '/includes/Catalogue.php';
require_once __DIR__ . '/includes/Admin.php';

add_action('plugins_loaded', static function (): void {
    if (!class_exists('WooCommerce')) {
        return;
    }
    $connection = new Connection();
    $catalogue = new Catalogue($connection);
    (new Admin($connection, $catalogue))->register();
    add_action('rest_api_init', [$catalogue, 'register']);
});
