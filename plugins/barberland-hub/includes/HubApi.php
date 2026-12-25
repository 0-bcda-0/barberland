<?php
declare(strict_types=1);
namespace Barberland\Poc;

final class HubApi
{
    private Repository $repo;
    public function __construct(){ $this->repo=new Repository('barberland_poc_hub_v2');$this->repo->install(['source_revision'=>-1,'catalogue'=>[],'products'=>[],'jobs'=>[]]); }
    public function register():void
    {
        Protocol::route('barberland-hub/v1','/health','GET',static fn()=>['role'=>'hub','wp'=>$GLOBALS['wp_version'],'woo'=>WC_VERSION,'php'=>PHP_VERSION]);
        Protocol::route('barberland-hub/v1','/projection','GET',fn()=> $this->projection());
        Protocol::route('barberland-hub/v1','/sync','POST',fn($b)=>$this->sync($b));
        Protocol::route('barberland-hub/v1','/jobs','GET',fn()=> $this->listing());
        Protocol::route('barberland-hub/v1','/jobs','POST',fn($b)=>$this->queue($b));
        Protocol::route('barberland-hub/v1','/jobs/(?P<reference>[a-zA-Z0-9_-]+)','GET',fn($b,$r)=>$this->job($r['reference']));
        Protocol::route('barberland-hub/v1','/event','POST',fn($b)=>$this->event($b));
        Protocol::route('barberland-hub/v1', '/shipments', 'POST', fn($body) => $this->shipments(Protocol::reference($body['reference'] ?? null)));
        Protocol::route('barberland-hub/v1', '/shipment-labels', 'POST', fn($body) => [
            'pdf_base64' => base64_encode($this->shipmentPdf(Protocol::reference($body['reference'] ?? null), (int) ($body['position'] ?? 0))),
        ]);
        Protocol::route('barberland-hub/v1', '/shipment-event', 'POST', fn($body) => $this->shipmentEvent($body));
        Protocol::route('barberland-hub/v1', '/cod-remittances', 'POST', fn($body) => $this->registerRemittance($body));
        Protocol::route('barberland-hub/v1', '/package-cancel', 'POST', fn($body) => $this->cancelPackage(
            Protocol::reference($body['reference'] ?? null), (string) ($body['package'] ?? ''), Protocol::reference($body['request_id'] ?? null)));
        Protocol::route('barberland-hub/v1', '/settlement', 'POST', fn($body) => $this->settlement(
            (string) ($body['period'] ?? ''), is_array($body['options'] ?? null) ? $body['options'] : [], ($body['close'] ?? false) === true));
        Protocol::route('barberland-hub/v1', '/settlement-corrections', 'POST', fn($body) => $this->addSettlementCorrection($body));
        Protocol::route('barberland-hub/v1', '/supplier-statement', 'POST', fn($body) => ['csv' => Settlement::supplierCsv(
            $this->settlement((string) ($body['period'] ?? ''), is_array($body['options'] ?? null) ? $body['options'] : []),
            (string) ($body['supplier_id'] ?? ''))]);
    }

    public function recordLabel(string $ref, string $part, string $clientReference): array
    {
        return $this->repo->transact(static function (array &$state) use ($ref, $part, $clientReference): array {
            $job = &$state['jobs'][$ref];
            if (!$job || !isset($job['parts'][$part])) {
                throw new \DomainException('Unknown hub job.');
            }
            $job['parts'][$part]['label'] = $clientReference;
            return $job;
        });
    }

    public function recordHandover(string $ref, string $part, array $handover): array
    {
        return $this->repo->transact(static function (array &$state) use ($ref, $part, $handover): array {
            $job = &$state['jobs'][$ref];
            if (!$job || !isset($job['parts'][$part]) || !in_array($handover['mode'] ?? '', ['DIRECT_TO_CUSTOMER', 'HOLD_FOR_BARBERLAND_PICKUP'], true)) {
                throw new \DomainException('Unknown supplier handover.');
            }
            if (!empty($job['parts'][$part]['handover'])) {
                return $job;
            }
            $job['parts'][$part]['handover'] = ['at' => (int) $handover['at'], 'mode' => $handover['mode']];
            $suffix = SupplierLink::directParts($job)[$part] ?? null;
            if ($suffix !== null && ($job['shipments'][$suffix]['status'] ?? '') === 'prepared') {
                ShipmentSimulation::track($job, $suffix, 'supplier-handover-' . $part, 'in_transit');
            }
            return $job;
        });
    }

