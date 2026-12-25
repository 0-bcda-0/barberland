<?php
declare(strict_types=1);
require __DIR__.'/../plugins/barberland-supplier/includes/Domain.php';
require __DIR__.'/../plugins/barberland-supplier/includes/Protocol.php';
require __DIR__.'/../plugins/barberland-hub/includes/LocalSupplierClient.php';
use Barberland\Poc\LocalSupplierClient;
use Barberland\Poc\Protocol;
define('BARBERLAND_POC_SELECTED_CATALOGUE',true);
define('BARBERLAND_POC_SUPPLIER_KEYS',[
    'supplier-a' => ['key_id' => 'current-a', 'secret' => str_repeat('a', 64)],
    'supplier-b' => str_repeat('b', 64),
]);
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
    [$origins,array_replace($keys,['supplier-b'=>$keys['supplier-a']['secret']])],
    [$origins,array_replace($keys,['supplier-a'=>['key_id'=>'invalid key', 'secret'=>str_repeat('a',64)]])],
] as [$badOrigins,$badKeys]) {
    try { LocalSupplierClient::validateOrigins($badOrigins,$badKeys); throw new RuntimeException('Invalid peer profile accepted'); }
    catch (InvalidArgumentException $e) {}
}
function wp_remote_request(string $url, array $args): array {
    if ($url !== 'http://127.0.0.1:9951/wp-json/barberland-supplier/v1/health'
        || $args['redirection'] !== 0 || $args['timeout'] !== 12 || $args['headers']['X-BL-Key-Id'] !== 'current-a') {
        throw new RuntimeException('Request did not use configured profile and bounded HTTP settings.');
    }
    $headers = $args['headers'];
    $expected = Protocol::signature('GET', '/barberland-supplier/v1/health', '', $headers['X-BL-Timestamp'],
        $headers['X-BL-Nonce'], 'current-a', str_repeat('a', 64));
    if ($headers['X-BL-Signature'] !== $expected) {
        throw new RuntimeException('Request does not carry the configured key signature.');
    }
    return ['status' => 200, 'body' => '{"role":"supplier"}'];
}
function is_wp_error($response): bool { return false; }
function wp_remote_retrieve_response_code(array $response): int { return $response['status']; }
function wp_remote_retrieve_body(array $response): string { return $response['body']; }

if ((new LocalSupplierClient())->request('GET', 'health', null, 'supplier-a') !== ['role' => 'supplier']) {
    throw new RuntimeException('Configured peer response was not returned.');
}

define('BARBERLAND_POC_INCOMING_KEYS', [
    'retiring' => ['secret' => str_repeat('r', 64), 'expires_at' => 1000],
    'current' => ['secret' => str_repeat('c', 64), 'expires_at' => null],
]);
$incoming = new ReflectionMethod(Protocol::class, 'incomingSecret');
foreach ([
    ['retiring', 999, str_repeat('r', 64)],
    ['retiring', 1000, null],
    ['current', 1000, str_repeat('c', 64)],
    ['local-peer', 999, null],
] as [$id, $time, $expected]) {
    if ($incoming->invoke(null, 'supplier', $id, $time) !== $expected) {
        throw new RuntimeException('Unexpected acceptance of a configured incoming key.');
    }
}
echo json_encode(['passed'=>13,'scope'=>'selected supplier profiles and key rotation']).PHP_EOL;
