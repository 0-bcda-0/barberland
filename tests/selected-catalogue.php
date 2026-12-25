<?php
declare(strict_types=1);
// Boundary doubles model Woo CRUD calls; real Woo concurrency still requires native E2E.
require __DIR__.'/../plugins/barberland-supplier/includes/Domain.php';
require __DIR__.'/../plugins/barberland-supplier/includes/StagingLink.php';
use Barberland\Poc\{CatalogueContract,SelectedCatalogue};
use Barberland\Poc\StagingLink;
class WC_Product {
    public function __construct(public int $id, public string $sku, public string $type='simple', public int $parent=0,
        public string $status='publish', public int $stock=8, public bool $managed=true, public bool $backorders=false,
        public string $price='100.00', public array $meta=[]) {}
    function get_id(){return $this->id;} function get_sku(){return $this->sku;} function get_type(){return $this->type;}
    function get_parent_id(){return $this->parent;} function get_status(){return $this->status;} function managing_stock(){return $this->managed;}
    function backorders_allowed(){return $this->backorders;} function get_stock_quantity(){return $this->stock;}
    function get_stock_managed_by_id(){return $this->parent ?: $this->id;} function is_in_stock(){return $this->stock>0;}
    function get_name(){return 'Test product';} function get_price(){return $this->price;}
    function get_catalog_visibility(){return 'visible';} function get_global_unique_id(){return 'EAN1';}
    function get_meta($k){return $this->meta[$k]??'';} function update_meta_data($k,$v){$this->meta[$k]=$v;}
    function set_manage_stock($v){$this->managed=$v;} function set_backorders($v){$this->backorders=$v==='yes';}
    function set_stock_quantity($q){$this->stock=$q;} function set_stock_status($v){} function save(){return $this->id;}
}
function wc_get_product($id){return $GLOBALS['products'][$id]??null;}
function wc_get_held_stock_quantity($product){return 2;}
function get_woocommerce_currency(){return 'EUR';}
function get_option($name, $default){return $GLOBALS['options'][$name] ?? $default;}
function get_posts($args){return $GLOBALS['matches'];}
function check($ok,$msg){global $count;if(!$ok)throw new RuntimeException($msg);$count++;}
function reject($fn,$msg){try{$fn();}catch(DomainException|InvalidArgumentException $e){check(true,$msg);return;}throw new RuntimeException($msg);}
$count=0;
check(class_exists(SelectedCatalogue::class),'Missing selected catalogue boundary');
$entry=CatalogueContract::selection('mock-a',[['id'=>42,'identifier'=>'SKU1','cost_minor'=>6300,'location_id'=>'zg-a','collectable'=>true]])['BLITEM-mock-a-42'];
$origin='http://127.0.0.1:9448';
$products=[42=>new WC_Product(42,'SKU1','variation',41),41=>new WC_Product(41,'PARENT','variable'),90=>new WC_Product(90,'SKU1',status:'draft',price:'89.00',meta:['_bl_catalog_source'=>['origin'=>$origin,'id'=>42,'sku'=>'SKU1','ean'=>'EAN1']])];
$matches=[90];
$item=SelectedCatalogue::snapshot($entry);
check($item['quantity']===6 && $item['cost_minor']===6300 && $item['product_id']===42,'Source variation stock subtracts held quantity; configured wholesale cents');
$bound=SelectedCatalogue::bind($origin,$item);
check($bound['hub_product_id']===90 && $bound['price_minor']===8900 && $products[90]->get_status()==='draft','Binds existing Woo draft without publishing or overriding price');
check($products[90]->stock===6 && $products[90]->get_meta('_bl_remote_source')==='BLITEM-mock-a-42','Mirrors stock and identity');
$matches=[90,91];reject(fn()=>SelectedCatalogue::bind($origin,$item),'Duplicate imported target rejected');
$matches=[90];$products[90]->meta['_bl_catalog_source']['origin']='http://127.0.0.1:9449';reject(fn()=>SelectedCatalogue::bind($origin,$item),'Cross-origin match rejected');
$products[42]->sku='OTHER';reject(fn()=>SelectedCatalogue::snapshot($entry),'Changed SKU blocks reservation');
$products[42]->sku='SKU1';$products[42]->backorders=true;reject(fn()=>SelectedCatalogue::snapshot($entry),'Backorder item rejected');
$products[42]->backorders = false;
$options = ['barberland_poc_selected_items'=>[$entry]];
check(StagingLink::catalogue()['items'] === [], 'Hosting does not export the local workbook selection');
$options[StagingLink::CATALOGUE_OPTION] = [$entry];
$staging = StagingLink::catalogue();
check($staging['source_id'] === StagingLink::SOURCE && count($staging['items']) === 1
    && $staging['items']['BLITEM-nishman-staging-42']['quantity'] === 6, 'Hosting exports only the explicitly selected Woo item');
echo json_encode(['passed'=>$count,'scope'=>'selected Woo catalogue boundary']).PHP_EOL;