    public function cancelPackage(string $ref, string $suffix, string $requestId): array
    {
        $cancellation = $this->repo->transact(static function (array &$state) use ($ref, $suffix, $requestId): array {
            if (!isset($state['jobs'][$ref])) {
                throw new \DomainException('Unknown hub job.');
            }
            return PackageCancellation::request($state['jobs'][$ref], $suffix, $requestId);
        });
        do_action('barberland_poc_queue_job', $ref);
        return $cancellation;
    }

    public function completePackageCancellation(string $ref, string $suffix, array $released): array
    {
        return $this->repo->transact(static function (array &$state) use ($ref, $suffix, $released): array {
            return PackageCancellation::complete($state['jobs'][$ref], $suffix, $released);
        });
    }

    public function refusePackageCancellation(string $ref, string $suffix, string $reason, array $released): array
    {
        return $this->repo->transact(static function (array &$state) use ($ref, $suffix, $reason, $released): array {
            $job = &$state['jobs'][$ref];
            foreach ($released as $part) {
                // A released supplier order stays released; the rest of the package needs manual handling.
                $job['parts'][$part]['cancelled'] = true;
            }
            return PackageCancellation::refuse($job, $suffix, $reason . ($released ? ' Oslobođeno: ' . implode(', ', $released) . '.' : ''));
        });
    }

    /** Record the cancelled package as a Woo refund without money movement or restocking. */
    public function refundPackage(string $ref, string $suffix): array
    {
        $job = $this->job($ref);
        $cancellation = $job['package_cancellations'][$suffix] ?? null;
        if (($cancellation['status'] ?? '') !== 'cancelled' || !empty($cancellation['refund_id'])) {
            return $job;
        }
        $order = $this->checkoutOrder($job);
        $existing = $order->get_meta('_bl_package_refunds');
        $existing = is_array($existing) ? $existing : [];
        $marker = $ref . '/' . $suffix;
        // The refund carries its own package marker, written in the same Woo save. A retry after an
        // interruption between that save and the bookkeeping below finds it instead of refunding twice.
        $refundId = $existing[$suffix] ?? self::packageRefund($order, $marker);
        if (!$refundId) {
            $quantities = [];
            foreach (PackageCancellation::package($job, $suffix)['lines'] as $line) {
                $quantities[$line['sku']] = ['qty' => $line['quantity'], 'minor' => $line['price_minor'] * $line['quantity']];
            }
            $items = [];
            foreach ($order->get_items() as $itemId => $item) {
                $product = $item->get_product();
                $sku = $product ? $product->get_meta('_bl_remote_source') : '';
                if (isset($quantities[$sku])) {
                    $items[$itemId] = ['qty' => $quantities[$sku]['qty'], 'refund_total' => Money::decimal($quantities[$sku]['minor']), 'refund_tax' => []];
                    unset($quantities[$sku]);
                }
            }
            if ($quantities) {
                throw new \RuntimeException('Woo order does not contain the cancelled package.');
            }
            $orderId = $order->get_id();
            $tag = static function ($refund, array $args) use ($marker, $orderId): void {
                if ((int) $args['order_id'] === $orderId) {
                    $refund->update_meta_data('_bl_package_refund', $marker);
                }
            };
            add_action('woocommerce_create_refund', $tag, 10, 2);
            try {
                $refund = wc_create_refund([
                    'order_id' => $orderId, 'amount' => Money::decimal($cancellation['goods_minor']),
                    'reason' => 'Otkazan paket ' . $suffix . ' prije predaje (pouzeće se ne naplaćuje).',
                    'line_items' => $items, 'refund_payment' => false, 'restock_items' => false,
                ]);
            } finally {
                remove_action('woocommerce_create_refund', $tag, 10);
            }
            if (is_wp_error($refund)) {
                throw new \RuntimeException('Woo refund failed.');
            }
            $refundId = $refund->get_id();
            do_action('barberland_poc_package_refund_saved', $refundId, $marker);
            $order = wc_get_order($orderId);
        }
        if (($existing[$suffix] ?? null) !== $refundId) {
            $existing[$suffix] = $refundId;
            $order->update_meta_data('_bl_package_refunds', $existing);
            $order->save();
        }
        return $this->repo->transact(static function (array &$state) use ($ref, $suffix, $refundId): array {
            $state['jobs'][$ref]['package_cancellations'][$suffix]['refund_id'] = $refundId;
            return $state['jobs'][$ref];
        });
    }

