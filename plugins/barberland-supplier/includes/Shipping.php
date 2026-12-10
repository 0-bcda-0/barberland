<?php
declare(strict_types=1);

namespace Barberland\Poc;

final class Shipping extends \WC_Shipping_Method
{
    public function __construct()
    {
        $this->id = 'barberland_poc';
        $this->title = 'Dostava';
        $this->method_title = 'Lokalna POC dostava';
        $this->tax_status = 'none';
    }

    public function calculate_shipping($package = []): void
    {
        $config = get_option('barberland_poc_config', Fixtures::config());
        $shipping = $config['shipping_minor'];
        if (Protocol::role('hub')) {
            $goods = 0;
            foreach ($package['contents'] as $item) {
                $goods += Money::parse((string) $item['data']->get_price()) * (int) $item['quantity'];
            }
            if ($goods > $config['free_above_minor']) {
                $shipping = 0;
            }
        }
        $this->add_rate([
            'id' => $this->get_rate_id(), 'label' => $this->title,
            'cost' => Money::decimal($shipping), 'taxes' => false, 'package' => $package,
        ]);
    }
}
