<?php
declare(strict_types=1);

namespace Barberland\Poc;

use Automattic\WooCommerce\Checkout\Helpers\ReserveStock;
use Automattic\WooCommerce\Checkout\Helpers\ReserveStockException;

final class SupplierApi
{
    private Repository $repo;
    private array $catalogue;
    private string $source;

    public function __construct(private bool $staging = false)
    {
        if ($staging) {
            if (!StagingLink::role('supplier')) {
                throw new \RuntimeException('Staging reservations unavailable.');
            }
            $this->source = StagingLink::SOURCE;
            $this->catalogue = CatalogueContract::selection($this->source, get_option(StagingLink::CATALOGUE_OPTION, []));
            $this->repo = new Repository('barberland_staging_supplier');
            $this->repo->install(['reservations' => []]);
            return;
        }
        $this->source = defined('BARBERLAND_POC_SUPPLIER_ID') ? BARBERLAND_POC_SUPPLIER_ID : 'local-supplier';
        $this->catalogue = CatalogueContract::enabled()
            ? CatalogueContract::selection($this->source, get_option('barberland_poc_selected_items', []))
            : Fixtures::catalogue();
        if (!CatalogueContract::enabled() && $this->source !== 'local-supplier') {
            $this->catalogue = array_filter($this->catalogue, fn (array $item): bool => $item['supplier_id'] === $this->source);
        }
        $this->repo = new Repository('barberland_poc_supplier_v3');
        $this->repo->install(['reservations' => [], 'adjustments' => []]);
    }

    public function register(): void
    {
        $namespace = 'barberland-supplier/v1';
        Protocol::route($namespace, '/health', 'GET', static fn() => [
            'role' => 'supplier', 'wp' => $GLOBALS['wp_version'], 'woo' => WC_VERSION,
            'php' => PHP_VERSION, 'hub_loaded' => class_exists(Workflow::class),
            'inventory' => 'woocommerce',
        ]);
        Protocol::route($namespace, '/catalog', 'GET', fn() => $this->catalog());
        Protocol::route($namespace, '/reserve', 'POST', fn($body) => $this->reserve($body));
        Protocol::route($namespace, '/reservation/(?P<reference>[a-zA-Z0-9_-]+)', 'GET', fn($body, $request) => $this->find($request['reference']));
        Protocol::route($namespace, '/commit', 'POST', fn($body) => $this->commit($body));
        Protocol::route($namespace, '/cancel', 'POST', fn($body) => $this->cancel($body));
        Protocol::route($namespace, '/label', 'POST', fn($body) => $this->storeLabel($body));
        Protocol::route($namespace, '/fixture-adjust', 'POST', fn($body) => $this->adjust($body));
    }

    private function product(string $sku): \WC_Product
    {
        $source = $this->catalogue[$sku] ?? throw new \InvalidArgumentException('SKU does not belong to this supplier.');
        if ($this->staging || CatalogueContract::enabled()) return SelectedCatalogue::product($source);
        $id = wc_get_product_id_by_sku('SOURCE-' . $sku);
        if ($id) {
            $product = wc_get_product($id);
            if (!$product || $product->get_meta('_bl_supplier_fixture') !== $sku || !$product->managing_stock() || $product->backorders_allowed()) {
                throw new \DomainException('Source product must use managed Woo stock without backorders.');
            }
            return $product;
        }

        $product = new \WC_Product_Simple();
        $product->set_name($source['name']);
        $product->set_sku('SOURCE-' . $sku);
        $product->set_status('publish');
        $product->set_catalog_visibility('hidden');
        $product->set_manage_stock(true);
        $product->set_stock_quantity($source['quantity']);
        $product->set_backorders('no');
        $product->set_regular_price(Money::decimal($source['price_minor']));
        $product->set_description('Izmišljeni dobavljački artikl — lokalni Woo POC.');
        $product->update_meta_data('_bl_supplier_fixture', $sku);
        $uploads = wp_upload_dir();
        if ($uploads['error']) {
            throw new \RuntimeException('Upload unavailable.');
        }
        $directory = $uploads['basedir'] . '/supplier-poc';
        wp_mkdir_p($directory);
        $file = $directory . '/' . strtolower($sku) . '.png';
        if (!copy(dirname(__DIR__) . '/fixtures/' . basename($file), $file)) {
            throw new \RuntimeException('Image copy failed.');
        }
        $image = wp_insert_attachment(['post_mime_type' => 'image/png', 'post_title' => $sku, 'post_status' => 'inherit'], $file, 0, true);
        if (is_wp_error($image)) {
            throw new \RuntimeException('Image insert failed.');
        }
        update_attached_file($image, $file);
        wp_update_attachment_metadata($image, ['width' => 640, 'height' => 480, 'file' => 'supplier-poc/' . basename($file), 'sizes' => []]);
        $product->set_image_id($image);
        $product->save();
        return $product;
    }