    private static function packageRefund(\WC_Order $order, string $marker): ?int
    {
        $refunds = wc_get_orders(['type' => 'shop_order_refund', 'parent' => $order->get_id(), 'limit' => -1]);
        $found = [];
        foreach ($refunds as $refund) {
            if ($refund->get_meta('_bl_package_refund') === $marker) {
                $found[] = $refund->get_id();
            }
        }
        if (count($found) > 1) {
            throw new \LogicException('Paket ima više Woo povrata; potrebna je ručna provjera.');
        }
        return $found[0] ?? null;
    }

    public function settlement(string $period, array $options, bool $close = false): array
    {
        if ($close) {
            return $this->repo->transact(static fn (array &$state): array => Settlement::close($state, $period, $options, time()));
        }
        return Settlement::statement($this->repo->read()['state'], $period, $options);
    }

    public function addSettlementCorrection(array $body): array
    {
        return $this->repo->transact(static fn (array &$state): array => Settlement::addCorrection($state, $body));
    }
    public function projection():array
    {
        $s=$this->repo->read()['state'];$result=[];
        foreach($s['products'] as $sku=>$id){$p=wc_get_product($id);if(!$p)continue;$result[$sku]=['id'=>$id,'name'=>$p->get_name(),'description'=>$p->get_description(),'price'=>$p->get_price(),'quantity'=>$p->get_stock_quantity(),'image_id'=>$p->get_image_id(),'image_url'=>wp_get_attachment_url($p->get_image_id())];}
        return ['revision'=>$s['source_revision'],'products'=>$result];
    }
    public function sync(array $b):array
    {
        if (CatalogueContract::enabled()) return $this->syncSelected($b);
        if(($b['source_id']??'')!=='local-supplier'||!is_int($b['revision']??null)||!is_array($b['items']??null)||count($b['items'])!==5)throw new \InvalidArgumentException('Invalid source snapshot.');
        $current=$this->repo->read()['state'];
        $this->checkSourceRevisions($b, $current);
        if($b['revision']<$current['source_revision'])throw new \DomainException('Stale inventory revision.');
        $hash=hash('sha256',wp_json_encode($b));
        if($b['revision']===$current['source_revision']){if(($current['source_hash']??'')!==$hash)throw new \DomainException('Revision payload conflict.');return ['revision'=>$b['revision'],'products'=>$current['products']];}
        // Validate the entire snapshot before changing any Woo product.
        foreach($b['items'] as $sku=>$i){
            if(!isset(Fixtures::catalogue()[$sku])||($i['sku']??null)!==$sku||!is_int($i['quantity']??null)||$i['quantity']<0||!is_int($i['cost_minor']??null)||$i['cost_minor']<0||!is_int($i['price_minor']??null)||$i['price_minor']<0)throw new \InvalidArgumentException('Invalid source item.');
            foreach(['supplier_id','location_id','collectable'] as $field)if(($i[$field]??null)!==Fixtures::catalogue()[$sku][$field])throw new \InvalidArgumentException('Unsupported fixture routing.');
            $png=base64_decode($i['image_base64']??'',true);if($png===false||strlen($png)>1000000||substr($png,0,8)!==hex2bin('89504e470d0a1a0a'))throw new \InvalidArgumentException('Invalid fixture image.');
        }
        $this->repo->transact(function(array &$s)use($b,$hash){
            $this->checkSourceRevisions($b, $s);
            if($b['revision']<$s['source_revision'])throw new \DomainException('Stale concurrent snapshot.');
            if(isset($s['sync_claim']) && $s['sync_claim']!==$hash)throw new \DomainException('Another sync is in progress; resume its snapshot.');
            $s['sync_claim']=$hash;$s['sync_snapshot']=$b;
        });
        $ids=[];$catalogue=[];
        foreach($b['items'] as $sku=>$i){
            $wooSku='REMOTE-'.$sku;$id=wc_get_product_id_by_sku($wooSku);$p=$id?wc_get_product($id):new \WC_Product_Simple();
            if($id&&$p->get_meta('_bl_remote_source')!==$sku)throw new \DomainException('SKU belongs to another catalogue.');
            if(!$id){
                $p->set_name(sanitize_text_field($i['name']));$p->set_sku($wooSku);$p->set_status('publish');$p->set_catalog_visibility('hidden');$p->set_regular_price(Money::decimal($i['price_minor']));$p->set_description(wp_kses_post($i['description']));
                $uploads=wp_upload_dir();if($uploads['error'])throw new \RuntimeException('Upload unavailable.');
                $dir=$uploads['basedir'].'/barberland-remote';wp_mkdir_p($dir);$file=$dir.'/'.strtolower($sku).'.png';
                if(file_put_contents($file,base64_decode($i['image_base64'],true))===false)throw new \RuntimeException('Image write failed.');
                $aid=wp_insert_attachment(['post_mime_type'=>'image/png','post_title'=>$wooSku,'post_status'=>'inherit'],$file,0,true);if(is_wp_error($aid))throw new \RuntimeException('Attachment failed.');update_attached_file($aid,$file);wp_update_attachment_metadata($aid,['width'=>640,'height'=>480,'file'=>'barberland-remote/'.basename($file),'sizes'=>[]]);$p->set_image_id($aid);
            }
            $p->set_status('publish');$p->set_manage_stock(true);$p->set_stock_quantity($i['quantity']);$p->set_stock_status($i['quantity']>0?'instock':'outofstock');$p->update_meta_data('_bl_remote_source',$sku);$p->update_meta_data('_barberland_poc_fixture','1');$p->update_meta_data('_bl_purchase_minor',$i['cost_minor']);$ids[$sku]=$p->save();
            unset($i['image_base64']);$i['price_minor']=Money::parse((string)$p->get_price());$catalogue[$sku]=$i;
        }
        $this->repo->transact(static function(array &$s)use($b,$hash,$catalogue,$ids){if($b['revision']<$s['source_revision'])throw new \DomainException('Concurrent stale sync.');unset($s['sync_claim'],$s['sync_snapshot']);$s['source_revision']=$b['revision'];$s['source_revisions']=$b['source_revisions']??[];$s['source_hash']=$hash;$s['catalogue']=$catalogue;$s['products']=$ids;});
        return ['revision'=>$b['revision'],'products'=>$ids];
    }

