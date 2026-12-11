<?php
declare(strict_types=1);

require __DIR__ . '/../plugins/barberland-supplier/includes/Domain.php';
require __DIR__ . '/../plugins/barberland-supplier/includes/Protocol.php';
require __DIR__ . '/../plugins/barberland-hub/includes/CodRemittance.php';
require __DIR__ . '/../plugins/barberland-hub/includes/MyGlsSearchExport.php';
require __DIR__ . '/../plugins/barberland-hub/includes/MyGlsTrackingImport.php';
require __DIR__ . '/../plugins/barberland-hub/includes/ShipmentSimulation.php';

use Barberland\Poc\{CodRemittance, Money, Fixtures, MyGlsSearchExport, MyGlsTrackingImport, Planner, ShipmentSimulation, SupplierEngine};

$count = 0;
function verify(bool $condition, string $message): void {
    global $count;
    if (!$condition) throw new RuntimeException($message);
    $count++;
}
function rejects(callable $fn, string $message): void {
    try { $fn(); } catch (DomainException | InvalidArgumentException $e) { verify(true, $message); return; }
    throw new RuntimeException($message);
}

verify(Money::parse('7,00') === 700 && Money::parse('0.01') === 1, 'Exact cents');
verify(Money::decimal(-101) === '-1.01', 'Negative correction format');
rejects(fn() => Money::parse('7.001'), 'Reject fractional cent');
rejects(fn() => Money::parse('1e3'), 'Reject exponent notation');
verify(Money::standardCommission(10000) === 4286, 'Nishman reference formula, not 30%');
$shares = Money::shares(3586, 500);
verify($shares['ivan_minor'] === 1793 && $shares['jan_after_fee_minor'] === 1293, 'Only Jan pays Hogar fee after split');
verify(Money::shares(501, 500, 'jan')['jan_after_fee_minor'] === -249, 'Outstanding Jan balance is visible');
foreach (['ivan', 'jan'] as $owner) {
    $v = Money::shares(501, 0, $owner);
    verify($v['ivan_minor'] + $v['jan_before_fee_minor'] === 501, 'Odd cent reconciles');
}

$config = Fixtures::config();
foreach ([3999 => 700, 4000 => 700, 4001 => 0] as $goods => $shipping) {
    $line = array_merge(Fixtures::catalogue()['POC-A-CLIPPER'], ['sku' => 'boundary', 'quantity' => 1, 'price_minor' => $goods, 'cost_minor' => 2800]);
    $p = Planner::quote([$line], $config);
    verify($p['customer_shipping_minor'] === $shipping, 'Exact free-shipping boundary ' . $goods);
}

$scenarios = [
    'direct' => ['POC-A-CLIPPER' => 1],
    'multi_direct' => ['POC-A-CLIPPER' => 1, 'POC-B-CLIPPER' => 1],
    'consolidated' => ['POC-A-WAX' => 1, 'POC-B-BRUSH' => 1],
    'hybrid' => ['POC-A-WAX' => 1, 'POC-B-BRUSH' => 1, 'POC-C-DRYER' => 1],
];
foreach ($scenarios as $mode => $cart) {
    $state = Fixtures::state();
    $r = SupplierEngine::reserve($state, 'test-' . $mode, $cart, $config, 1000);
    verify($r['plan']['mode'] === $mode, 'Routing ' . $mode);
    verify(array_sum(array_column($r['plan']['packages'], 'cod_minor')) === $r['plan']['total_minor'], 'COD reconciles ' . $mode);
    verify($r['plan']['contribution_minor'] >= $r['plan']['minimum_minor'], 'Minimum contribution ' . $mode);
    if ($mode === 'hybrid') {
        verify($r['plan']['packages'][0]['delivery_business_days'] !== $r['plan']['packages'][1]['delivery_business_days'], 'Hybrid has separate delivery estimates');
    }
}

$state = Fixtures::state();
$r = SupplierEngine::reserve($state, 'dedup-001', ['POC-A-CLIPPER' => 1], $config, 1000);
SupplierEngine::reserve($state, 'dedup-001', ['POC-A-CLIPPER' => 1], array_merge($config, ['shipping_minor' => 900]), 1001);
verify($state['catalogue']['POC-A-CLIPPER']['quantity'] === 99, 'Reserve retry does not deduct twice');
verify($state['reservations']['dedup-001']['plan']['config_snapshot']['shipping_minor'] === 700, 'History keeps original tariff');
rejects(function () use (&$state, $config) { SupplierEngine::reserve($state, 'dedup-001', ['POC-A-CLIPPER' => 2], $config, 1001); }, 'Changed cart cannot reuse key');
SupplierEngine::claim($state, 'dedup-001', 1002);
rejects(function () use (&$state) { SupplierEngine::claim($state, 'dedup-001', 1003); }, 'Only one Woo creation claim');
SupplierEngine::commit($state, 'dedup-001', 11, ['mock-a' => 12]);
SupplierEngine::commit($state, 'dedup-001', 11, ['mock-a' => 12]);
verify($state['catalogue']['POC-A-CLIPPER']['quantity'] === 99, 'Commit retry does not deduct stock');
rejects(function () use (&$state) { SupplierEngine::commit($state, 'dedup-001', 99, ['mock-a' => 12]); }, 'Changed commit rejected');
SupplierEngine::cancel($state, 'dedup-001');
SupplierEngine::cancel($state, 'dedup-001');
verify($state['catalogue']['POC-A-CLIPPER']['quantity'] === 100, 'Cancel retry restores only once');