    public function catalog(): array
    {
        // Allocate before sampling stock so a delayed response cannot get a newer revision.
        $revision = $this->repo->nextRevision();
        $items = [];
        foreach ($this->catalogue as $sku => $item) {
            if (CatalogueContract::enabled()) {
                $items[$sku] = SelectedCatalogue::snapshot($item);
                continue;
            }
            $product = $this->product($sku);
            $item['quantity'] = $product->is_in_stock()
                ? max(0, (int) $product->get_stock_quantity() - (int) wc_get_held_stock_quantity($product))
                : 0;
            $items[$sku] = $item + [
                'sku' => $sku, 'source_id' => $sku, 'product_id' => $product->get_id(),
                'description' => $product->get_description(),
                'image_base64' => base64_encode(file_get_contents(dirname(__DIR__) . '/fixtures/' . strtolower($sku) . '.png')),
            ];
            if (ErpStockGuard::paused($product)) {
                $items[$sku]['inventory_paused'] = true;
            }
        }
        return ['source_id' => $this->source, 'revision' => $revision, 'items' => $items] + (CatalogueContract::enabled() ? ['origin'=>untrailingslashit(home_url('/'))] : []);
    }

    public function find(string $ref): array
    {
        $ref = Protocol::reference($ref);
        $record = $this->repo->read()['state']['reservations'][$ref] ?? throw new ReservationConflict(ReservationConflict::UNKNOWN, 'Unknown reservation.');
        if ($record['status'] === 'reserved' && $record['expires_at'] <= time()) {
            return $this->cancel(['reference' => $ref]);
        }
        return $record;
    }

    public function reserve(array $body): array
    {
        return $this->repo->atomic(fn() => $this->reserveOrder($body), $this->staging);
    }

