<?php
declare(strict_types=1);

namespace Barberland\Poc;

/** Administratorski prolaz s pravim Woo zapisima i simuliranom isporukom. */
final class HostedPilot
{
    public const PRODUCT_KEY = '_bl_staging_pilot_source';
    private Repository $repository;

    public function __construct(private LocalSupplierClient $client = new LocalSupplierClient())
    {
        if (!StagingLink::role('hub') || !is_ssl()) {
            throw new \RuntimeException('Hosted pilot unavailable.');
        }
        $this->repository = new Repository('barberland_staging_hub');
        $this->repository->install(['catalogue' => [], 'products' => [], 'orders' => []]);
    }

    public function state(): array
    {
        return $this->repository->read()['state'];
    }

    public function synchronize(): array
    {
        return $this->repository->exclusive(fn() => $this->refresh());
    }

    private function refresh(): array
    {
        $incoming = $this->client->stagingCatalogue();
        return StagingLink::withoutNotifications(fn() => $this->repository->atomic(function () use ($incoming): array {
            $state = $this->state();
            $previous = $state['catalogue'];
            $products = $state['products'] ?? [];
            $current = [];
            foreach ($incoming as $sku => $entry) {
                $product = $this->draft($sku, $products[$sku] ?? $previous[$sku]['hub_id'] ?? null, $entry);
                $product->set_stock_quantity($entry['quantity']);
                $product->set_stock_status($entry['quantity'] > 0 ? 'instock' : 'outofstock');
                $entry['hub_id'] = $product->save();
                $products[$sku] = $entry['hub_id'];
                $current[$sku] = $entry;
            }
            foreach (array_diff_key($previous, $current) as $sku => $entry) {
                $product = $this->draft($sku, $entry['hub_id'], $entry);
                $product->set_stock_quantity(0);
                $product->set_stock_status('outofstock');
                $product->save();
            }
            $this->repository->transact(static function (array &$state) use ($current, $products): void {
                $state['catalogue'] = $current;
                $state['products'] = $products;
            });
            return $current;
        }, true));
    }

    private function draft(string $sku, ?int $id, array $entry): \WC_Product_Simple
    {
        if ($id !== null) {
            $product = wc_get_product($id);
            if (!$product instanceof \WC_Product_Simple || $product->get_status() !== 'draft'
                || $product->get_meta(self::PRODUCT_KEY) !== $sku) {
                throw new \DomainException('Lokalna probna skica više nije u predviđenom stanju.');
            }
            return $product;
        }
        $product = new \WC_Product_Simple();
        $product->set_name('STAGING TEST — ' . $entry['name']);
        $product->set_status('draft');
        $product->set_catalog_visibility('hidden');
        $product->set_manage_stock(true);
        $product->set_backorders('no');
        $product->set_regular_price(Money::decimal(Money::addLine($entry['cost_minor'], 2000, 1)));
        $product->update_meta_data(self::PRODUCT_KEY, $sku);
        return $product;
    }

    public function run(string $reference, string $sku, int $quantity): array
    {
        self::reference($reference);
        if (!CatalogueContract::validKey($sku) || $quantity < 1 || $quantity > 5) {
            throw new \InvalidArgumentException('Odaberi artikl i između jedan i pet komada.');
        }
        return $this->repository->exclusive(function () use ($reference, $sku, $quantity): array {
            $order = $this->state()['orders'][$reference] ?? null;
            if ($order === null) {
                $catalogue = $this->refresh();
                $entry = $catalogue[$sku] ?? throw new \DomainException('Artikl nije odobren za udaljenu probu.');
                $order = $this->create($reference, $sku, $quantity, $entry);
            }
            if ($order['sku'] !== $sku || $order['quantity'] !== $quantity) {
                throw new \DomainException('Ista referenca već ima drugi artikl ili količinu.');
            }
            if (in_array($order['stage'], ['simulated', 'cancelled'], true)) {
                return $order;
            }
            $request = ['reference' => $reference, 'cart' => [$sku => $quantity], 'expected_costs' => [$sku => $order['cost_minor']]];
            if ($order['stage'] === 'created') {
                $reserve = $this->client->stagingPilot('reserve', $request);
                $supplierId = self::verifyRemote($reserve, $reference, ['reserved', 'committed']);
                $repeat = $this->client->stagingPilot('reserve', $request);
                if ($supplierId !== self::verifyRemote($repeat, $reference, ['reserved', 'committed'])) {
                    throw new \RuntimeException('Ponovljena rezerva vratila je drugi Woo nalog.');
                }
                $order['supplier_order_id'] = $supplierId;
                $order['stock_reserved'] = $this->refresh()[$sku]['quantity'] ?? null;
                $order['stage'] = 'reserved';
                $this->save($order);
            }
            if ($order['stock_reserved'] !== $order['stock_before'] - $order['quantity']) {
                throw new \RuntimeException('Očitana raspoloživost nakon rezervacije ne odgovara probnoj količini.');
            }
            if ($order['stage'] === 'reserved') {
                $commit = ['reference' => $reference, 'cod_minor' => $order['plan']['total_minor']];
                foreach ([1, 2] as $_) {
                    $remote = $this->client->stagingPilot('commit', $commit);
                    if ($order['supplier_order_id'] !== self::verifyRemote($remote, $reference, ['committed'])
                        || ($remote['instruction']['cod_minor'] ?? null) !== $commit['cod_minor']) {
                        throw new \RuntimeException('Dobavljački nalog ili pouzeće ne odgovaraju potvrdi.');
                    }
                }
                $order['stock_committed'] = $this->refresh()[$sku]['quantity'] ?? null;
                $order['stage'] = 'committed';
                $this->save($order);
            }
            if ($order['stock_committed'] !== $order['stock_reserved']) {
                throw new \RuntimeException('Očitana raspoloživost nakon potvrde ne odgovara rezervaciji.');
            }
            $job = ['status'=>'committed', 'plan'=>$order['plan'], 'woo_order_id'=>$order['hub_order_id']];
            ShipmentSimulation::prepare($job, Money::parse((string) $this->wooOrder($order)->get_total()));
            ShipmentSimulation::track($job, 'P1', 'in-transit', 'in_transit');
            ShipmentSimulation::track($job, 'P1', 'delivered', 'delivered');
            $order['shipment'] = $job['shipments']['P1'];
            $order['stage'] = 'simulated';
            $this->save($order);
            return $order;
        });
    }

