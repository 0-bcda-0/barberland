<?php
declare(strict_types=1);
require __DIR__.'/../plugins/barberland-supplier/includes/Domain.php';
require __DIR__.'/../plugins/barberland-supplier/includes/Protocol.php';
use Barberland\Poc\{CatalogueContract,Protocol};

$count = 0;
function check(bool $ok, string $msg): void {
    global $count;
    if (!$ok) throw new RuntimeException($msg);
    $count++;
}
function reject(callable $fn, string $msg): void {
    try { $fn(); } catch (DomainException|InvalidArgumentException $e) { check(true,$msg); return; }
    throw new RuntimeException($msg);
}
check(class_exists(CatalogueContract::class), 'Missing catalogue contract');
$a = CatalogueContract::key('mock-a', 42);
$b = CatalogueContract::key('mock-b', 42);
check($a === 'BLITEM-mock-a-42' && $a !== $b, 'Woo IDs must be scoped to supplier');
reject(fn()=>CatalogueContract::key('mock-a',0),'Invalid Woo ID');
reject(fn()=>CatalogueContract::key('mock/a',42),'Invalid supplier ID');
reject(fn()=>Protocol::cart(['POC-A-CLIPPER'=>6]), 'Fixture limit is preserved');
define('BARBERLAND_POC_SELECTED_CATALOGUE', true);
check(Protocol::cart([$a=>2,$b=>1]) === [$a=>2,$b=>1], 'Approved dynamic identity is valid cart syntax');
$largerCart = [];
foreach (range(42, 48) as $id) {
    $largerCart[CatalogueContract::key('mock-a', $id)] = 6;
}
check(Protocol::cart($largerCart) === $largerCart, 'Selected quantities and line count may exceed fixture limits');
reject(fn()=>Protocol::cart(['random'=>1]),'Arbitrary key must be rejected');
reject(fn()=>Protocol::cart([$a=>0]),'Zero quantity rejected');
$entry = ['id'=>42,'identifier'=>'SKU1','cost_minor'=>6300,'location_id'=>'zg-a','collectable'=>true];
$selection = CatalogueContract::selection('mock-a', [$entry]);
check($selection[$a]['cost_minor'] === 6300 && $selection[$a]['supplier_id'] === 'mock-a', 'Explicit wholesale cost and supplier');
reject(fn()=>CatalogueContract::selection('mock-a', [array_diff_key($entry,['cost_minor'=>true])]),'Missing wholesale cost is not retail cost');
reject(fn()=>CatalogueContract::selection('mock-a', [$entry,$entry]),'Duplicate ID rejected');
reject(fn()=>CatalogueContract::selection('mock-a', [$entry,array_replace($entry,['id'=>43,'location_id'=>'other'])]),'One supplier order cannot carry two pickup locations');
$source = ['origin'=>'http://127.0.0.1:9448','id'=>42,'sku'=>'SKU1','ean'=>'EAN1'];
check(CatalogueContract::matches($source,'http://127.0.0.1:9448',$entry), 'Exact source matches imported article');
check(!CatalogueContract::matches($source,'http://127.0.0.1:9449',$entry), 'Wrong supplier origin rejected');
check(!CatalogueContract::matches($source,'http://127.0.0.1:9448',array_replace($entry,['identifier'=>'OTHER'])), 'Changed source identifier rejected');
check(CatalogueContract::fresh(['source_synced_at'=>1000],1060), 'Recent selected snapshot usable');
check(!CatalogueContract::fresh(['source_synced_at'=>1000],1121), 'Expired snapshot blocked');
check(!CatalogueContract::fresh(['source_synced_at'=>1000,'source_sync_failed'=>true],1001), 'Failed source verification blocks checkout');
check(!CatalogueContract::fresh([],1000) && !CatalogueContract::fresh(['source_synced_at'=>1001],1000), 'Missing or future timestamp unavailable');
echo json_encode(['passed'=>$count,'scope'=>'catalogue contract']).PHP_EOL;