    private function reserveOrder(array $body): array
    {
        $ref = Protocol::reference($body['reference'] ?? null);
        $cart = Protocol::cart($body['cart'] ?? null, $this->staging ? true : null);
        $expected = $body['expected_costs'] ?? null;
        if (!is_array($expected)) {
            throw new \InvalidArgumentException('Expected costs must be an object.');
        }
        ksort($expected);
        $hash = hash('sha256', wp_json_encode([$cart, $expected]));
        $record = $this->repo->transact(function (array &$state) use ($ref, $hash, $cart, $expected) {
            if (isset($state['reservations'][$ref])) {
                $record = $state['reservations'][$ref];
                if ($record['hash'] !== $hash) {
                    throw new ReservationConflict(ReservationConflict::REFERENCE, 'Reservation reference already has a different request.');
                }
                if (in_array($record['status'], ['cancelled', 'expired'], true)) {
                    throw new ReservationConflict(ReservationConflict::INACTIVE, 'Reference conflict or inactive reservation.');
                }
                return $record + ['existing' => true];
            }
            $lines = [];
            $supplier = null;
            $purchase = 0;
            foreach ($cart as $sku => $quantity) {
                $line = $this->catalogue[$sku] ?? throw new \InvalidArgumentException('SKU does not belong to this supplier.');
                if ($this->staging || CatalogueContract::enabled()) {
                    $line = SelectedCatalogue::snapshot($line);
                    if ($line['quantity'] < $quantity) {
                        throw new ReservationConflict(ReservationConflict::STOCK, 'Insufficient supplier inventory.');
                    }
                }
                if ($supplier !== null && $supplier !== $line['supplier_id']) {
                    throw new \InvalidArgumentException('One supplier per reservation.');
                }
                $supplier = $line['supplier_id'];
                if (($expected[$sku] ?? null) !== $line['cost_minor']) {
                    throw new ReservationConflict(ReservationConflict::PRICE, 'Purchase price changed.');
                }
                $purchase = Money::addLine($purchase, $line['cost_minor'], $quantity);
                $lines[$sku] = $line;
            }

            return $state['reservations'][$ref] = [
                'reference' => $ref, 'hash' => $hash, 'cart' => $cart, 'lines' => $lines, 'supplier_id' => $supplier,
                'status' => 'reserving', 'expires_at' => time() + 300, 'woo_order_id' => null, 'instruction' => null,
            ];
        });
        if (isset($record['existing'])) {
            if ($record['status'] === 'reserved' && $record['expires_at'] <= time()) {
                throw new ReservationConflict(ReservationConflict::INACTIVE, 'Reference conflict or inactive reservation.');
            }
            if ($record['status'] === 'creating' && $this->completedOrderExists($record)) {
                return $this->setStatus($ref, 'committed');
            }
            if (!in_array($record['status'], ['reserved', 'committed'], true)) {
                throw new \DomainException('Reservation unavailable; recover existing reference.');
            }
            return $record;
        }

        $lines = $record['lines'];
        $supplier = $record['supplier_id'];
        $order = new \WC_Order();
        $order->set_created_via($this->staging ? 'barberland-staging-test' : 'barberland-remote-poc');
        $order->set_status('pending');
        $order->set_currency('EUR');
        $order->set_payment_method('cod');
        $order->set_billing_company($this->staging ? 'Barberland — staging test' : 'Hogar — lokalni POC');
        foreach ($cart as $sku => $quantity) {
            $order->add_product($this->product($sku), $quantity, [
                'subtotal' => Money::decimal($lines[$sku]['cost_minor'] * $quantity),
                'total' => Money::decimal($lines[$sku]['cost_minor'] * $quantity),
            ]);
        }
        foreach ([
            '_barberland_poc' => '1', '_barberland_origin' => 'barberland', '_barberland_poc_role' => 'supplier',
            '_barberland_poc_reservation' => $ref, '_barberland_poc_supplier' => $supplier, '_barberland_remote' => '1',
        ] as $key => $value) {
            $order->update_meta_data($key, $value);
        }
        $order->calculate_totals(false);
        $id = $order->save();
        $this->repo->transact(static function (array &$state) use ($ref, $id): void {
            $state['reservations'][$ref]['woo_order_id'] = $id;
        });

        try {
            (new ReserveStock())->reserve_stock_for_order($order, 5);
        } catch (ReserveStockException $error) {
            $order->update_status('cancelled', 'WooCommerce nije mogao rezervirati robu.');
            $this->setStatus($ref, 'cancelled');
            throw new ReservationConflict(ReservationConflict::STOCK, 'Insufficient supplier inventory.', $error);
        }
        return $this->setStatus($ref, 'reserved');
    }

    public function commit(array $body): array
    {
        return $this->repo->atomic(fn() => $this->commitOrder($body), $this->staging);
    }

