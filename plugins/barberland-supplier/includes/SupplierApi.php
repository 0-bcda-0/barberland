<?php
declare(strict_types=1);
namespace Barberland\Poc;

final class SupplierApi
{
    private Repository $repo;
    public function __construct()
    {
        $this->repo=new Repository('barberland_poc_supplier_v2');
        $this->repo->install(['catalogue'=>Fixtures::catalogue(),'reservations'=>[],'adjustments'=>[]]);
    }
    private function products():array
    {
        $ids=[];
        foreach(Fixtures::catalogue() as $sku=>$source){
            $id=wc_get_product_id_by_sku('SOURCE-'.$sku);
            if($id){$p=wc_get_product($id);if($p->get_meta('_bl_supplier_fixture')!==$sku)throw new \DomainException('Source SKU collision.');$ids[$sku]=$id;continue;}
            $p=new \WC_Product_Simple();$p->set_name($source['name']);$p->set_sku('SOURCE-'.$sku);$p->set_status('private');$p->set_catalog_visibility('hidden');$p->set_manage_stock(false);$p->set_regular_price(Money::decimal($source['price_minor']));$p->set_description('Lokalni dobavljački POC artikl.');$p->update_meta_data('_bl_supplier_fixture',$sku);
            $uploads=wp_upload_dir();if($uploads['error'])throw new \RuntimeException('Upload unavailable.');$dir=$uploads['basedir'].'/supplier-poc';wp_mkdir_p($dir);$file=$dir.'/'.strtolower($sku).'.png';
            if(!copy(dirname(__DIR__).'/fixtures/'.strtolower($sku).'.png',$file))throw new \RuntimeException('Image copy failed.');
            $aid=wp_insert_attachment(['post_mime_type'=>'image/png','post_title'=>$sku,'post_status'=>'inherit'],$file,0,true);if(is_wp_error($aid))throw new \RuntimeException('Image insert failed.');update_attached_file($aid,$file);wp_update_attachment_metadata($aid,['width'=>640,'height'=>480,'file'=>'supplier-poc/'.basename($file),'sizes'=>[]]);$p->set_image_id($aid);$ids[$sku]=$p->save();
        }
        return $ids;
    }
    public function register(): void
    {
        Protocol::route('barberland-supplier/v1','/health','GET',static fn()=>['role'=>'supplier','wp'=>$GLOBALS['wp_version'],'woo'=>WC_VERSION,'php'=>PHP_VERSION,'hub_loaded'=>class_exists(Workflow::class)]);
        Protocol::route('barberland-supplier/v1','/catalog','GET',fn()=> $this->catalog());
        Protocol::route('barberland-supplier/v1','/reserve','POST',fn($b)=>$this->reserve($b));
        Protocol::route('barberland-supplier/v1','/reservation/(?P<reference>[a-zA-Z0-9_-]+)','GET',fn($b,$r)=>$this->find($r['reference']));
        Protocol::route('barberland-supplier/v1','/commit','POST',fn($b)=>$this->commit($b));
        Protocol::route('barberland-supplier/v1','/cancel','POST',fn($b)=>$this->cancel($b));
        Protocol::route('barberland-supplier/v1','/fixture-adjust','POST',fn($b)=>$this->adjust($b));
    }
    private static function expire(array &$s): void
    {
        foreach($s['reservations'] as &$r) if($r['status']==='reserved' && $r['expires_at']<=time()) {
            foreach($r['cart'] as $sku=>$qty)$s['catalogue'][$sku]['quantity']+=$qty;
            $r['status']='expired';
        }
    }
    public function catalog(): array
    {
        $this->repo->transact(static function(array &$s){self::expire($s);});
        $record=$this->repo->read();$items=[];
        foreach($record['state']['catalogue'] as $sku=>$item){
            $items[$sku]=$item+['sku'=>$sku,'source_id'=>$sku,'description'=>'Izmišljeni dobavljački artikl — lokalni transportni POC.','image_base64'=>base64_encode(file_get_contents(dirname(__DIR__).'/fixtures/'.strtolower($sku).'.png'))];
        }
        return ['source_id'=>'local-supplier','revision'=>$record['revision'],'items'=>$items];
    }
    public function find(string $ref): array
    {
        $ref=Protocol::reference($ref);
        $this->repo->transact(static function(array &$s){self::expire($s);});
        return $this->repo->read()['state']['reservations'][$ref]??throw new \DomainException('Unknown reservation.');
    }
    public function reserve(array $b): array
    {
        $ref=Protocol::reference($b['reference']??null);$cart=Protocol::cart($b['cart']??null);
        $expected=$b['expected_costs']??[];if(!is_array($expected))throw new \InvalidArgumentException('Expected costs must be an object.');ksort($expected);$hash=hash('sha256',wp_json_encode([$cart,$expected]));
        return $this->repo->transact(static function(array &$s)use($ref,$cart,$expected,$hash){
            self::expire($s);
            if(isset($s['reservations'][$ref])){
                $r=$s['reservations'][$ref];
                if($r['hash']!==$hash||in_array($r['status'],['expired','cancelled'],true))throw new \DomainException('Reference conflict or inactive reservation.');
                return $r;
            }
            $supplier=null;$lines=[];
            foreach($cart as $sku=>$qty){
                $i=$s['catalogue'][$sku];
                if($supplier!==null&&$supplier!==$i['supplier_id'])throw new \InvalidArgumentException('One supplier per reservation.');
                $supplier=$i['supplier_id'];
                if(($expected[$sku]??null)!==$i['cost_minor'])throw new \DomainException('Purchase price changed.');
                if($i['quantity']<$qty)throw new \DomainException('Insufficient supplier inventory.');
                $lines[$sku]=$i;
            }
            foreach($cart as $sku=>$qty)$s['catalogue'][$sku]['quantity']-=$qty;
            return $s['reservations'][$ref]=['reference'=>$ref,'hash'=>$hash,'cart'=>$cart,'lines'=>$lines,'supplier_id'=>$supplier,'status'=>'reserved','expires_at'=>time()+300,'woo_order_id'=>null,'instruction'=>null];
        });
    }
    public function commit(array $b): array
    {
        $ref=Protocol::reference($b['reference']??null);$instruction=$b['instruction']??[];
        if(!is_array($instruction)||!in_array($instruction['mode']??'', ['DIRECT_TO_CUSTOMER','HOLD_FOR_BARBERLAND_PICKUP'],true)||!is_int($instruction['cod_minor']??null)||$instruction['cod_minor']<0||($instruction['mode']==='HOLD_FOR_BARBERLAND_PICKUP'&&$instruction['cod_minor']!==0))throw new \InvalidArgumentException('Invalid shipping instruction.');
        $instruction=['mode'=>$instruction['mode'],'cod_minor'=>$instruction['cod_minor'],'collection_owner'=>'HOGAR_POC'];
        $already=false;
        $r=$this->repo->transact(static function(array &$s)use($ref,$instruction,&$already){
            self::expire($s);$r=&$s['reservations'][$ref];
            if(!$r)throw new \DomainException('Unknown reservation.');
            if($r['status']==='committed'&&$r['instruction']===$instruction){$already=true;return $r;}
            if($r['status']!=='reserved')throw new \DomainException('Reservation unavailable; recover existing reference.');
            $r['status']='creating';$r['instruction']=$instruction;return $r;
        });
        if($already)return $r;
        // Durable claim before Woo save: a crash blocks duplicates, requiring explicit recovery.
        $ids=$this->products();$order=new \WC_Order();
        $order->set_created_via('barberland-remote-poc');$order->set_status('bl-poc');$order->set_currency('EUR');$order->set_payment_method('cod');
        $order->set_billing_company('Hogar — lokalni POC');
        foreach($r['cart'] as $sku=>$qty){$item=new \WC_Order_Item_Product();$item->set_product(wc_get_product($ids[$sku]));$item->set_quantity($qty);$item->set_subtotal(Money::decimal($r['lines'][$sku]['cost_minor']*$qty));$item->set_total($item->get_subtotal());$order->add_item($item);}
        foreach(['_barberland_poc'=>'1','_barberland_origin'=>'barberland','_barberland_poc_role'=>'supplier','_barberland_poc_reservation'=>$ref,'_barberland_poc_supplier'=>$r['supplier_id'],'_barberland_poc_instruction'=>$instruction,'_barberland_remote'=>'1'] as $k=>$v)$order->update_meta_data($k,$v);
        $order->calculate_totals(false);$id=$order->save();
        return $this->repo->transact(static function(array &$s)use($ref,$id){$s['reservations'][$ref]['status']='committed';$s['reservations'][$ref]['woo_order_id']=$id;return $s['reservations'][$ref];});
    }
    public function cancel(array $b): array
    {
        $ref=Protocol::reference($b['reference']??null);$old=$this->find($ref);
        if($old['status']==='creating')throw new \DomainException('Creation recovery required.');
        $r=$this->repo->transact(static function(array &$s)use($ref){$r=&$s['reservations'][$ref];
            if(in_array($r['status'],['cancelled','expired'],true))return $r;
            if(!in_array($r['status'],['reserved','committed'],true))throw new \DomainException('Cannot cancel.');
            foreach($r['cart'] as $sku=>$qty)$s['catalogue'][$sku]['quantity']+=$qty;
            $r['status']='cancelled';return $r;
        });
        if($r['woo_order_id']){$o=wc_get_order($r['woo_order_id']);if(!$o||$o->get_meta('_barberland_poc_reservation')!==$ref)throw new \DomainException('Missing supplier order.');if(!$o->has_status('cancelled'))$o->update_status('cancelled','Lokalni udaljeni POC otkaz.');}
        return $r;
    }
    private function adjust(array $b): array
    {
        $ref=Protocol::reference($b['reference']??null);$sku=$b['sku']??'';$delta=$b['delta']??null;
        if(!isset(Fixtures::catalogue()[$sku])||!is_int($delta)||abs($delta)>100)throw new \InvalidArgumentException('Invalid fixture adjustment.');
        return $this->repo->transact(static function(array &$s)use($ref,$sku,$delta){
            if(isset($s['adjustments'][$ref])){if($s['adjustments'][$ref]!==[$sku,$delta])throw new \DomainException('Adjustment conflict.');return ['quantity'=>$s['catalogue'][$sku]['quantity']];}
            if($s['catalogue'][$sku]['quantity']+$delta<0)throw new \DomainException('Negative fixture stock.');
            $s['catalogue'][$sku]['quantity']+=$delta;$s['adjustments'][$ref]=[$sku,$delta];return ['quantity'=>$s['catalogue'][$sku]['quantity']];
        });
    }
}
