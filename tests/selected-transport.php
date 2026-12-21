<?php
declare(strict_types=1);
require __DIR__.'/../plugins/barberland-supplier/includes/Domain.php';
require __DIR__.'/../plugins/barberland-hub/includes/LocalSupplierClient.php';
use Barberland\Poc\LocalSupplierClient;
define('BARBERLAND_POC_SELECTED_CATALOGUE',true);
define('BARBERLAND_POC_SUPPLIER_KEYS',['supplier-a'=>str_repeat('a',64),'supplier-b'=>str_repeat('b',64)]);
define('BARBERLAND_POC_SUPPLIER_ORIGINS',['supplier-a'=>'http://127.0.0.1:9951','supplier-b'=>'http://127.0.0.1:9952']);
if (LocalSupplierClient::origin('supplier-a') !== 'http://127.0.0.1:9951') throw new RuntimeException('Selected profile routes to its configured local peer');
try {LocalSupplierClient::origin('unknown');throw new RuntimeException('Unknown peer must not have a default');} catch(InvalidArgumentException $e){}
$origins=BARBERLAND_POC_SUPPLIER_ORIGINS;
$keys=BARBERLAND_POC_SUPPLIER_KEYS;
foreach ([
    [$origins, ['supplier-a'=>str_repeat('a',64)]],
    [array_replace($origins,['supplier-b'=>'https://example.invalid']),$keys],
    [array_replace($origins,['supplier-b'=>'http://127.0.0.1:65536']),$keys],
    [array_replace($origins,['supplier-b'=>$origins['supplier-a']]),$keys],
    [$origins,array_replace($keys,['supplier-b'=>$keys['supplier-a']])],
] as [$badOrigins,$badKeys]) {
    try { LocalSupplierClient::validateOrigins($badOrigins,$badKeys); throw new RuntimeException('Invalid peer profile accepted'); }
    catch (InvalidArgumentException $e) {}
}
echo json_encode(['passed'=>7,'scope'=>'selected supplier profiles']).PHP_EOL;
