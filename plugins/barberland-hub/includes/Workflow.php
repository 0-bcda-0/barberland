<?php
declare(strict_types=1);

namespace Barberland\Poc;

final class Workflow
{
    private Repository $repository;

    public function __construct(private bool $sitePilot = false)
    {
        if (!local_only()) {
            throw new \RuntimeException('POC zahtijeva izoliranu lokalnu kopiju.');
        }
        $this->repository = new Repository($sitePilot ? 'barberland_site_pilot' : 'barberland_poc_state');
    }

    private function marker(): string
    {
        return $this->sitePilot ? '_barberland_site_pilot' : '_barberland_poc';
    }

    public function seed(): array
    {
        $this->repository->install();
        $ids = [];
        foreach (Fixtures::catalogue() as $sku => $item) {
            $wooSku = $this->sitePilot ? 'BL-SITE-' . $sku : $sku;
            $id = wc_get_product_id_by_sku($wooSku);
            if ($id) {
                $existing = wc_get_product($id);
                if (!$existing || $existing->get_meta('_barberland_poc_fixture') !== '1'
                    || ($this->sitePilot && $existing->get_meta($this->marker()) !== '1')) {
                    throw new \RuntimeException('SKU postoji izvan POC-a; nije izmijenjen.');
                }
                $ids[$sku] = $id;
                continue;
            }
            $product = new \WC_Product_Simple();
            $product->set_name($item['name']);
            $product->set_sku($wooSku);
            $product->set_status('private');
            $product->set_catalog_visibility('hidden');
            $product->set_regular_price(Money::decimal($item['price_minor']));
            $product->set_description('Izmišljeni artikl za Barberlandovu probu.');
            $product->set_short_description('Sintetički katalog · ' . $item['supplier_id']);
            $product->set_manage_stock(false);
            $product->update_meta_data('_barberland_poc_fixture', '1');
            if ($this->sitePilot) {
                $product->update_meta_data($this->marker(), '1');
            }
            $product->update_meta_data('_barberland_poc_supplier', $item['supplier_id']);
            if (!$this->sitePilot) {
                $product->set_image_id($this->image($sku));
            }
            $ids[$sku] = $product->save();
        }
        return $ids;
    }

    private function image(string $sku): int
    {
        $uploads = wp_upload_dir();
        if ($uploads['error']) {
            throw new \RuntimeException('POC mapa slika nije dostupna.');
        }
        $directory = $uploads['basedir'] . '/barberland-poc';
        wp_mkdir_p($directory);
        $filename = $directory . '/' . strtolower($sku) . '.png';
        $source = dirname(__DIR__) . '/fixtures/' . strtolower($sku) . '.png';
        if (!copy($source, $filename)) {
            throw new \RuntimeException('POC slika nije kopirana.');
        }
        $id = wp_insert_attachment(['post_mime_type' => 'image/png', 'post_title' => $sku . ' — testna slika', 'post_status' => 'inherit'], $filename, 0, true);
        if (is_wp_error($id)) {
            throw new \RuntimeException('POC slika nije spremljena.');
        }
        update_attached_file($id, $filename);
        wp_update_attachment_metadata($id, ['width' => 640, 'height' => 480, 'file' => 'barberland-poc/' . basename($filename), 'sizes' => []]);
        return $id;
    }

    public function create(array $cart, string $reference, ?array $config = null): array
    {
        $ids = $this->seed();
        $config ??= $this->sitePilot ? Fixtures::config() : get_option('barberland_poc_config', Fixtures::config());
        if ($this->sitePilot) {
            return $this->repository->exclusive(fn(): array => $this->createSiteOrders($ids, $cart, $reference, $config));
        }
        return $this->createOrders($ids, $cart, $reference, $config);
    }

    private function createSiteOrders(array $ids, array $cart, string $reference, array $config): array
    {
        $attempted = [];
        try {
            return $this->createOrders($ids, $cart, $reference, $config, $attempted);
        } catch (\Throwable $error) {
            if ($attempted) {
                foreach (array_reverse($attempted) as $order) {
                    if ($order->get_id()) {
                        $this->voidOrder($order->get_id(), $reference);
                    }
                }
                $this->repository->transact(static function (array &$state) use ($reference): void {
                    if (($state['reservations'][$reference]['status'] ?? '') === 'creating') {
                        $state['reservations'][$reference]['status'] = 'reserved';
                        SupplierEngine::cancel($state, $reference);
                    }
                });
            }
            throw $error;
        }
    }

