<?php
$c=file_get_contents('/wordpress/wp-config.php');
if(!str_contains($c,"define('BARBERLAND_LOCAL_POC', true)"))throw new RuntimeException('Not local');
require '/wordpress/wp-load.php';
if(!Barberland\Poc\Protocol::role('hub'))throw new RuntimeException('Not the local Hub');
if(BARBERLAND_REMOTE_TEST_EDIT==='claim'){
 $snapshot=json_decode(file_get_contents('/reports/remote-source-snapshot.json'),true,32,JSON_THROW_ON_ERROR);
 (new Barberland\Poc\Repository('barberland_poc_hub_v2'))->transact(static function(array &$s)use($snapshot){$s['sync_claim']=hash('sha256',wp_json_encode($snapshot));$s['sync_snapshot']=$snapshot;});
 echo json_encode(['claimed'=>true]);return;
}
if(BARBERLAND_REMOTE_TEST_EDIT==='render'){
 require_once ABSPATH.'wp-admin/includes/template.php';wp_set_current_user(username_exists('barberland_poc'));$_SERVER['REQUEST_METHOD']='GET';
 ob_start();(new Barberland\Poc\RemoteAdmin())->page();$html=ob_get_clean();
 if(!str_contains($html,'Probna košarica')||!str_contains($html,'Trajni red')||!str_contains($html,'_wpnonce'))throw new RuntimeException('Remote UI missing');
 $_SERVER['REQUEST_METHOD']='POST';$_POST=['qty'=>['POC-A-WAX'=>'1','POC-B-BRUSH'=>'1']];$_REQUEST['_wpnonce']=wp_create_nonce('barberland_remote_preview');
 ob_start();(new Barberland\Poc\RemoteAdmin())->page();$html=ob_get_clean();
 if(!str_contains($html,'consolidated')||!str_contains($html,'41.00')||!str_contains($html,'4–5')||!str_contains($html,'plan_hash'))throw new RuntimeException('Delivery preview missing');
 echo json_encode(['rendered'=>true]);return;
}
$id=wc_get_product_id_by_sku('REMOTE-POC-A-CLIPPER');$p=wc_get_product($id);
if(!$p||$p->get_meta('_bl_remote_source')!=='POC-A-CLIPPER')throw new RuntimeException('Not an owned fixture');
$p->set_description('Barberland urednički opis');$p->set_regular_price(BARBERLAND_REMOTE_TEST_EDIT==='restore'?'100.00':'101.00');$p->save();
echo json_encode(['edited'=>true]);