    public function cancel(string $reference): array
    {
        self::reference($reference);
        return $this->repository->exclusive(function () use ($reference): array {
            $order = $this->state()['orders'][$reference] ?? throw new \DomainException('Probni nalog ne postoji.');
            if ($order['stage'] === 'cancelled') {
                return $order;
            }
            try {
                $remote = $this->client->stagingPilot('cancel', ['reference' => $reference]);
                self::verifyRemote($remote, $reference, ['cancelled']);
            } catch (LocalSupplierConflict $error) {
                if ($error->reason !== ReservationConflict::UNKNOWN || $order['stage'] !== 'created') {
                    throw $error;
                }
            }
            $order['stock_released'] = $this->refresh()[$order['sku']]['quantity'] ?? null;
            StagingLink::withoutNotifications(function () use (&$order): void {
                $woo = $this->wooOrder($order);
                $woo->update_status('cancelled', 'Završeno čišćenje staging probe. Bez stvarne pošiljke.');
                $order['stage'] = 'cancelled';
                $this->save($order);
            });
            return $order;
        }, $reference);
    }

    public function checkout(\WC_Order $woo, array $invite): array
    {
        $reference = $invite['reference'];
        self::reference($reference);
        return $this->repository->exclusive(function () use ($woo, $reference, $invite): array {
            $record = $this->state()['orders'][$reference] ?? null;
            $sku = $invite['sku'];
            if ($record === null) {
                $entry = $this->state()['catalogue'][$sku] ?? throw new \DomainException('Artikl više nije odobren za probu.');
                $items = array_values($woo->get_items());
                if (count($items) !== 1 || $items[0]->get_product_id() !== $entry['hub_id']
                    || (int)$items[0]->get_quantity() !== 1) {
                    throw new \DomainException('Probni nalog ne odgovara odobrenom artiklu.');
                }
                $sale = Money::parse((string)$items[0]->get_total());
                $plan = Planner::quote([array_merge($entry, ['sku'=>$sku, 'quantity'=>1, 'price_minor'=>$sale])], Fixtures::config());
                if (Money::parse((string)$woo->get_total()) !== $plan['total_minor']) {
                    throw new \DomainException('Iznos blagajne ne odgovara planu pouzeća.');
                }
                $record = ['reference'=>$reference, 'sku'=>$sku, 'quantity'=>1, 'plan'=>$plan,
                    'hub_order_id'=>$woo->get_id(), 'cost_minor'=>$entry['cost_minor'], 'stock_before'=>$entry['quantity'],
                    'stage'=>'created', 'channel'=>'checkout'];
                $this->save($record);
            }
            if ($record['hub_order_id'] !== $woo->get_id() || ($record['channel'] ?? '') !== 'checkout') {
                throw new \DomainException('Ova proba već pripada drugom Woo nalogu.');
            }
            if (in_array($record['stage'], ['cancelled', 'rejected'], true)) {
                throw new \DomainException('Ova probna kupnja je zatvorena.');
            }
            if ($record['stage'] === 'created') {
                try {
                    $reserve = $this->client->stagingPilot('reserve', [
                        'reference'=>$reference, 'cart'=>[$sku=>1], 'expected_costs'=>[$sku=>$record['cost_minor']],
                    ]);
                } catch (LocalSupplierConflict $error) {
                    if ($error->reason !== ReservationConflict::STOCK) {
                        throw $error;
                    }
                    $record['stage'] = 'rejected';
                    $this->save($record);
                    $woo->update_status('failed', 'Dobavljač je odbio probu zbog raspoloživosti.');
                    throw new \DomainException('Zadnji komad više nije raspoloživ.');
                }
                $record['supplier_order_id'] = self::verifyRemote($reserve, $reference, ['reserved','committed']);
                $record['stage'] = 'reserved';
                $record['stock_reserved'] = $this->client->stagingCatalogue()[$sku]['quantity'] ?? null;
                $this->save($record);
            }
            if ($record['stage'] === 'reserved') {
                $commit = ['reference'=>$reference, 'cod_minor'=>$record['plan']['total_minor']];
                $remote = $this->client->stagingPilot('commit', $commit);
                if ($record['supplier_order_id'] !== self::verifyRemote($remote, $reference, ['committed'])
                    || ($remote['instruction']['cod_minor'] ?? null) !== $commit['cod_minor']) {
                    throw new \RuntimeException('Dobavljački nalog ili pouzeće ne odgovaraju potvrdi.');
                }
                if ($invite['interrupt'] && empty($record['interrupted'])) {
                    $record['interrupted'] = true;
                    $this->save($record);
                    throw new \RuntimeException('Simuliran prekid nakon dobavljačke potvrde. Ponovi istu kupnju.');
                }
                $record['stage'] = 'checkout_confirmed';
                $record['stock_committed'] = $this->client->stagingCatalogue()[$sku]['quantity'] ?? null;
                $this->save($record);
            }
            return $record;
        }, $reference);
    }

