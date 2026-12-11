<?php
declare(strict_types=1);

/**
 * Drive the supplier's Woo order panel on a prepared local peer as its local administrator:
 * panel <order>, label <order> <position>, handover <order>.
 */

use Barberland\Poc\SupplierDesk;

if (PHP_SAPI !== 'cli' || !in_array($argc, [4, 5], true) || !ctype_digit($argv[3])
    || !in_array($argv[2], ['panel', 'label', 'handover'], true)) {
    exit(1);
}
$site = realpath($argv[1]);
$config = $site ? (string) file_get_contents($site . '/wp-config.php') : '';
if (!str_contains($config, "define('BARBERLAND_LOCAL_POC', true)")
    || !str_contains($config, "define('BARBERLAND_POC_ROLE', 'supplier')")
    || !preg_match("~define\('WP_HOME', 'http://(127\.0\.0\.1:(944[89]|9450))'\)~", $config, $matches)) {
    throw new RuntimeException('Use a prepared local supplier peer.');
}
$_SERVER['HTTP_HOST'] = $matches[1];
$_SERVER['REQUEST_URI'] = '/wp-admin/';
require $site . '/wp-load.php';
$admin = get_user_by('login', 'barberland_poc') ?: throw new RuntimeException('Local admin missing.');
wp_set_current_user($admin->ID);
$order = wc_get_order((int) $argv[3]) ?: throw new RuntimeException('Order missing.');

try {
    $result = match ($argv[2]) {
        'panel' => (static function () use ($order): array {
            ob_start();
            SupplierDesk::panel($order);
            return ['html' => ob_get_clean()];
        })(),
        'label' => ['pdf_base64' => base64_encode(SupplierDesk::labelPdf($order, (int) ($argv[4] ?? 0)))],
        'handover' => ['record' => SupplierDesk::handover($order)],
    };
} catch (DomainException $error) {
    $result = ['refused' => $error->getMessage()];
}
echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), PHP_EOL;