$state = Fixtures::state();
SupplierEngine::reserve($state, 'delta-001', ['POC-A-CLIPPER' => 5], $config, 1000);
$state['catalogue']['POC-A-CLIPPER']['quantity']--;
SupplierEngine::cancel($state, 'delta-001');
verify($state['catalogue']['POC-A-CLIPPER']['quantity'] === 99, '100 - 5 test - 1 sale + 5 = 99');

$state = Fixtures::state();
$state['catalogue']['POC-A-CLIPPER']['quantity'] = 1;
SupplierEngine::reserve($state, 'last-001', ['POC-A-CLIPPER' => 1], $config, 1000);
rejects(function () use (&$state, $config) { SupplierEngine::reserve($state, 'last-002', ['POC-A-CLIPPER' => 1], $config, 1001); }, 'Last item cannot be reserved twice');
SupplierEngine::expire($state, 1300);
SupplierEngine::expire($state, 1301);
verify($state['catalogue']['POC-A-CLIPPER']['quantity'] === 1, 'Expired reservation releases once');
rejects(function () use (&$state) { SupplierEngine::claim($state, 'last-001', 1301); }, 'Expired claim rejected');
$snapshot = $state;
rejects(function () use (&$state) { SupplierEngine::claim($state, 'unknown', 1302); }, 'Unknown claim rejected');
verify($state === $snapshot, 'Unknown operation does not corrupt state');

$state = Fixtures::state();
$snapshot = $state;
rejects(function () use (&$state, $config) { SupplierEngine::reserve($state, 'loss-001', ['POC-A-WAX' => 1, 'POC-B-BRUSH' => 1], array_merge($config, ['minimum_minor' => 99999]), 1000); }, 'Unprofitable basket rejected before reservation');
verify($state === $snapshot, 'Rejected plan leaves stock intact');
rejects(function () use (&$state, $config) { SupplierEngine::reserve($state, 'qty-0001', ['POC-A-CLIPPER' => 1.5], $config, 1000); }, 'Fractional quantity rejected');

$header = 'parcel_number,gross_minor,fee_minor,net_minor';
$csv = CodRemittance::readCsv($header . "\r\nTEST-BL-12-P1,5100,50,5050\r\n");
verify($csv === [['parcel_number' => 'TEST-BL-12-P1', 'gross_minor' => 5100, 'fee_minor' => 50, 'net_minor' => 5050]], 'CSV normalizes cents and Windows line endings');
rejects(fn () => CodRemittance::readCsv($header . "\nTEST-BL-12-P1,51.00,50,5050"), 'CSV rejects decimal strings');
rejects(fn () => CodRemittance::readCsv($header . "\nTEST-BL-12-P1,5100,50"), 'CSV rejects missing columns');
$deposit = ['reference' => 'deposit-001', 'received_on' => '2026-12-10', 'net_minor' => 5050, 'entries' => $csv];
rejects(fn () => CodRemittance::validate(array_replace($deposit, ['received_on' => '2026-02-31'])), 'Invalid calendar date refused');
rejects(fn () => CodRemittance::validate(array_replace($deposit, ['entries' => [$csv[0], $csv[0]]])), 'Cannot report a parcel twice inside one deposit');

