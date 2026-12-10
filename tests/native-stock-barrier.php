<?php
declare(strict_types=1);

/** Test-only MU plugin. Install only in the disposable supplier peer. */
if (!defined('BARBERLAND_LOCAL_POC') || !BARBERLAND_LOCAL_POC
    || !defined('BARBERLAND_POC_ROLE') || BARBERLAND_POC_ROLE !== 'supplier'
    || wp_get_environment_type() !== 'local') {
    return;
}

add_filter('woocommerce_order_hold_stock_minutes', static function (int $minutes, WC_Order $order): int {
    $file = getenv('BARBERLAND_STOCK_BARRIER');
    $channel = $order->get_created_via();
    if (!$file || !is_file($file) || !in_array($channel, ['checkout', 'barberland-remote-poc'], true)) {
        return $minutes;
    }
    foreach ($order->get_items() as $item) {
        $product = $item->get_product();
        if (!$product || $product->get_sku() !== 'SOURCE-POC-A-CLIPPER') {
            continue;
        }
        $entry = "$channel " . getmypid() . "\n";
        $current = file_get_contents($file);
        if (!str_contains($current, $channel . ' ')) {
            file_put_contents($file, $entry, FILE_APPEND | LOCK_EX);
        }
        $deadline = microtime(true) + 10;
        do {
            $current = file_get_contents($file);
            if (str_contains($current, 'checkout ') && str_contains($current, 'barberland-remote-poc ')) {
                return $minutes;
            }
            usleep(10000);
        } while (microtime(true) < $deadline);
        throw new RuntimeException('The other checkout did not reach the Woo reservation barrier.');
    }
    return $minutes;
}, 50, 2);