    private function syncSelected(array $snapshot): array
    {
        if (($snapshot['source_id'] ?? '') !== 'local-supplier' || !is_int($snapshot['revision'] ?? null)
            || !is_array($snapshot['items'] ?? null)) {
            throw new \InvalidArgumentException('Invalid selected catalogue snapshot.');
        }
        return $this->repo->exclusive(function () use ($snapshot): array {
            $current = $this->repo->read()['state'];
            $this->checkSourceRevisions($snapshot, $current);
            $hash = hash('sha256', wp_json_encode($snapshot, JSON_THROW_ON_ERROR));
            if ($snapshot['revision'] < $current['source_revision']) throw new \DomainException('Stale inventory revision.');
            if ($snapshot['revision'] === $current['source_revision'] && ($current['source_hash'] ?? '') !== $hash) {
                throw new \DomainException('Revision payload conflict.');
            }

            // Authenticate and validate the entire selection; never allow a remote snapshot to publish products.
            $prepared = [];
            $ids = [];
            $locations = [];
            foreach ($snapshot['items'] as $sku => $raw) {
                if (!is_array($raw) || !is_string($raw['supplier_id'] ?? null)
                    || !is_int($raw['quantity'] ?? null) || $raw['quantity'] < 0
                    || !is_int($raw['product_id'] ?? null) || $raw['product_id'] !== ($raw['id'] ?? null)
                    || !is_string($raw['name'] ?? null) || trim($raw['name']) === '') {
                    throw new \InvalidArgumentException('Invalid selected item.');
                }
                $entry = CatalogueContract::selection($raw['supplier_id'], [$raw])[$sku] ?? null;
                if (!$entry || ($raw['sku'] ?? null) !== $sku) throw new \DomainException('Selected item identity mismatch.');
                if (isset($locations[$entry['supplier_id']]) && $locations[$entry['supplier_id']] !== $entry['location_id']) {
                    throw new \DomainException('One supplier order cannot carry two pickup locations.');
                }
                $locations[$entry['supplier_id']] = $entry['location_id'];
                $entry += ['quantity'=>$raw['quantity'], 'product_id'=>$raw['product_id'], 'name'=>$raw['name']];
                $origin = LocalSupplierClient::origin($entry['supplier_id']);
                $target = SelectedCatalogue::target($origin, $entry);
                if (!$target) continue; // An approved source is not automatically a Barberland product.
                if (isset($ids[$target->get_id()])) throw new \DomainException('Duplicate catalogue target.');
                Money::parse((string) $target->get_price());
                $ids[$target->get_id()] = true;
                $prepared[$sku] = [$origin, $entry, $target];
            }
            $catalogue = []; $products = [];
            foreach ($prepared as $sku => [$origin, $entry, $target]) {
                $catalogue[$sku] = SelectedCatalogue::bind($origin, $entry, $target);
                $catalogue[$sku]['location_id'] = $entry['supplier_id'] . ':' . $entry['location_id'];
                $products[$sku] = $target->get_id();
            }
            // Delisted sources are no longer available on the storefront. Keep the order journal.
            foreach (array_diff_key($current['catalogue'], $catalogue) as $sku => $old) {
                $product = wc_get_product($old['hub_product_id'] ?? 0);
                if ($product && $product->get_meta('_bl_remote_source') === $sku) {
                    $product->set_stock_quantity(0);
                    $product->set_stock_status('outofstock');
                    $product->save();
                }
            }
            // Keep historical product pointers so an in-flight job can still complete after delisting.
            $this->repo->transact(static function (array &$state) use ($snapshot, $hash, $catalogue, $products): void {
                if ($snapshot['revision'] > $state['source_revision']) {
                    $state['source_synced_at'] = time();
                    unset($state['source_sync_failed']);
                }
                $state['source_revision'] = $snapshot['revision'];
                $state['source_revisions'] = $snapshot['source_revisions'];
                $state['source_hash'] = $hash;
                $state['catalogue'] = $catalogue;
                $state['products'] = $products + $state['products'];
            });
            return ['revision'=>$snapshot['revision'], 'products'=>$products];
        });
    }