$glsHeader = 'Broj paketa;Status;Ime primatelja;Datum isporuke;Iznos pouzeća;Valuta pouzeća;Referenca pouzeća;Referenca klijenta;Ime pošiljatelja;';
$parcelA = '0000004210;Delivered;"Izmišljeni kupac";12/10/2026 12:07:10 PM;"78,00";EUR;;bl-2045-1;Hogar d.o.o.;';
$parcelB = '0000004320;BeforeDelivery;"Drugi kupac"; ;"27,00";EUR; ; ;Barberlan;';
$parcelC = '0000004430;DeliveryInProgress;"Treći kupac"; ;"24,00";EUR;BL-2045-2; ;Hogar d.o.o.;';
$export = implode("\r\n", [$glsHeader, $parcelA, $parcelB, $parcelC, $parcelA]);
$preview = MyGlsSearchExport::preview("\xEF\xBB\xBF" . $export);
verify($preview['scanned'] === 4 && $preview['duplicates'] === 1 && count($preview['rows']) === 1, 'Only the client reference matches, regardless of sender and COD reference');
verify($preview['delivered'] === 1 && $preview['reported_cod_minor'] === ['EUR' => 7800], 'GLS file reports declared COD in cents and delivery count');
verify($preview['rows'][0]['number'] === '0000004210' && $preview['rows'][0]['client_reference'] === 'BL-2045-1',
    'GLS numbers retain leading zeroes and client references are normalized');
verify(!str_contains(json_encode($preview, JSON_UNESCAPED_UNICODE), 'kupac')
    && !isset($preview['rows'][0]['remittance']), 'GLS preview contains neither the recipient nor a remittance record');
verify(MyGlsSearchExport::preview(str_replace('Ime pošiljatelja', 'Drugi stupac', $export)) === $preview, 'Sender column is irrelevant');
rejects(fn () => MyGlsSearchExport::preview($export . "\r\n" . str_replace('78,00', '77,00', $parcelA)), 'GLS preview refuses conflicting duplicate data');
rejects(fn () => MyGlsSearchExport::preview($export . "\r\n" . str_replace('0000004210', '0000004280', $parcelA)), 'One client reference cannot identify two GLS parcels');
rejects(fn () => MyGlsSearchExport::preview(str_replace('Referenca klijenta', 'Pošiljatelj', $export)), 'The client reference column is required');
if (function_exists('iconv') || function_exists('mb_convert_encoding')) {
    $windows = function_exists('iconv') ? iconv('UTF-8', 'Windows-1250', $export) : mb_convert_encoding($export, 'Windows-1250', 'UTF-8');
    verify(MyGlsSearchExport::preview($windows) === $preview, 'Windows-1250 reproduces the UTF-8 preview');
}

verify(ShipmentSimulation::clientReference(2045, 'P1') === 'BL-2045-1', 'Reference identifies an order and parcel');
verify(strlen(ShipmentSimulation::clientReference(123456789012345, 'P1')) === 20, 'The reference can use all twenty characters');
rejects(fn () => ShipmentSimulation::clientReference(1234567890123456, 'P1'), 'Long references fail without truncation');
$row = $preview['rows'][0];
$state = ['jobs' => ['a' => [
    'status' => 'committed', 'woo_order_id' => 2045, 'shipments' => ['P1' => [
        'number' => 'TEST-BL-2045-P1', 'status' => 'prepared', 'cod_minor' => 7800, 'events' => ['prepared' => 'prepared'],
    ]],
]]];
$original = $state;
$part = static fn (array $state): array => $state['jobs']['a']['shipments']['P1'];
$summary = MyGlsTrackingImport::apply($state, [$row, array_replace($row, ['client_reference' => 'BL-999-1', 'number' => '0012'])]);
verify($summary === ['linked' => 1, 'updated' => 1, 'unmatched' => 1, 'unmapped' => 0], 'Existing parcels are paired by exact reference and unknown references are counted');
verify($part($state)['status'] === 'delivered' && $part($state)['gls_parcel_number'] === '0000004210'
    && !isset($part($state)['remittance']), 'Carrier tracking links a legacy shipment directly to delivery without posting money');
$linked = $state;
verify(MyGlsTrackingImport::apply($state, [$row])['updated'] === 0 && $linked === $state, 'Repeated import is idempotent');
verify(MyGlsTrackingImport::apply($state, [array_replace($row, ['status' => 'DeliveryInProgress'])])['updated'] === 0, 'A stale export cannot regress a delivery');
verify(MyGlsTrackingImport::apply($state, [array_replace($row, ['status' => 'UnverifiedStatus'])])['unmapped'] === 1
    && $linked === $state, 'An unknown carrier status leaves fulfillment unchanged');
rejects(fn () => MyGlsTrackingImport::apply($state, [array_replace($row, ['number' => '99'])]), 'A new carrier number cannot overwrite a binding');
rejects(fn () => MyGlsTrackingImport::apply($state, [array_replace($row, ['client_reference' => 'BL-999-1'])]), 'A carrier number cannot be moved to another reference');
rejects(fn () => MyGlsTrackingImport::apply($original, [array_replace($row, ['currency' => 'HUF'])]), 'Non-EUR COD cannot bind to a EUR order');

echo json_encode(['passed' => $count, 'scope' => 'domain: routing, COD, money, idempotency, expiry, stock compensation, GLS tracking'], JSON_UNESCAPED_UNICODE), PHP_EOL;
