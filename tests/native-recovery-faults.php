<?php
declare(strict_types=1);

/** Test-only. Interrupt once between a Woo write and its journal update. */
if (!defined('BARBERLAND_LOCAL_POC') || !BARBERLAND_LOCAL_POC
    || !defined('BARBERLAND_POC_ROLE') || wp_get_environment_type() !== 'local') {
    return;
}

$action = BARBERLAND_POC_ROLE === 'supplier'
    ? 'barberland_poc_supplier_order_saved'
    : 'barberland_poc_checkout_saved';
add_action($action, static function (): void {
    $directory = getenv('BARBERLAND_POC_FAULT_DIR');
    $file = $directory ? $directory . '/' . BARBERLAND_POC_ROLE . '.armed' : null;
    if ($file && is_file($file) && rename($file, $file . '.fired')) {
        throw new RuntimeException('Deliberate local interruption after Woo write.');
    }
});