    public function selectedSyncFailed(): void
    {
        if (CatalogueContract::enabled()) {
            $this->repo->transact(static function (array &$state): void { $state['source_sync_failed'] = true; });
        }
    }

    private function checkSourceRevisions(array $snapshot, array $state): void
    {
        if (!defined('BARBERLAND_POC_SUPPLIER_KEYS')) {
            return;
        }
        $revisions = $snapshot['source_revisions'] ?? null;
        if (!is_array($revisions) || count($revisions) !== count(BARBERLAND_POC_SUPPLIER_KEYS)) {
            throw new \InvalidArgumentException('Missing supplier snapshot revisions.');
        }
        foreach (BARBERLAND_POC_SUPPLIER_KEYS as $id => $key) {
            if (!is_int($revisions[$id] ?? null) || $revisions[$id] < 0) {
                throw new \InvalidArgumentException('Invalid supplier snapshot revision.');
            }
            if ($revisions[$id] < ($state['source_revisions'][$id] ?? 0)) {
                throw new \DomainException('Stale supplier snapshot revision.');
            }
        }
        if (array_sum($revisions) !== $snapshot['revision']) {
            throw new \InvalidArgumentException('Supplier snapshot revisions do not match.');
        }
    }
    public function shipments(string $ref): array
    {
        $job = $this->job($ref);
        $order = wc_get_order($job['woo_order_id'] ?? 0);
        if (!$order || $order->has_status(['cancelled', 'failed']) || $order->get_meta('_barberland_poc_reservation') !== $ref) {
            throw new \DomainException('Woo narudžba nije dostupna za pripremu paketa.');
        }
        $total = Money::parse((string) $order->get_total());
        return $this->repo->transact(static function (array &$state) use ($ref, $total) {
            return ShipmentSimulation::prepare($state['jobs'][$ref], $total);
        });
    }

    public function shipmentPdf(string $ref, int $position): string
    {
        $job = $this->job($ref);
        if ($job['status'] !== 'committed') {
            throw new \DomainException('Poništena naljepnica više se ne može preuzeti.');
        }
        $shipments = ShipmentSimulation::printable($job);
        if (!$shipments) {
            throw new \DomainException('Narudžba nema aktivnih naljepnica.');
        }
        return ShipmentSimulation::labelPdf($shipments, $position);
    }

    public function shipmentEvent(array $body): array
    {
        $ref = Protocol::reference($body['reference'] ?? null);
        $eventId = Protocol::reference($body['event_id'] ?? null);
        $suffix = $body['package'] ?? '';
        $status = $body['status'] ?? '';
        if (!is_string($suffix) || !is_string($status)) {
            throw new \InvalidArgumentException('Neispravan događaj paketa.');
        }
        $lock = OrderQueue::lock($ref, 30) ?? throw new \RuntimeException('Paket se upravo obrađuje; ponovi isti događaj.');
        try {
            return $this->repo->transact(static function (array &$state) use ($ref, $suffix, $eventId, $status) {
                if (!isset($state['jobs'][$ref])) {
                    throw new \DomainException('Unknown hub job.');
                }
                return ShipmentSimulation::track($state['jobs'][$ref], $suffix, $eventId, $status);
            });
        } finally {
            OrderQueue::unlock($lock);
        }
    }

