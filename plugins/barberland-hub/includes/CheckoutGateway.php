<?php
declare(strict_types=1);

namespace Barberland\Poc;

final class CheckoutGateway extends \WC_Payment_Gateway
{
    public function __construct()
    {
        $this->id = 'barberland_poc_cod';
        $this->enabled = 'yes';
        $this->title = 'Pouzeće — testna kupnja';
        $this->description = 'Lokalna demonstracija bez stvarnog slanja i naplate.';
    }

    public function process_payment($order_id): array
    {
        $order = wc_get_order($order_id);
        try {
            return Checkout::submit($order);
        } catch (\DomainException|\InvalidArgumentException $error) {
            $order->update_status('failed', 'Ponuda nije potvrđena.');
            wc_add_notice($error->getMessage(), 'error');
            return ['result' => 'failure'];
        }
    }
}