    public function cancelSimulated(string $reference): array
    {
        if (!$this->sitePilot) {
            throw new \DomainException('Otkaz je dostupan u Barberlandovoj probi.');
        }
        return $this->repository->transact(static function (array &$state) use ($reference): array {
            if (($state['reservations'][$reference]['simulated'] ?? false) !== true) {
                throw new \DomainException('Referenca mora pripadati simuliranoj narudžbi.');
            }
            return SupplierEngine::cancel($state, $reference);
        });
    }

    private function createOrders(array $ids, array $cart, string $reference, array $config, ?array &$attempted = null): array
    {
        $r = $this->repository->transact(static function (array &$state) use ($reference, $cart, $config): array {
            return SupplierEngine::reserve($state, $reference, $cart, $config, time());
        });
        if ($r['status'] === 'committed') {
            return $r;
        }
        $this->repository->transact(static function (array &$state) use ($reference): void {
            SupplierEngine::claim($state, $reference, time());
        });
        // Claim is durable before Woo writes. A concurrent retry cannot create a second Woo order.
        // A crash in this interval intentionally needs recovery, not an unsafe automatic duplicate.
        $plan = $r['plan'];
        $order = $this->order('customer', $reference);
        if ($attempted !== null) {
            $attempted[] = $order;
        }
        foreach ($plan['packages'] as $package) {
            foreach ($package['lines'] as $line) {
                $this->addLine($order, $ids[$line['sku']], $line, $line['price_minor']);
            }
        }
        if ($plan['customer_shipping_minor']) {
            $shipping = new \WC_Order_Item_Shipping();
            $shipping->set_method_title('POC dostava');
            $shipping->set_method_id('barberland_poc');
            $shipping->set_total(Money::decimal($plan['customer_shipping_minor']));
            $order->add_item($shipping);
        }
        $shares = Money::shares($plan['contribution_minor'], 0, hexdec(substr(hash('sha256', $reference), -1)) % 2 ? 'ivan' : 'jan');
        $order->update_meta_data('_barberland_poc_plan', $plan);
        $order->update_meta_data('_barberland_poc_shares', $shares);
        $order->update_meta_data('_barberland_poc_financial_state', 'estimate');
        $order->calculate_totals(false);
        $orderId = $this->saveOrder($order);
        $supplierLines = [];
        $instructions = [];
        foreach ($plan['packages'] as $package) {
            foreach ($package['lines'] as $line) {
                $supplierLines[$line['supplier_id']][] = $line;
                $instructions[$line['supplier_id']] = [
                    'mode' => $package['mode'] === 'direct' ? 'DIRECT_TO_CUSTOMER' : 'HOLD_FOR_BARBERLAND_PICKUP',
                    'cod_minor' => $package['mode'] === 'direct' ? $package['cod_minor'] : 0,
                    'collection_owner' => 'HOGAR_POC',
                    'delivery_business_days' => $package['delivery_business_days'],
                ];
            }
        }
        $supplierIds = [];
        foreach ($supplierLines as $supplier => $lines) {
            $child = $this->order('supplier', $reference);
            if ($attempted !== null) {
                $attempted[] = $child;
            }
            $child->set_parent_id($orderId);
            $child->set_billing_company('Barberland POC — interni nalog');
            $child->update_meta_data('_barberland_poc_supplier', $supplier);
            $child->update_meta_data('_barberland_poc_instruction', $instructions[$supplier]);
            foreach ($lines as $line) {
                $this->addLine($child, $ids[$line['sku']], $line, $line['cost_minor']);
            }
            $child->calculate_totals(false);
            $supplierIds[$supplier] = $this->saveOrder($child);
        }
        return $this->repository->transact(static function (array &$state) use ($reference, $orderId, $supplierIds): array {
            return SupplierEngine::commit($state, $reference, $orderId, $supplierIds);
        });
    }

