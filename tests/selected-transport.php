<?php
declare(strict_types=1);
require __DIR__.'/../plugins/barberland-supplier/includes/Domain.php';
require __DIR__.'/../plugins/barberland-supplier/includes/Protocol.php';
require __DIR__.'/../plugins/barberland-supplier/includes/StagingLink.php';
require __DIR__.'/../plugins/barberland-hub/includes/LocalSupplierClient.php';
use Barberland\Poc\LocalSupplierClient;
use Barberland\Poc\Protocol;
use Barberland\Poc\StagingLink;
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
class WP_Error {}
function is_wp_error($response): bool { return $response instanceof WP_Error; }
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
function home_url(string $path): string { return $GLOBALS['home'] . $path; }
function site_url(string $path): string { return $GLOBALS['site'] . $path; }
function is_ssl(): bool { return $GLOBALS['tls']; }
function wp_safe_remote_request(string $url, array $args): array|WP_Error {
    $base = StagingLink::SUPPLIER . '/wp-json/barberland-supplier/v1/';
    $expectedLimit = [
        $base . 'health' => 4096,
        $base . 'catalog' => 1048576,
        $base . 'pilot/reserve' => 4096,
        $base . 'pilot/commit' => 4096,
    ][$url] ?? null;
    $method = str_contains($url, '/pilot/') ? 'POST' : 'GET';
    if ($expectedLimit === null || $args['method'] !== $method
        || $args['redirection'] !== 0 || $args['sslverify'] !== true || $args['limit_response_size'] !== $expectedLimit
        || $args['headers']['X-BL-Key-Id'] !== 'hub-staging') {
        throw new LogicException('Staging did not use the bounded HTTPS transport.');
    }
    if (str_ends_with($url, '/pilot/commit')) {
        $GLOBALS['commitAttempts'][] = $args;
        if (count($GLOBALS['commitAttempts']) === 1) {
            return new WP_Error();
        }
    }
    return $GLOBALS['stagingResponse'];
}
function wp_json_encode($value, $flags = 0): string { return json_encode($value, $flags); }
function stagingRejected(callable $fn): void {
    try { $fn(); } catch (RuntimeException $error) { return; }
    throw new LogicException('An invalid staging configuration or response was accepted.');
}

$home = $site = StagingLink::HUB;
$tls = true;
$stagingResponse = ['status'=>200, 'body'=>json_encode(['role'=>'supplier', 'origin'=>StagingLink::SUPPLIER, 'mode'=>'staging-health'])];
$client = new LocalSupplierClient();
stagingRejected(fn() => $client->stagingHealth());
define('BARBERLAND_STAGING_LINK', true);
define('BARBERLAND_STAGING_LINK_KEY', ['key_id'=>'hub-staging', 'secret'=>str_repeat('h', 64)]);
if ($client->stagingHealth()['origin'] !== StagingLink::SUPPLIER) {
    throw new LogicException('Expected an authenticated staging health result.');
}
$tls = false;
stagingRejected(fn() => $client->stagingHealth());
$tls = true;
$site = 'https://other.invalid';
stagingRejected(fn() => $client->stagingHealth());
$site = $home;
$stagingResponse['status'] = 302;
stagingRejected(fn() => $client->stagingHealth());
$stagingResponse = ['status'=>200, 'body'=>'{"role":"supplier","origin":"https://other.invalid","mode":"staging-health"}'];
stagingRejected(fn() => $client->stagingHealth());
$item = ['id'=>42, 'product_id'=>42, 'supplier_id'=>StagingLink::SOURCE, 'quantity'=>3, 'cost_minor'=>7900, 'name'=>'Stage fixture'];
$catalogue = ['origin'=>StagingLink::SUPPLIER, 'source_id'=>StagingLink::SOURCE, 'items'=>['BLITEM-nishman-staging-42'=>$item]];
$stagingResponse['body'] = json_encode($catalogue, JSON_THROW_ON_ERROR);
if ($client->stagingCatalogue() !== $catalogue['items']) {
    throw new LogicException('Expected approved staging catalogue.');
}
$catalogue['source_id'] = 'another-supplier';
$stagingResponse['body'] = json_encode($catalogue, JSON_THROW_ON_ERROR);
stagingRejected(fn() => $client->stagingCatalogue());
$catalogue['source_id'] = StagingLink::SOURCE;
$catalogue['items']['BLITEM-nishman-staging-42']['id'] = 1;
$stagingResponse['body'] = json_encode($catalogue, JSON_THROW_ON_ERROR);
stagingRejected(fn() => $client->stagingCatalogue());
$reference = 'bl-stage-' . str_repeat('a', 32);
$reply = ['reference'=>$reference, 'status'=>'reserved', 'woo_order_id'=>17];
$stagingResponse['body'] = json_encode($reply, JSON_THROW_ON_ERROR);
if ($client->stagingPilot('reserve', ['reference'=>$reference]) !== $reply) {
    throw new LogicException('Expected an HTTPS reservation response.');
}
$reply['status'] = 'committed';
$stagingResponse['body'] = json_encode($reply, JSON_THROW_ON_ERROR);
$commitAttempts = [];
$commit = ['reference'=>$reference, 'cod_minor'=>3100];
if ($client->stagingPilot('commit', $commit) !== $reply || count($commitAttempts) !== 2
    || $commitAttempts[0]['body'] !== $commitAttempts[1]['body']
    || $commitAttempts[0]['headers']['X-BL-Nonce'] === $commitAttempts[1]['headers']['X-BL-Nonce']) {
    throw new LogicException('A lost commit response must retry the same reference with a fresh nonce.');
}
try {
    $client->stagingPilot('fixture-adjust', ['reference'=>$reference]);
    throw new LogicException('An unrestricted staging write route was accepted.');
} catch (InvalidArgumentException $expected) {
}
$site = $home = StagingLink::SUPPLIER;
if (!StagingLink::role('supplier') || StagingLink::role('hub')) {
    throw new LogicException('Supplier staging identity must be distinct from Hub.');
}
echo json_encode(['passed'=>26,'scope'=>'supplier profiles, key rotation and staged HTTPS transport']).PHP_EOL;
