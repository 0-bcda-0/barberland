<?php
declare(strict_types=1);
require __DIR__.'/../plugins/barberland-hub/includes/MyGlsApiTracking.php';
use Barberland\Poc\MyGlsApiTracking;
if (MyGlsApiTracking::status([['StatusCode'=>999]])[0] === 'DeliveryInProgress') throw new RuntimeException('Unknown status is not proof of handover');
$jobs=['a'=>['status'=>'committed','woo_order_id'=>99,'shipments'=>['P1'=>['status'=>'delivered','gls_parcel_number'=>'123456','client_reference'=>'BL-99-1']]]];
if (MyGlsApiTracking::watched($jobs)!==['BL-99-1'=>'123456']) throw new RuntimeException('Delivered parcel must remain observable for return');
require __DIR__.'/../plugins/barberland-hub/includes/MyGlsTracker.php';
function get_option($key,$default=[]) { return ['client'=>12,'username'=>'test@example.invalid','password'=>'synthetic','environment'=>'production']; }
function sanitize_email($value) { return $value; }
function is_email($value) { return (bool) filter_var($value,FILTER_VALIDATE_EMAIL); }
if (\Barberland\Poc\MyGlsTracker::configured()) throw new RuntimeException('Local tracking must never enable a saved production profile');
try {
    \Barberland\Poc\MyGlsTracker::save(['client'=>12,'username'=>'test@example.invalid','password'=>'synthetic','environment'=>'production']);
    throw new RuntimeException('Local tracking must not accept production settings');
} catch (InvalidArgumentException $expected) {}
echo json_encode(['passed'=>4,'scope'=>'tracking safety']).PHP_EOL;