    public function registerRemittance(array $body): array
    {
        $remittance = CodRemittance::validate($body);
        return $this->repo->transact(static function (array &$state) use ($remittance): array {
            return CodRemittance::post($state, $remittance);
        });
    }

    public function importMyGlsTracking(array $rows): array
    {
        // Jobs with a cancellation in progress are locked like single carrier events.
        $locks = [];
        try {
            foreach ($this->listing()['jobs'] as $ref => $job) {
                if (PackageCancellation::pending($job)) {
                    $locks[] = OrderQueue::lock($ref, 30) ?? throw new \RuntimeException('Otkaz paketa se upravo obrađuje; ponovi uvoz.');
                }
            }
            return $this->repo->transact(static function (array &$state) use ($rows): array {
                return MyGlsTrackingImport::apply($state, $rows);
            });
        } finally {
            array_map([OrderQueue::class, 'unlock'], $locks);
        }
    }

    public static function quote(array $catalogue, array $cart): array
    {
        $lines = [];
        foreach ($cart as $sku => $quantity) {
            $item = $catalogue[$sku] ?? null;
            if (($item['inventory_paused'] ?? false) === true) {
                throw new \DomainException('Dostupnost artikla trenutačno nije moguće potvrditi.');
            }
            if (!$item || $item['quantity'] < $quantity) {
                throw new \DomainException('Raspoloživa količina se promijenila. Osvježite košaricu.');
            }
            if (isset($item['hub_product_id'])) {
                $item['price_minor'] = SelectedCatalogue::salePrice($item);
            }
            $lines[] = array_merge($item, ['sku' => $sku, 'quantity' => $quantity]);
        }
        return Planner::quote($lines, get_option('barberland_poc_config', Fixtures::config()));
    }

    public function queue(array $b, ?\WC_Order $checkout = null):array
    {
        $ref=Protocol::reference($b['reference']??null);$cart=Protocol::cart($b['cart']??null);if(strlen($ref)>80)throw new \InvalidArgumentException('Hub reference is too long.');$hash=hash('sha256',wp_json_encode($cart));$expected=$b['expected_plan_hash']??null;if($expected!==null&&(!is_string($expected)||!preg_match('/^[a-f0-9]{64}$/D',$expected)))throw new \InvalidArgumentException('Invalid plan hash.');
        $job = $this->repo->transact(static function(array &$s)use($ref,$cart,$hash,$expected,$checkout){
            if(isset($s['jobs'][$ref])){if($s['jobs'][$ref]['hash']!==$hash || ($expected!==null && $expected!==hash('sha256',wp_json_encode($s['jobs'][$ref]['plan']))))throw new \DomainException('Cart reference conflict.');if($checkout && ($s['jobs'][$ref]['checkout_order_id'] ?? null)!==$checkout->get_id())throw new \DomainException('Ova potvrda kupnje već je poslana.');return $s['jobs'][$ref];}
            if (CatalogueContract::enabled() && !CatalogueContract::fresh($s,time())) {
                throw new \DomainException('Dobavljačka raspoloživost nije svježe potvrđena. Pokušajte kasnije.');
            }
            $plan=self::quote($s['catalogue'],$cart);$parts=[];if($expected!==null&&!hash_equals($expected,hash('sha256',wp_json_encode($plan))))throw new \DomainException('Offer changed; preview again.');
            foreach ($plan['packages'] as $package) {
                $direct = $package['mode'] === 'direct';
                $instruction = [
                    'mode' => $direct ? 'DIRECT_TO_CUSTOMER' : 'HOLD_FOR_BARBERLAND_PICKUP',
                    'cod_minor' => $direct ? $package['cod_minor'] : 0,
                ];
                if ($direct && $checkout) {
                    $address = $checkout->get_address($checkout->get_shipping_address_1() !== '' ? 'shipping' : 'billing');
                    $address['phone'] = $checkout->get_shipping_phone() ?: $checkout->get_billing_phone();
                    $instruction['delivery'] = Protocol::deliveryAddress($address);
                }
                foreach ($package['lines'] as $line) {
                    $id = $line['supplier_id'];
                    $parts[$id]['reference'] = $ref . '--' . $id;
                    $parts[$id]['cart'][$line['sku']] = $line['quantity'];
                    $parts[$id]['expected_costs'][$line['sku']] = $line['cost_minor'];
                    $parts[$id]['instruction'] = $instruction;
                }
            }
            if ($checkout && Money::parse((string) $checkout->get_total()) !== $plan['total_minor']) {
                throw new \DomainException('Ukupni iznos se promijenio. Ponovno pregledajte dostavu.');
            }
            return $s['jobs'][$ref]=['checkout_order_id'=>$checkout?->get_id(),'reference'=>$ref,'hash'=>$hash,'cart'=>$cart,'plan'=>$plan,'parts'=>$parts,'status'=>'queued','woo_order_id'=>null,'supplier_orders'=>[]];
        });
        do_action('barberland_poc_queue_job', $ref);
        return $job;
    }
    public function listing():array{return $this->repo->read()['state'];}
    public function job(string $ref):array{return $this->repo->read()['state']['jobs'][Protocol::reference($ref)]??throw new \DomainException('Unknown hub job.');}
    public function queueProgress(string $ref, callable $update): array
    {
        return $this->repo->transact(static function (array &$state) use ($ref, $update): array {
            if (!isset($state['jobs'][$ref])) {
                throw new \DomainException('Unknown hub job.');
            }
            $job = &$state['jobs'][$ref];
            $job['queue'] ??= ['attempts' => 0, 'next_at' => 0, 'error' => '', 'parts' => []];
            $update($job['queue']);
            return $job;
        });
    }