    private function create(string $reference, string $sku, int $quantity, array $entry): array
    {
        $product = $this->draft($sku, $entry['hub_id'], $entry);
        if ($entry['quantity'] < $quantity) {
            throw new \DomainException('Staging nema dovoljno raspoložive zalihe.');
        }
        $salePrice = Money::parse((string) $product->get_price());
        $line = array_merge($entry, ['sku'=>$sku, 'quantity'=>$quantity, 'price_minor'=>$salePrice]);
        $plan = Planner::quote([$line], Fixtures::config());
        return StagingLink::withoutNotifications(fn() => $this->repository->atomic(function () use ($reference, $sku, $quantity, $entry, $product, $salePrice, $plan): array {
            $order = new \WC_Order();
            $order->set_created_via('barberland-staging-test');
            $order->set_currency('EUR');
            $order->set_status('bl-poc');
            $order->set_payment_method('cod');
            $order->set_billing_first_name('Barberland');
            $order->set_billing_last_name('Staging test');
            $order->update_meta_data('_barberland_origin', 'barberland');
            $order->update_meta_data('_bl_hosted_pilot_ref', $reference);
            $amount = Money::decimal(Money::addLine(0, $salePrice, $quantity));
            $order->add_product($product, $quantity, ['subtotal'=>$amount, 'total'=>$amount]);
            if ($plan['customer_shipping_minor'] > 0) {
                $shipping = new \WC_Order_Item_Shipping();
                $shipping->set_method_title('Probna dostava');
                $shipping->set_total(Money::decimal($plan['customer_shipping_minor']));
                $order->add_item($shipping);
            }
            $order->calculate_totals(false);
            $id = $order->save();
            if ($id < 1 || Money::parse((string) $order->get_total()) !== $plan['total_minor']) {
                throw new \RuntimeException('Woo iznos ne odgovara probnom pouzeću.');
            }
            $record = ['reference'=>$reference, 'sku'=>$sku, 'quantity'=>$quantity, 'plan'=>$plan,
                'hub_order_id'=>$id, 'cost_minor'=>$entry['cost_minor'], 'stock_before'=>$entry['quantity'], 'stage'=>'created'];
            $this->save($record);
            return $record;
        }, true));
    }

    private static function reference(string $reference): void
    {
        if (!preg_match('/^bl-stage-[a-f0-9]{32}$/D', $reference)) {
            throw new \InvalidArgumentException('Neispravna referenca probe.');
        }
    }

    private static function verifyRemote(array $response, string $reference, array $states): int
    {
        $id = $response['woo_order_id'] ?? null;
        if (!is_int($id) || $id < 1 || ($response['reference'] ?? null) !== $reference
            || !in_array($response['status'] ?? null, $states, true)) {
            throw new \RuntimeException('Dobavljač nije potvrdio očekivani probni Woo nalog.');
        }
        return $id;
    }

    private function wooOrder(array $record): \WC_Order
    {
        $order = wc_get_order($record['hub_order_id']);
        if (!$order || $order->get_meta('_bl_hosted_pilot_ref') !== $record['reference']) {
            throw new \DomainException('Woo nalog ne pripada ovoj probi.');
        }
        return $order;
    }

    private function save(array $order): void
    {
        $this->repository->transact(static function (array &$state) use ($order): void {
            $state['orders'][$order['reference']] = $order;
        });
    }
}
