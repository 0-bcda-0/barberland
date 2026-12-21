<?php
declare(strict_types=1);
use Barberland\CatalogBridge\{Catalogue,Connection};
if (PHP_SAPI !== 'cli' || $argc !== 3 || !in_array($argv[2],['seed','import','sku'],true)) exit(1);
$site = realpath($argv[1]);
$config = file_get_contents($site.'/wp-config.php');
if (!str_contains($config,"define('BARBERLAND_LOCAL_POC', true)")
    || !str_contains($config,"define('BARBERLAND_POC_SELECTED_CATALOGUE', true)")
    || !preg_match("~define\('WP_HOME', 'http://(127\.0\.0\.1:944[789])'\)~",$config,$m)) {
    throw new RuntimeException('Use selected isolated peers only.');
}
$_SERVER['HTTP_HOST']=$m[1]; $_SERVER['REQUEST_URI']='/';
require $site.'/wp-load.php';
$key=getenv('BL_SELECTED_KEY');
if (!$key || !preg_match('/^[a-f0-9]{64}$/D',$key)) throw new RuntimeException('Missing local key.');
$c=new Connection();
if ($argv[2]==='sku') {
    $id=(int)getenv('BL_SELECTED_ID'); $sku=getenv('BL_SELECTED_SKU');
    $product=wc_get_product($id);
    if (!$product || !in_array($sku,['SEL-WAX','SEL-CHANGED'],true)) throw new RuntimeException('Invalid synthetic SKU change.');
    $product->set_sku($sku); $product->save();
    echo json_encode(['id'=>$id]),PHP_EOL;
    exit;
}
if ($argv[2]==='seed') {
    $simple=new WC_Product_Simple();
    $simple->set_name('Selected synthetic wax');
    $simple->set_sku('SEL-WAX'); $simple->set_regular_price('99.00'); $simple->set_status('publish');
    $simple->set_manage_stock(true); $simple->set_stock_quantity(8); $simple->set_backorders('no');
    $simpleId=$simple->save();
    $parent=new WC_Product_Variable();
    $parent->set_name('Selected synthetic variable'); $parent->set_status('publish'); $parent->set_sku('SEL-PARENT');
    $parentId=$parent->save();
    $var=new WC_Product_Variation();
    $var->set_parent_id($parentId); $var->set_status('publish'); $var->set_sku('SEL-VAR');
    $var->set_regular_price('88.00'); $var->set_manage_stock(true); $var->set_stock_quantity(4); $var->set_backorders('no');
    $varId=$var->save();
    $entries=[
        ['id'=>$simpleId,'identifier'=>'SEL-WAX','cost_minor'=>6300,'location_id'=>'sel-zg','collectable'=>true],
        ['id'=>$varId,'identifier'=>'SEL-VAR','cost_minor'=>4000,'location_id'=>'sel-zg','collectable'=>true],
    ];
    $selection=implode("\n",array_map(static fn($e)=>implode(';',[$e['id'],$e['identifier'],
        \Barberland\Poc\Money::decimal($e['cost_minor']),$e['location_id'],$e['collectable']?'yes':'no']),$entries));
    $lines=$simpleId.':SEL-WAX'."\n".$varId.':SEL-VAR';
    $c->save(['enabled'=>'1','key'=>$key,'items'=>$lines]);
    echo json_encode(['lines'=>$lines,'ids'=>[$simpleId,$varId],'selection'=>$selection]),PHP_EOL;
    exit;
}
$origin=getenv('BL_SELECTED_ORIGIN') ?: 'http://127.0.0.1:9448';
if (!in_array($origin,['http://127.0.0.1:9448','http://127.0.0.1:9449'],true)) throw new RuntimeException('Unexpected local origin.');
$c->save(['enabled'=>'1','key'=>$key,'origin'=>$origin,'items'=>getenv('BL_SELECTED_ITEMS')]);
$ids=(new Catalogue($c))->import();
foreach ($ids as $source=>$id) {
    $product=wc_get_product($id);
    if ($product->get_status()!=='draft') throw new RuntimeException('Import is not a draft.');
    $product->set_regular_price('90.00');
    $product->set_description('Barberland editable description');
    $product->set_status('publish');
    $product->set_catalog_visibility('visible');
    $product->save();
}
echo json_encode(['ids'=>$ids]),PHP_EOL;