    private function commitOrder(array $body): array
    {
        $ref = Protocol::reference($body['reference'] ?? null);
        $input = $body['instruction'] ?? [];
        if (!is_array($input) || !in_array($input['mode'] ?? '', ['DIRECT_TO_CUSTOMER', 'HOLD_FOR_BARBERLAND_PICKUP'], true)
            || !is_int($input['cod_minor'] ?? null) || $input['cod_minor'] < 0
            || ($input['mode'] === 'HOLD_FOR_BARBERLAND_PICKUP' && $input['cod_minor'] !== 0)) {
            throw new \InvalidArgumentException('Invalid shipping instruction.');
        }
        $instruction = ['mode' => $input['mode'], 'cod_minor' => $input['cod_minor'], 'collection_owner' => 'HOGAR_POC'];
        $delivery = null;
        if (array_key_exists('delivery', $input)) {
            if ($input['mode'] !== 'DIRECT_TO_CUSTOMER') {
                throw new \InvalidArgumentException('Podaci kupca dopušteni su samo za izravnu dostavu.');
            }
            $delivery = Protocol::deliveryAddress($input['delivery']);
            $instruction['delivery_hash'] = hash('sha256', wp_json_encode($delivery, JSON_THROW_ON_ERROR));
        }
        $record = $this->repo->transact(static function (array &$state) use ($ref, $instruction) {
            $current = $state['reservations'][$ref] ?? throw new ReservationConflict(ReservationConflict::UNKNOWN, 'Unknown reservation.');
            if ($current['status'] === 'committed' && $current['instruction'] === $instruction) {
                return $current;
            }
            if ($current['status'] === 'creating' && $current['instruction'] === $instruction) {
                return $current + ['recover_existing' => true];
            }
            if ($current['status'] === 'cancelled' || ($current['status'] === 'reserved' && $current['expires_at'] <= time())) {
                throw new ReservationConflict(ReservationConflict::INACTIVE, 'Reference conflict or inactive reservation.');
            }
            if ($current['status'] !== 'reserved') {
                throw new \DomainException('Reservation unavailable; recover existing reference.');
            }
            $current['status'] = 'creating';
            $current['instruction'] = $instruction;
            return $state['reservations'][$ref] = $current;
        });
        if ($record['status'] === 'committed') {
            return $record;
        }
        if (isset($record['recover_existing'])) {
            if (!$this->completedOrderExists($record)) {
                throw new \DomainException('Reservation unavailable; recover existing reference.');
            }
            return $this->setStatus($ref, 'committed');
        }
        $order = $this->order($record);
        // Recheck stock before converting the hold. A different duration also
        // changes its expiry when both Woo writes fall in the same SQL second.
        try {
            (new ReserveStock())->reserve_stock_for_order($order, 6);
        } catch (ReserveStockException $error) {
            $order->update_status('cancelled', 'WooCommerce nije mogao obnoviti rezervaciju.');
            $this->setStatus($ref, 'cancelled');
            throw new ReservationConflict(ReservationConflict::STOCK, 'Insufficient supplier inventory.', $error);
        }
        $order->update_meta_data('_barberland_poc_instruction', $instruction);
        if ($delivery !== null) {
            $order->set_address($delivery, 'shipping');
        }
        $order->save();
        wc_maybe_reduce_stock_levels($order->get_id());
        foreach ($this->order($record)->get_items() as $item) {
            if ((int) $item->get_meta('_reduced_stock') !== (int) $item->get_quantity()) {
                throw new \RuntimeException('Woo stock reduction requires recovery.');
            }
        }
        $order->update_status('bl-poc');
        do_action('barberland_poc_supplier_order_saved', $order->get_id());
        return $this->setStatus($ref, 'committed');
    }

    public function cancel(array $body): array
    {
        return $this->repo->atomic(fn() => $this->cancelOrder($body), $this->staging);
    }

