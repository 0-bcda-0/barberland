<?php
declare(strict_types=1);

namespace Barberland\Poc;

final class HostedCheckoutGateway extends \WC_Payment_Gateway
{
    public function __construct()
    {
        $this->id = HostedCheckout::GATEWAY;
        $this->enabled = 'yes';
        $this->title = 'Pouzeće — staging proba';
    }

    public function process_payment($order_id): array
    {
        try {
            $grant = HostedCheckout::active();
            $order = wc_get_order($order_id);
            if (!$grant || !$order || $order->get_meta('_bl_hosted_pilot_ref') !== $grant['reference']) {
                throw new \DomainException('Probni Woo nalog ne pripada ovoj sesiji.');
            }
            (new HostedPilot())->checkout($order, $grant);
            WC()->cart->empty_cart();
            return ['result'=>'success', 'redirect'=>add_query_arg('bl_test_receipt', '1', home_url('/'))];
        } catch (\Exception $error) {
            wc_add_notice($error->getMessage(), 'error');
            return ['result'=>'failure'];
        }
    }
}
