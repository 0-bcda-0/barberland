<?php
declare(strict_types=1);
require __DIR__.'/../plugins/barberland-hub/includes/MyGlsApiTracking.php';
use Barberland\Poc\MyGlsApiTracking;
if (MyGlsApiTracking::status([['StatusCode'=>999]])[0] === 'DeliveryInProgress') throw new RuntimeException('Unknown status is not proof of handover');
$jobs=['a'=>['status'=>'committed','woo_order_id'=>99,'shipments'=>['P1'=>['status'=>'delivered','gls_parcel_number'=>'123456','client_reference'=>'BL-99-1']]]];
if (MyGlsApiTracking::watched($jobs)!==['BL-99-1'=>'123456']) throw new RuntimeException('Delivered parcel must remain observable for return');
echo json_encode(['passed'=>2,'scope'=>'tracking safety']).PHP_EOL;