    private function cancelOrder(array $body): array
    {
        $ref = Protocol::reference($body['reference'] ?? null);
        $record = $this->repo->transact(static function (array &$state) use ($ref) {
            $record = $state['reservations'][$ref] ?? throw new ReservationConflict(ReservationConflict::UNKNOWN, 'Unknown reservation.');
            if ($record['status'] === 'cancelled') {
                return $record;
            }
            if (!in_array($record['status'], ['reserved', 'committed', 'cancelling'], true)) {
                throw new \DomainException('Reservation requires controlled recovery.');
            }
            if (!empty($record['handover'])) {
                // The supplier's handover is the physical truth; the Hub must use a return instead.
                throw new \DomainException('Package already handed over.');
            }
            $record['status'] = 'cancelling';
            return $state['reservations'][$ref] = $record;
        });
        if ($record['status'] !== 'cancelled') {
            $order = $this->order($record);
            wc_release_stock_for_order($order);
            if (!$order->has_status('cancelled')) {
                // Woo restores only the amounts in this order's _reduced_stock markers.
                $order->update_status('cancelled', 'Lokalni udaljeni POC otkaz.');
            }
            return $this->setStatus($ref, 'cancelled');
        }
        return $record;
    }

    /** Hub pushes the centrally created label for one direct package, one PDF per A4 start position. */
    public function storeLabel(array $body): array
    {
        $ref = Protocol::reference($body['reference'] ?? null);
        $clientReference = $body['client_reference'] ?? '';
        $parcel = $body['parcel_number'] ?? '';
        $cod = $body['cod_minor'] ?? null;
        $pdfs = $body['pdf_base64'] ?? null;
        if (!is_string($clientReference) || !preg_match('/^BL-[1-9]\d{0,14}-[1-9]\d{0,2}$/D', $clientReference)
            || strlen($clientReference) > 20 || !is_string($parcel) || !preg_match('/^[A-Z0-9-]{4,40}$/D', $parcel)
            || !is_int($cod) || $cod < 0 || !is_array($pdfs) || array_keys($pdfs) !== [1, 2, 3, 4]) {
            throw new \InvalidArgumentException('Invalid label.');
        }
        $decoded = [];
        foreach ($pdfs as $position => $pdf) {
            $bytes = is_string($pdf) ? base64_decode($pdf, true) : false;
            if ($bytes === false || strlen($bytes) > 200000 || !str_starts_with($bytes, '%PDF-')) {
                throw new \InvalidArgumentException('Invalid label PDF.');
            }
            $decoded[(int) $position] = $pdf;
        }
        $label = ['client_reference' => $clientReference, 'parcel_number' => $parcel, 'cod_minor' => $cod,
            'hash' => hash('sha256', wp_json_encode($decoded))];
        $record = $this->repo->transact(static function (array &$state) use ($ref, $label) {
            $record = &$state['reservations'][$ref];
            if (!$record || $record['status'] !== 'committed') {
                throw new \DomainException('Label requires a committed supplier order.');
            }
            if (($record['instruction']['mode'] ?? '') !== 'DIRECT_TO_CUSTOMER' || $record['instruction']['cod_minor'] !== $label['cod_minor']) {
                throw new \DomainException('Label does not match the shipping instruction.');
            }
            if (isset($record['label'])) {
                if ($record['label'] !== $label) {
                    throw new \DomainException('Label already stored for this order.');
                }
                return $record;
            }
            if (!empty($record['handover'])) {
                throw new \DomainException('Package already handed over.');
            }
            $record['label'] = $label;
            return $record;
        });
        $order = $this->order($record);
        if ($order->get_meta('_bl_gls_label_hash') !== $label['hash']) {
            $order->update_meta_data('_bl_gls_labels', $decoded);
            $order->update_meta_data('_bl_gls_label_hash', $label['hash']);
            $order->update_meta_data('_bl_gls_client_reference', $clientReference);
            $order->add_order_note('GLS naljepnica ' . $clientReference . ' spremna za ispis.');
            $order->save();
        }
        return $record;
    }

