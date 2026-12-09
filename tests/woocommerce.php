<?php
$config=file_get_contents('/wordpress/wp-config.php');
if (!preg_match('/define\(\s*[\'"]BARBERLAND_LOCAL_POC[\'"]\s*,\s*true\s*\)/', $config)
    || !preg_match('/define\(\s*[\'"]WP_ENVIRONMENT_TYPE[\'"]\s*,\s*[\'"]local[\'"]\s*\)/', $config)) {
    throw new RuntimeException('Refusing to bootstrap a non-local WordPress installation.');
}
require '/wordpress/wp-load.php';
if (!defined('BARBERLAND_LOCAL_POC') || !BARBERLAND_LOCAL_POC || wp_get_environment_type() !== 'local') throw new RuntimeException('Not local');
use Barberland\Poc\{Workflow,Repository,Fixtures,Money};
$output=defined('BARBERLAND_POC_TEST_OUTPUT')?BARBERLAND_POC_TEST_OUTPUT:sys_get_temp_dir();
$count=0;
function ok($value,$message) { global $count;if(!$value)throw new RuntimeException($message);$count++; }
if (!class_exists(Workflow::class)) throw new RuntimeException('POC plugins not loaded');
$id=username_exists('barberland_poc');
if(!$id) {
 $pass=wp_generate_password(32,true,true);
 $id=wp_insert_user(['user_login'=>'barberland_poc','user_pass'=>$pass,'user_email'=>'poc-admin@example.invalid','role'=>'administrator','display_name'=>'Barberland POC']);
 if(is_wp_error($id))throw new RuntimeException('Local admin failed');
 file_put_contents($output.'/local-credentials.json',json_encode(['username'=>'barberland_poc','password'=>$pass]));
}
wp_set_current_user($id);
$w=new Workflow();$catalogue=$w->seed();
ok(count($catalogue)===5,'Five products');
$again=$w->seed();ok($again===$catalogue,'Seed is idempotent');
foreach($catalogue as $sku=>$pid){$p=wc_get_product($pid);ok($p->get_status()==='private' && !$p->is_purchasable() && $p->get_image_id()>0,'Private fixture with image');}
$state=(new Repository())->read()['state'];
$baseline=array_map(fn($v)=>$v['quantity'],$state['catalogue']);
$scenarios=['direct'=>['POC-A-CLIPPER'=>1],'multi_direct'=>['POC-A-CLIPPER'=>1,'POC-B-CLIPPER'=>1],'consolidated'=>['POC-A-WAX'=>1,'POC-B-BRUSH'=>1],'hybrid'=>['POC-A-WAX'=>1,'POC-B-BRUSH'=>1,'POC-C-DRYER'=>1]];
$results=[];
foreach($scenarios as $mode=>$cart){
 $ref='integration-'.$mode.'-'.substr(wp_generate_uuid4(),0,8);
 $r=$w->create($cart,$ref);
 ok($r['plan']['mode']===$mode,'Route '.$mode);
 $order=wc_get_order($r['woo_order_id']);
 ok($order && $order->has_status('bl-poc') && $order->get_meta('_barberland_origin')==='barberland','POC order role/status');
 ok(Money::parse((string)$order->get_total())===$r['plan']['total_minor'],'Woo total matches COD');
 ok(count($order->get_items())===count($cart),'Woo lines');
 foreach($r['supplier_order_ids'] as $supplier=>$cid){
  $child=wc_get_order($cid);$i=$child->get_meta('_barberland_poc_instruction');
  ok($child->get_parent_id()===$order->get_id(),'Child link');
  ok($i['mode']===($mode==='consolidated'||($mode==='hybrid'&&$supplier!=='mock-c')?'HOLD_FOR_BARBERLAND_PICKUP':'DIRECT_TO_CUSTOMER'),'Supplier instruction');
  if($i['mode']==='HOLD_FOR_BARBERLAND_PICKUP')ok($i['cod_minor']===0,'Hold has no customer COD');
 }
 $retry=$w->create($cart,$ref);
 ok($retry['woo_order_id']===$r['woo_order_id'] && $retry['supplier_order_ids']===$r['supplier_order_ids'],'Repeat same Woo IDs');
 $w->cancel($order->get_id());$w->cancel($order->get_id());
 ok(wc_get_order($order->get_id())->has_status('cancelled'),'Woo cancelled');
 foreach($r['supplier_order_ids'] as $cid)ok(wc_get_order($cid)->has_status('cancelled'),'Supplier cancelled');
 $results[$mode]=['customer_order_id'=>$order->get_id(),'supplier_orders'=>count($r['supplier_order_ids']),'cod_minor'=>$r['plan']['total_minor']];
}
$repository=new Repository();$conflictOnce=false;$conflictReference='cas-conflict-'.substr(wp_generate_uuid4(),0,8);
$repository->transact(function(array &$working) use ($repository,&$conflictOnce,$conflictReference) {
 if(!$conflictOnce){$conflictOnce=true;$repository->transact(function(array &$other){$other['catalogue']['POC-A-CLIPPER']['quantity']--;});}
 return Barberland\Poc\SupplierEngine::reserve($working,$conflictReference,['POC-A-CLIPPER'=>5],Fixtures::config(),time());
});
ok($repository->read()['state']['catalogue']['POC-A-CLIPPER']['quantity']===$baseline['POC-A-CLIPPER']-6,'CAS retry preserves intervening sale');
$repository->transact(function(array &$working) use($conflictReference){return Barberland\Poc\SupplierEngine::cancel($working,$conflictReference);});
ok($repository->read()['state']['catalogue']['POC-A-CLIPPER']['quantity']===$baseline['POC-A-CLIPPER']-1,'CAS cancellation preserves intervening sale');
$repository->transact(function(array &$working){$working['catalogue']['POC-A-CLIPPER']['quantity']++;});
$after=(new Repository())->read()['state'];
ok(array_map(fn($v)=>$v['quantity'],$after['catalogue'])===$baseline,'All simulated quantities restored');
ok(is_wp_error(wp_remote_get('https://supplier.example.invalid')),'External HTTP blocked');
ok(wp_remote_get('https://supplier.example.invalid')->get_error_code()==='barberland_poc_offline','HTTP blocked before network');
ok(wp_mail('nobody@example.invalid','POC','Must not leave')===false,'Mail blocked');
$foreign=new WC_Order();$foreign->set_created_via('barberland-poc-negative-test');$foreignId=$foreign->save();
try {(new Workflow())->cancel($foreignId);throw new RuntimeException('Foreign order cancellation accepted');} catch(DomainException $e){ok(true,'Unmarked order cancellation rejected');}
ok(wc_get_order($foreignId)->has_status('pending'),'Unmarked order left unchanged');$foreign->delete(true);
$foreignHome=static fn()=> 'https://production.example.invalid/';add_filter('home_url',$foreignHome,PHP_INT_MAX);
ok(!Barberland\Poc\local_only(),'Non-local URL guard');
try{new Workflow();throw new LogicException('Non-local workflow accepted');}catch(RuntimeException $e){ok(true,'Non-local workflow refused');}
remove_filter('home_url',$foreignHome,PHP_INT_MAX);
require_once ABSPATH.'wp-admin/includes/template.php';
ob_start();(new Barberland\Poc\Admin())->page();$html=ob_get_clean();ok(str_contains($html,'LOKALNA SIMULACIJA')&&str_contains($html,'Testna kupnja'),'Admin page rendered');
file_put_contents($output.'/admin-preview.html',$html);
$report=['passed'=>$count,'wp'=>$wp_version,'woo'=>WC_VERSION,'php'=>PHP_VERSION,'database_adapter'=>get_class($wpdb),'order_datastore'=>wc_get_order($results['direct']['customer_order_id'])->get_data_store()->get_current_class_name(),'scenarios'=>$results,'http_blocked'=>true,'mail_blocked'=>true];
file_put_contents($output.'/integration-report.json',json_encode($report,JSON_PRETTY_PRINT));
echo json_encode($report),PHP_EOL;