    public function event(array $b):array
    {
        $result = $this->repo->atomic(fn() => $this->applyEvent($b));
        if (($b['event'] ?? '') === 'cancelling') {
            do_action('barberland_poc_queue_job', $result['reference']);
        }
        return $result;
    }

    private function applyEvent(array $b): array
    {
        $ref=Protocol::reference($b['reference']??null);$event=$b['event']??'';
        $customerCancel = ($b['cancelled_by_customer'] ?? false) === true;
        if($event==='dispatching'||$event==='cancelling'||$event==='failed')return $this->repo->transact(static function(array &$s)use($ref,$event,$customerCancel){$j=&$s['jobs'][$ref];if(!$j)throw new \DomainException('Unknown job.');
            $allowed=['dispatching'=>['queued','dispatching'],'cancelling'=>['queued','dispatching','committed','cancelling'],'failed'=>['queued','dispatching','failed']];
            if(!in_array($j['status'],$allowed[$event],true))throw new \DomainException('Invalid job transition.');
            if ($event === 'cancelling' && ShipmentSimulation::hasHandover($j)) {
                throw new \DomainException('Predani paket traži postupak povrata.');
            }
            if ($event === 'cancelling' && $j['status'] !== 'cancelling' && isset($j['queue'])) {
                $j['queue']['attempts'] = $j['queue']['next_at'] = 0;
                $j['queue']['paused'] = false;
                $j['queue']['error'] = '';
            }
            if ($event === 'cancelling' && $customerCancel) {
                $j['cancelled_by_customer'] = true;
            }
            $j['status']=$event;return $j;});
        if($event==='complete'){
            $orders=$b['supplier_orders']??null;if(!is_array($orders))throw new \InvalidArgumentException('Supplier results required.');
            $already=false;$j=$this->repo->transact(static function(array &$s)use($ref,$orders,&$already){$j=&$s['jobs'][$ref];if(!$j)throw new \DomainException('Unknown job.');
                if(array_diff_key($j['parts'],$orders)||array_diff_key($orders,$j['parts']))throw new \DomainException('Incomplete supplier results.');
                foreach($orders as $id=>$result)if(!is_int($result)||$result<1)throw new \InvalidArgumentException('Invalid supplier order ID.');
                if($j['status']==='committed'&&$j['supplier_orders']===$orders){$already=true;return $j;}
                if ($j['status'] === 'creating' && $j['supplier_orders'] === $orders) {
                    return $j + ['recover_existing' => true];
                }
                if($j['status']!=='dispatching')throw new \DomainException('Hub requires recovery before finalization.');
                $j['status']='creating';$j['supplier_orders']=$orders;return $j;
            });
            if($already)return $j;
            if (isset($j['recover_existing'])) {
                if (empty($j['checkout_order_id'])) {
                    throw new \DomainException('Hub requires recovery before finalization.');
                }
                $order = $this->checkoutOrder($j);
                if (!$order->has_status('on-hold') || $order->get_meta('_bl_remote_supplier_orders') !== $orders
                    || $order->get_meta('_barberland_poc_plan') !== $j['plan']) {
                    throw new \DomainException('Hub requires recovery before finalization.');
                }
                return $this->commitWithPackages($ref, $order);
            }
            if (!empty($j['checkout_order_id'])) {
                $order = $this->checkoutOrder($j);
                $order->update_meta_data('_barberland_poc_plan', $j['plan']);
                $order->update_meta_data('_bl_remote_supplier_orders', $orders);
                $order->set_status('on-hold');
                $order->save();
                do_action('barberland_poc_checkout_saved', $order->get_id());
                return $this->commitWithPackages($ref, $order);
            }

            $state=$this->repo->read()['state'];$o=new \WC_Order();$o->set_status('bl-poc');$o->set_created_via('barberland-remote-poc');$o->set_currency('EUR');$o->set_payment_method('cod');$o->set_billing_first_name('POC');$o->set_billing_last_name('Remote kupac');$o->set_billing_email('remote@example.invalid');
            foreach($j['cart'] as $sku=>$qty){$p=wc_get_product($state['products'][$sku]);$item=new \WC_Order_Item_Product();$item->set_product($p);$item->set_quantity($qty);$unit=null;foreach($j['plan']['packages'] as $pkg)foreach($pkg['lines'] as $l)if($l['sku']===$sku)$unit=$l['price_minor'];if($unit===null)throw new \DomainException('Missing original quoted price.');$item->set_subtotal(Money::decimal($unit*$qty));$item->set_total($item->get_subtotal());$o->add_item($item);}
            if($j['plan']['customer_shipping_minor']){$item=new \WC_Order_Item_Shipping();$item->set_method_title('POC dostava');$item->set_total(Money::decimal($j['plan']['customer_shipping_minor']));$o->add_item($item);}
            foreach(['_barberland_poc'=>'1','_barberland_poc_role'=>'customer','_barberland_origin'=>'barberland','_barberland_poc_reservation'=>$ref,'_barberland_poc_plan'=>$j['plan'],'_bl_remote_supplier_orders'=>$orders,'_barberland_remote'=>'1']as$k=>$v)$o->update_meta_data($k,$v);
            $o->calculate_totals(false);$oid=$o->save();if(Money::parse((string)$o->get_total())!==$j['plan']['total_minor'])throw new \RuntimeException('COD total mismatch.');
            return $this->commitWithPackages($ref, $o);
        }
        if($event==='cancelled'){
            $j=$this->job($ref);if(!in_array($j['status'],['cancelling','cancelled'],true))throw new \DomainException('Cancellation not started.');
            if (!empty($j['checkout_order_id'])) {
                $this->checkoutOrder($j)->update_status('cancelled', 'Otkazan lokalni POC nalog.');
            } elseif($j['woo_order_id']){$o=wc_get_order($j['woo_order_id']);if(!$o||$o->get_meta('_barberland_poc_reservation')!==$ref)throw new \DomainException('Missing customer order.');if(!$o->has_status('cancelled'))$o->update_status('cancelled','Udaljeni lokalni POC otkaz.');}
            return $this->repo->transact(static function (array &$state) use ($ref) {
                $job = &$state['jobs'][$ref];
                $job['status'] = 'cancelled';
                foreach (array_keys($job['shipments'] ?? []) as $suffix) {
                    $job['shipments'][$suffix]['status'] = 'void';
                }
                return $job;
            });
        }
        throw new \InvalidArgumentException('Unknown event.');
    }
    private function commitWithPackages(string $ref, \WC_Order $order): array
    {
        $total = Money::parse((string) $order->get_total());
        return $this->repo->transact(static function (array &$state) use ($ref, $order, $total) {
            $job = &$state['jobs'][$ref];
            if ($job['status'] === 'committed' && $job['woo_order_id'] === $order->get_id()) {
                return $job;
            }
            if ($job['status'] !== 'creating') {
                throw new \DomainException('Status narudžbe promijenio se tijekom potvrde.');
            }
            $job['woo_order_id'] = $order->get_id();
            $job['status'] = 'committed';
            ShipmentSimulation::prepare($job, $total);
            return $job;
        });
    }

    private function checkoutOrder(array $job): \WC_Order
    {
        $order = wc_get_order($job['checkout_order_id']);
        if (!$order || $order->get_meta('_barberland_poc_reservation') !== $job['reference']
            || $order->get_payment_method() !== 'barberland_poc_cod'
            || Money::parse((string) $order->get_total()) !== $job['plan']['total_minor']) {
            throw new \DomainException('Local checkout order requires recovery.');
        }
        return $order;
    }

}