    /** The supplier confirms that goods left its desk; afterwards the Hub cannot cancel this part. */
    public function handover(string $ref): array
    {
        $ref = Protocol::reference($ref);
        $record = $this->repo->transact(static function (array &$state) use ($ref) {
            $record = &$state['reservations'][$ref];
            if (!$record || $record['status'] !== 'committed') {
                throw new \DomainException('Nalog je otkazan ili još nije potvrđen.');
            }
            if (!empty($record['handover'])) {
                return $record;
            }
            $direct = ($record['instruction']['mode'] ?? '') === 'DIRECT_TO_CUSTOMER';
            if ($direct && !isset($record['label'])) {
                throw new \DomainException('Prije predaje ispiši GLS naljepnicu.');
            }
            $record['handover'] = ['at' => time(), 'mode' => $record['instruction']['mode']];
            return $record;
        });
        $order = $this->order($record);
        if ($order->get_meta('_bl_handover_at') === '') {
            $order->update_meta_data('_bl_handover_at', (string) $record['handover']['at']);
            $order->add_order_note($record['handover']['mode'] === 'DIRECT_TO_CUSTOMER'
                ? 'Paket predan GLS-u.' : 'Roba predana Barberlandovu prikupu.');
            $order->save();
        }
        return $record;
    }

    public function record(int $orderId): array
    {
        foreach ($this->repo->read()['state']['reservations'] as $record) {
            if ($record['woo_order_id'] === $orderId) {
                return $record;
            }
        }
        throw new \DomainException('Nalog nije Barberlandov.');
    }

    private function completedOrderExists(array $record): bool
    {
        $order = $this->order($record);
        if (!$order->has_status('bl-poc') || $order->get_meta('_barberland_poc_instruction') !== $record['instruction']) {
            return false;
        }
        if (!$order->get_data_store()->get_stock_reduced($order->get_id())) {
            return false;
        }
        foreach ($order->get_items() as $item) {
            if ((int) $item->get_meta('_reduced_stock') !== (int) $item->get_quantity()) {
                return false;
            }
        }
        return count($order->get_items()) === count($record['cart']);
    }

    private function order(array $record): \WC_Order
    {
        $order = wc_get_order($record['woo_order_id']);
        if (!$order || $order->get_meta('_barberland_poc_reservation') !== $record['reference']) {
            throw new \DomainException('Missing supplier order.');
        }
        return $order;
    }

    private function setStatus(string $ref, string $status): array
    {
        return $this->repo->transact(static function (array &$state) use ($ref, $status) {
            $reservation = &$state['reservations'][$ref];
            if ($status === 'committed' && !in_array($reservation['status'], ['creating', 'committed'], true)) {
                throw new \DomainException('Reservation state changed during confirmation.');
            }
            $reservation['status'] = $status;
            return $reservation;
        });
    }

    private function adjust(array $body): array
    {
        if (CatalogueContract::enabled()) throw new \DomainException('Fixture adjustment not available for selected catalogue.');
        $ref = Protocol::reference($body['reference'] ?? null);
        $sku = $body['sku'] ?? '';
        $delta = $body['delta'] ?? null;
        if (!is_string($sku) || !isset($this->catalogue[$sku]) || !is_int($delta) || abs($delta) > 100) {
            throw new \InvalidArgumentException('Invalid local stock adjustment.');
        }
        $product = $this->product($sku);
        $apply = $this->repo->transact(static function (array &$state) use ($ref, $sku, $delta) {
            if (isset($state['adjustments'][$ref])) {
                $previous = $state['adjustments'][$ref];
                if ($previous['change'] !== [$sku, $delta] || !$previous['applied']) {
                    throw new \DomainException('Adjustment conflict or recovery needed.');
                }
                return false;
            }
            $state['adjustments'][$ref] = ['change' => [$sku, $delta], 'applied' => false];
            return true;
        });
        if ($apply) {
            if ((int) $product->get_stock_quantity() + $delta < 0) {
                throw new \DomainException('Negative Woo stock.');
            }
            $result = wc_update_product_stock($product, abs($delta), $delta < 0 ? 'decrease' : 'increase');
            if (!is_numeric($result)) {
                throw new \RuntimeException('Woo stock adjustment failed.');
            }
            $this->repo->transact(static function (array &$state) use ($ref): void {
                $state['adjustments'][$ref]['applied'] = true;
            });
        }
        return ['quantity' => (int) $product->get_stock_quantity()];
    }
}