    private function saveOrder(\WC_Order $order): int
    {
        $id = $order->save();
        if ($this->sitePilot) {
            // Recent Woo versions log persistence exceptions and may still return an ID.
            $error = method_exists($order, 'get_last_save_error') ? $order->get_last_save_error() : null;
            if ($error instanceof \Throwable) {
                throw $error;
            }
            $stored = $id ? new \WC_Order($id) : null;
            if (!$stored || $stored->get_status() !== $order->get_status()
                || $stored->get_meta($this->marker()) !== '1'
                || $stored->get_item_count() !== $order->get_item_count()) {
                throw new \RuntimeException('WooCommerce nije spremio cijeli probni nalog.');
            }
        }
        return $id;
    }

    private function order(string $role, string $reference): \WC_Order
    {
        $order = new \WC_Order();
        $order->set_created_via($this->sitePilot ? 'barberland-site-pilot' : 'barberland-poc');
        $order->set_status($this->sitePilot ? 'bl-site-test' : 'bl-poc');
        $order->set_currency('EUR');
        $order->set_payment_method('cod');
        $order->set_payment_method_title('Pouzeće — SIMULACIJA');
        $order->set_customer_id(0);
        $order->set_billing_first_name('POC');
        $order->set_billing_last_name('Testni kupac');
        $order->set_billing_email('poc@example.invalid');
        $order->set_billing_country('HR');
        $order->set_shipping_country('HR');
        $order->update_meta_data($this->marker(), '1');
        $order->update_meta_data('_barberland_poc_role', $role);
        $order->update_meta_data('_barberland_poc_reservation', $reference);
        $order->update_meta_data('_barberland_origin', 'barberland');
        $order->update_meta_data('_barberland_business_unit', 'BARBERLAND_POC');
        if (!$this->sitePilot) {
            $order->add_order_note('Lokalni POC. Nije prava narudžba, račun, GLS pošiljka ili isplata.');
        }
        return $order;
    }

    private function addLine(\WC_Order $order, int $productId, array $line, int $unit): void
    {
        $item = new \WC_Order_Item_Product();
        $item->set_product(wc_get_product($productId));
        $item->set_quantity($line['quantity']);
        $item->set_subtotal(Money::decimal($unit * $line['quantity']));
        $item->set_total(Money::decimal($unit * $line['quantity']));
        $item->set_taxes(['total' => [], 'subtotal' => []]);
        $item->add_meta_data('POC dobavljač', $line['supplier_id']);
        $order->add_item($item);
    }

    public function cancel(int $orderId): array
    {
        if ($this->sitePilot) {
            return $this->repository->exclusive(fn(): array => $this->cancelOrders($orderId));
        }
        return $this->cancelOrders($orderId);
    }

    private function cancelOrders(int $orderId): array
    {
        $order = wc_get_order($orderId);
        if (!$order || $order->get_meta($this->marker()) !== '1' || $order->get_meta('_barberland_poc_role') !== 'customer') {
            throw new \DomainException('Otkaz je dopušten samo za vlastiti POC kupčev nalog.');
        }
        $reference = $order->get_meta('_barberland_poc_reservation');
        $release = static function (array &$state) use ($reference, $orderId): array {
            if (($state['reservations'][$reference]['woo_order_id'] ?? null) !== $orderId) {
                throw new \DomainException('POC referenca ne odgovara nalogu.');
            }
            return SupplierEngine::cancel($state, $reference);
        };
        if ($this->sitePilot) {
            // Confirm cancellation is allowed on a copy before changing any Woo order.
            $snapshot = $this->repository->read()['state'];
            $r = $release($snapshot);
        } else {
            $r = $this->repository->transact($release);
        }
        foreach (array_merge([$orderId], array_values($r['supplier_order_ids'])) as $id) {
            $this->voidOrder($id, $reference);
        }
        return $this->sitePilot ? $this->repository->transact($release) : $r;
    }

    private function voidOrder(int $id, string $reference): void
    {
        $target = wc_get_order($id);
        if (!$target || $target->get_meta($this->marker()) !== '1' || $target->get_meta('_barberland_poc_reservation') !== $reference) {
            throw new \DomainException('Neispravan povezani POC nalog.');
        }
        $cancelledStatus = $this->sitePilot ? 'bl-site-void' : 'cancelled';
        if (!$target->has_status($cancelledStatus)) {
            $target->update_meta_data('_barberland_poc_financial_state', 'cancelled');
            $target->set_status($cancelledStatus, 'Otkazan probni Woo nalog.');
            $this->saveOrder($target);
        }
    }
}
