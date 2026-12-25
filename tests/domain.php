<?php
declare(strict_types=1);

require __DIR__ . '/../plugins/barberland-supplier/includes/Domain.php';
require __DIR__ . '/../plugins/barberland-supplier/includes/Protocol.php';
require __DIR__ . '/../plugins/barberland-hub/includes/CodRemittance.php';
require __DIR__ . '/../plugins/barberland-hub/includes/MyGlsSearchExport.php';
require __DIR__ . '/../plugins/barberland-hub/includes/MyGlsTrackingImport.php';
require __DIR__ . '/../plugins/barberland-hub/includes/MyGlsApiTracking.php';
require __DIR__ . '/../plugins/barberland-hub/includes/ShipmentSimulation.php';
require __DIR__ . '/../plugins/barberland-hub/includes/PackageCancellation.php';
require __DIR__ . '/../plugins/barberland-hub/includes/Settlement.php';

use Barberland\Poc\{CodRemittance, Money, Fixtures, MyGlsApiTracking, MyGlsSearchExport, MyGlsTrackingImport, PackageCancellation, Planner, Settlement, ShipmentSimulation, SupplierEngine};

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
verify(Money::addLine(99, 10, 7) === 169, 'Larger order quantities use exact cents');
verify(Money::addLine(Money::MAX_ORDER_MINOR - 2, 1, 2) === Money::MAX_ORDER_MINOR, 'Largest checkout amount is accepted');
rejects(fn() => Money::addLine(Money::MAX_ORDER_MINOR - 2, 1, 3), 'Cumulative total cannot exceed checkout limit');
rejects(fn() => Money::addLine(0, 10000000, PHP_INT_MAX), 'Overflowing line rejected before multiplication');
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

    // Raspored stupaca i navodnici kao u stvarnom izvozu mygls.hr DynamicReport (11. 12. 2026.), izmišljeni podaci.
    $portal = implode("\r\n", [
        'Status;Broj paketa;Praćenje paketa;Korisnički broj;Korisničko ime;Ime pošiljatelja;Referenca klijenta;Ime primatelja;Zemlja isporuke;Grad isporuke;Poštanski broj;Iznos pouzeća;Valuta pouzeća;Referenca pouzeća;Datum ispisa;Datum isporuke;Usluge;Težina;',
        '"BeforeDelivery";"9000000001";" ";"100000001";"TEST";"Hogar d.o.o.";"N-1001-1";"Izmišljena Osoba";"HR";"Zagreb";"10000";"23,00";"EUR";" ";"12/11/2026 6:16:07 AM";" ";"COD";"0";',
        '"Delivered";"9000000002";" ";"100000001";"TEST";"Hogar d.o.o.";"BL-2046-1";"Druga Osoba";"HR";"Garešnica";"43280";"30,50";"EUR";" ";"12/11/2026 6:16:07 AM";"12/12/2026 1:05:00 PM";"COD";"0";',
        '',
    ]);
    $portal = function_exists('iconv') ? iconv('UTF-8', 'Windows-1250', $portal) : mb_convert_encoding($portal, 'Windows-1250', 'UTF-8');
    $fromPortal = MyGlsSearchExport::preview($portal);
    verify($fromPortal['scanned'] === 2 && count($fromPortal['rows']) === 1
        && $fromPortal['rows'][0]['client_reference'] === 'BL-2046-1' && $fromPortal['rows'][0]['cod_minor'] === 3050
        && $fromPortal['rows'][0]['cod_reference'] === '' && $fromPortal['delivered'] === 1,
        'Portal export layout: only BL references match, other Hogar prefixes such as N- are ignored');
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
verify($summary === ['linked' => 1, 'updated' => 1, 'unmatched' => 1, 'unmapped' => 0, 'conflicts' => 0], 'Existing parcels are paired by exact reference and unknown references are counted');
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

// Automatic MyGLS API tracking: GetParcelList binds the number, GetParcelListStatuses (≤100) moves the package.
verify(MyGlsApiTracking::status([]) === ['BeforeDelivery', 0]
    && MyGlsApiTracking::status([['StatusCode' => '51'], ['StatusCode' => '52']])[0] === 'BeforeDelivery'
    && MyGlsApiTracking::status([['StatusCode' => '51'], ['StatusCode' => '1'], ['StatusCode' => '04']]) === ['DeliveryInProgress', 4]
    && MyGlsApiTracking::status([['StatusCode' => '1'], ['StatusCode' => '55']])[0] === 'Delivered'
    && MyGlsApiTracking::status([['StatusCode' => '1'], ['StatusCode' => '12'], ['StatusCode' => '23']]) === ['Returned', 23],
    'GLS codes map to handed over, delivered (5, 54, 55, 58) and returned (23, 40); 51/52 is not yet handed over');
$apiState = ['jobs' => [
    'api' => ['status' => 'committed', 'woo_order_id' => 3201, 'shipments' => [
        'P1' => ['number' => 'T-1', 'status' => 'prepared', 'cod_minor' => 5000, 'events' => []],
        'P2' => ['number' => 'T-2', 'status' => 'in_transit', 'cod_minor' => 0, 'events' => [], 'gls_parcel_number' => '0000777002'],
        'P3' => ['number' => 'T-3', 'status' => 'delivered', 'cod_minor' => 100, 'events' => []],
        'P4' => ['number' => 'T-4', 'status' => 'void', 'cod_minor' => 900, 'events' => []],
    ], 'package_cancellations' => ['P4' => ['status' => 'cancelled']]],
    'draft' => ['status' => 'reserved', 'woo_order_id' => 3202, 'shipments' => []],
]];
$watched = MyGlsApiTracking::watched($apiState['jobs']);
verify($watched === ['BL-3201-1' => null, 'BL-3201-2' => '0000777002', 'BL-3201-4' => null],
    'Only open packages and cancelled ones GLS might still move are watched; delivered packages without a carrier number are excluded');
$calls = [];
$history = ['777001' => ['51', '1', '2'], '777002' => ['1', '4', '5'], '777004' => ['51'], '9' => ['5']];
$gls = static function (string $method, string $body) use (&$calls, &$history): ?array {
    $request = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
    $calls[] = [$method, $request];
    if ($method === 'GetParcelList') {
        return ['GetParcelListErrors' => [], 'PrintDataInfoList' => [
            ['ClientReference' => 'BL-3201-1', 'ParcelNumber' => 777001],
            ['ClientReference' => 'BL-3201-4', 'ParcelNumber' => 777004],
            ['ClientReference' => 'N-8321-1', 'ParcelNumber' => 9],
        ]];
    }
    $parcels = [];
    foreach ($request['ParcelNumberList'] as $number) {
        $codes = $history[(string) $number] ?? ['1'];
        $parcels[] = ['ParcelNumber' => $number, 'ClientNumber' => $number === 777004 ? 1 : 3311,
            'ClientReference' => $number === 777001 ? 'BL-3201-1' : ($number === 777002 ? 'BL-3201-2' : 'BL-3201-4'),
            'ParcelStatusList' => array_map(static fn ($code) => ['StatusCode' => $code, 'StatusDate' => '/Date(1797000000000)/'], $codes)];
    }
    return ['GetParcelListStatusesErrors' => [], 'ParcelList' => $parcels];
};
$tracker = new MyGlsApiTracking(3311, 'api@example.invalid', 'synthetic-only', $gls);
$apiRows = $tracker->poll($watched, new DateTimeImmutable('2026-12-11 10:00', new DateTimeZone('Europe/Zagreb')));
verify(array_column($calls, 0) === ['GetParcelList', 'GetParcelListStatuses']
    && $calls[1][1]['ParcelNumberList'] === [777002, 777001, 777004] && $calls[1][1]['LanguageIsoCode'] === 'HR'
    && $calls[0][1]['PrintDateFrom'] === '/Date(' . (new DateTimeImmutable('2026-11-27 00:00', new DateTimeZone('Europe/Zagreb')))->getTimestamp() . '000)/'
    && !str_contains(json_encode($calls), 'synthetic-only') && count($calls[0][1]['Password']) === 64,
    'Unbound references are found by print date, then one status call asks for all numbers with a SHA-512 password');
verify(array_map(static fn ($row) => [$row['client_reference'], $row['number'], $row['status']], $apiRows) === [
        ['BL-3201-2', '0000777002', 'Delivered'], ['BL-3201-1', '777001', 'DeliveryInProgress']]
    && $apiRows[0]['cod_minor'] === null,
    'Status rows keep the bound number form, skip another client number and foreign N- references, and carry no COD');
$apiSummary = MyGlsTrackingImport::apply($apiState, $apiRows);
$apiShipments = $apiState['jobs']['api']['shipments'];
verify($apiSummary === ['linked' => 2, 'updated' => 2, 'unmatched' => 0, 'unmapped' => 0, 'conflicts' => 0]
    && $apiShipments['P1']['status'] === 'in_transit' && $apiShipments['P1']['gls_parcel_number'] === '777001'
    && $apiShipments['P2']['status'] === 'delivered' && $apiShipments['P1']['cod_minor'] === 5000,
    'API rows hand over and deliver packages through the same import, without touching planned COD');
$repeat = $apiState;
verify(MyGlsTrackingImport::apply($apiState, $apiRows)['updated'] === 0 && $repeat === $apiState, 'A repeated API poll changes nothing');
$calls = [];
$history['777001'] = ['1', '12', '23'];
$history['777004'] = ['1'];
$history['777002'] = ['1', '5', '23'];
$apiState['jobs']['api']['shipments']['P4']['gls_parcel_number'] = '777004';
$second = (new MyGlsApiTracking(3311, 'api@example.invalid', 'synthetic-only', $gls))->poll(
    MyGlsApiTracking::watched($apiState['jobs']), new DateTimeImmutable('2026-12-12'));
verify(array_column($calls, 0) === ['GetParcelListStatuses'] && $calls[0][1]['ParcelNumberList'] === [777001, 777002, 777004],
    'Bound packages skip GetParcelList, including delivered packages that may return');
verify(count($second) === 2 && $second[0]['status'] === 'Returned' && $second[1]['status'] === 'Returned', 'A parcel number reported under another client number is ignored');
MyGlsTrackingImport::apply($apiState, $second);
verify($apiState['jobs']['api']['shipments']['P1']['status'] === 'returned' && $apiState['jobs']['api']['shipments']['P2']['status'] === 'returned', 'GLS codes 23/40 mark the package returned');
$apiState['jobs']['api']['package_cancellations']['P4'] = ['status' => 'cancelled'];
$late = MyGlsTrackingImport::apply($apiState, [['client_reference' => 'BL-3201-4', 'number' => '777004', 'status' => 'DeliveryInProgress',
    'code' => 1, 'cod_minor' => null, 'currency' => null]]);
verify($late['conflicts'] === 1 && $apiState['jobs']['api']['shipments']['P4']['status'] === 'void'
    && isset($apiState['jobs']['api']['package_cancellations']['P4']['late_scan'])
    && !isset(MyGlsApiTracking::watched($apiState['jobs'])['BL-3201-4']),
    'A cancelled package GLS moves becomes one conflict for review and is not asked again');
$many = ['jobs' => ['bulk' => ['status' => 'committed', 'woo_order_id' => 3300, 'shipments' => []]]];
for ($i = 1; $i <= 150; ++$i) {
    $many['jobs']['bulk']['shipments']['P' . $i] = ['status' => 'in_transit', 'gls_parcel_number' => (string) (880000 + $i)];
}
$calls = [];
(new MyGlsApiTracking(3311, 'api@example.invalid', 'synthetic-only', $gls))->poll(MyGlsApiTracking::watched($many['jobs']), new DateTimeImmutable());
verify(array_map(static fn ($call) => count($call[1]['ParcelNumberList']), $calls) === [100, 50], 'Status calls ask for at most 100 parcels each');
foreach ([[31, 'isti upit'], [14, 'greška 14']] as [$code, $text]) {
    try {
        (new MyGlsApiTracking(3311, 'api@example.invalid', 'synthetic-only', static fn () => ['GetParcelListStatusesErrors' => [['ErrorCode' => $code]]]))
            ->poll(['BL-1-1' => '1'], new DateTimeImmutable());
        verify(false, 'MyGLS error ' . $code . ' stops the run');
    } catch (RuntimeException $error) {
        verify(str_contains($error->getMessage(), $text), 'MyGLS error ' . $code . ' stops the run with a readable message');
    }
}
try {
    (new MyGlsApiTracking(3311, 'api@example.invalid', 'synthetic-only', static fn () => null))->poll(['BL-1-1' => '1'], new DateTimeImmutable());
    verify(false, 'No answer from MyGLS stops the run');
} catch (RuntimeException $error) {
    verify(str_contains($error->getMessage(), 'nije odgovorio'), 'No answer from MyGLS stops the run without changing packages');
}
rejects(fn () => (new MyGlsApiTracking(3311, 'api@example.invalid', 'synthetic-only', static fn () => ['GetParcelListErrors' => [], 'PrintDataInfoList' => [
    ['ClientReference' => 'BL-1-1', 'ParcelNumber' => 1], ['ClientReference' => 'BL-1-1', 'ParcelNumber' => 2]]]))->poll(['BL-1-1' => null], new DateTimeImmutable()),
    'Two GLS numbers for one Barberland reference stop for manual review');
rejects(fn () => new MyGlsApiTracking(0, 'api@example.invalid', 'x', $gls), 'Tracking needs a ClientNumber');

// Pilot candidate: one package cancelled before handover, then a monthly statement.
$committed = static function (array $cart, int $orderId): array {
    $state = Fixtures::state();
    $reservation = SupplierEngine::reserve($state, 'pilot-' . $orderId, $cart, Fixtures::config(), 1000);
    $job = ['reference' => 'pilot-' . $orderId, 'status' => 'committed', 'woo_order_id' => $orderId,
        'plan' => $reservation['plan'], 'parts' => []];
    foreach ($reservation['plan']['packages'] as $package) {
        foreach ($package['lines'] as $line) {
            $job['parts'][$line['supplier_id']] = ['reference' => 'pilot-' . $orderId . '--' . $line['supplier_id']];
        }
    }
    ShipmentSimulation::prepare($job, $reservation['plan']['total_minor']);
    return $job;
};
$multi = $committed(['POC-A-CLIPPER' => 1, 'POC-B-CLIPPER' => 1], 3001);
verify($multi['plan']['mode'] === 'multi_direct' && $multi['plan']['customer_shipping_minor'] === 0, 'Two direct packages with free shipping');
verify(PackageCancellation::parts($multi, 'P2') === ['mock-b'], 'Package maps to its supplier order');
verify(PackageCancellation::refusal($multi, 'P2') === null, 'Second direct package can be cancelled before handover');
$handedOver = $multi;
$handedOver['parts']['mock-b']['handover'] = ['at' => 1, 'mode' => 'DIRECT_TO_CUSTOMER'];
verify(PackageCancellation::refusal($handedOver, 'P2') !== null, 'Supplier handover locks the package');
$scanned = $multi;
ShipmentSimulation::track($scanned, 'P2', 'scan-1', 'in_transit');
verify(PackageCancellation::refusal($scanned, 'P2') !== null, 'Carrier scan locks the package');
$cancel = $multi;
$request = PackageCancellation::request($cancel, 'P2', 'cancel-request-1');
verify($request['parts'] === ['mock-b'] && $request['cod_minor'] === 9000, 'Cancellation records the released COD');
verify(PackageCancellation::request($cancel, 'P2', 'cancel-request-1') === $request, 'Repeated request is idempotent');
rejects(fn () => PackageCancellation::request($cancel, 'P2', 'cancel-request-2'), 'A second request id cannot start another cancellation');
rejects(fn () => PackageCancellation::request($cancel, 'P1', 'cancel-request-3'), 'The last remaining package needs a full cancellation');
rejects(fn () => PackageCancellation::complete($cancel, 'P2', []), 'Completion waits for every supplier');
PackageCancellation::complete($cancel, 'P2', ['mock-b']);
verify($cancel['shipments']['P2']['status'] === 'void' && PackageCancellation::openCod($cancel) === 10000, 'Remaining COD equals the remaining package');
verify(PackageCancellation::complete($cancel, 'P2', ['mock-b'])['status'] === 'cancelled', 'Completion is idempotent');
$race = $multi;
PackageCancellation::request($race, 'P2', 'cancel-request-4');
ShipmentSimulation::track($race, 'P2', 'scan-2', 'in_transit');
verify(PackageCancellation::complete($race, 'P2', ['mock-b'])['status'] === 'conflict' && $race['shipments']['P2']['status'] === 'in_transit', 'A scan during cancellation is a conflict, not a silent void');
verify($race['package_cancellations']['P2']['status'] === 'conflict', 'The conflict stays visible');
verify(!empty($race['parts']['mock-b']['cancelled']) && $race['package_cancellations']['P2']['released'] === ['mock-b'],
    'A conflict after the supplier release records the released order for manual stock review');
$early = $multi;
PackageCancellation::request($early, 'P2', 'cancel-request-6');
ShipmentSimulation::track($early, 'P2', 'scan-6', 'in_transit');
$held = PackageCancellation::complete($early, 'P2', []);
verify($held['status'] === 'conflict' && $held['released'] === [] && empty($early['parts']['mock-b']['cancelled'])
    && $early['shipments']['P2']['status'] === 'in_transit', 'A scan before the release keeps the supplier order active');
$late = $cancel;
$lateScan = ShipmentSimulation::track($late, 'P2', 'scan-after-void', 'in_transit');
verify($lateScan['status'] === 'void' && $late['package_cancellations']['P2']['status'] === 'cancelled'
    && $late['package_cancellations']['P2']['late_scan']['status'] === 'in_transit',
    'A scan after a completed cancellation is recorded as a conflict for manual review');
verify(ShipmentSimulation::track($late, 'P2', 'scan-after-void', 'in_transit') === $lateScan, 'A repeated late scan is idempotent');
verify(PackageCancellation::conflicts($late) === ['P2'] && PackageCancellation::conflicts($cancel) === [], 'Conflicts list both kinds for review');
$imported = ['jobs' => ['pilot-3001' => $cancel]];
$voidRow = ['number' => '0000077001', 'status' => 'Delivered', 'delivered_on' => '', 'currency' => 'EUR', 'cod_reference' => '',
    'client_reference' => 'BL-3001-2', 'cod_minor' => 9000];
$conflictSummary = MyGlsTrackingImport::apply($imported, [$voidRow]);
verify($conflictSummary['conflicts'] === 1 && $imported['jobs']['pilot-3001']['shipments']['P2']['status'] === 'void'
    && isset($imported['jobs']['pilot-3001']['package_cancellations']['P2']['late_scan'])
    && MyGlsTrackingImport::apply($imported, [$voidRow])['conflicts'] === 0,
    'A MyGLS export that shows a cancelled package moving flags one conflict instead of failing the import');
$pdf = ShipmentSimulation::labelPdf(ShipmentSimulation::printable($cancel), 1);
verify(str_contains($pdf, 'TEST-BL-3001-P1') && !str_contains($pdf, 'TEST-BL-3001-P2'), 'The A4 PDF leaves out the cancelled label');
$small = $committed(['POC-A-WAX' => 1, 'POC-B-BRUSH' => 1, 'POC-C-DRYER' => 1], 3002);
verify($small['plan']['mode'] === 'hybrid', 'Hybrid fixture');
$hybridSuffix = $small['plan']['packages'][1]['mode'] === 'consolidated' ? 'P2' : 'P1';
verify(PackageCancellation::parts($small, $hybridSuffix) === ['mock-a', 'mock-b'], 'Consolidated package releases both suppliers');
$cheap = $committed(['POC-A-CLIPPER' => 1, 'POC-B-BRUSH' => 2], 3003);
if (count($cheap['plan']['packages']) === 2) {
    $freeLoss = null;
    foreach ($cheap['plan']['packages'] as $package) {
        if ($package['goods_minor'] > 4000) {
            $freeLoss = PackageCancellation::refusal($cheap, $package['reference_suffix']);
        }
    }
    verify(is_string($freeLoss), 'Losing free shipping needs Barberland confirmation');
}

$state = ['jobs' => ['pilot-3001' => $cancel, 'pilot-3004' => $committed(['POC-A-CLIPPER' => 1], 3004)]];
foreach (['pilot-3001' => 'P1', 'pilot-3004' => 'P1'] as $reference => $suffix) {
    ShipmentSimulation::track($state['jobs'][$reference], $suffix, 'scan-' . $reference, 'in_transit');
    ShipmentSimulation::track($state['jobs'][$reference], $suffix, 'done-' . $reference, 'delivered');
}
CodRemittance::post($state, CodRemittance::validate(['reference' => 'deposit-2026-12', 'received_on' => '2026-12-20',
    'net_minor' => 9900, 'entries' => [['parcel_number' => 'TEST-BL-3001-P1', 'gross_minor' => 10000, 'fee_minor' => 100, 'net_minor' => 9900]]]));
$options = ['common_costs' => [['label' => 'Domena i hosting', 'amount_minor' => 500]], 'jan_fee_minor' => 200];
$december = Settlement::statement($state, '2026-12', $options);
verify(count($december['packages']) === 1 && $december['packages'][0]['client_reference'] === 'BL-3001-1', 'Only the remitted package enters the period');
verify($december['totals']['contribution_minor'] === 10000 - 100 - 7000 - 700, 'Contribution deducts purchase, standard and COD fee once');
verify($december['suppliers']['mock-a']['payable_minor'] === 7000 && !isset($december['suppliers']['mock-b']), 'Cancelled supplier owes nothing');
verify($december['totals']['distributable_minor'] === 1700 && $december['shares']['ivan_minor'] === 850
    && $december['shares']['jan_after_fee_minor'] === 650, 'Common costs before 50/50, Hogar fee only from Jan');
verify(count($december['open_items']) === 1 && $december['open_items'][0]['client_reference'] === 'BL-3004-1', 'Delivered but unpaid stays open');
rejects(fn () => Settlement::addCorrection($state, ['id' => 'credit-1', 'period' => '2026-12', 'type' => 'supplier_credit',
    'amount_minor' => 7001, 'reason' => 'Oštećenje', 'job' => 'pilot-3001', 'package' => 'P1', 'supplier_id' => 'mock-a']), 'Credit cannot exceed the original purchase');
rejects(fn () => Settlement::addCorrection($state, ['id' => 'credit-2', 'period' => '2026-12', 'type' => 'supplier_credit',
    'amount_minor' => 100, 'reason' => 'Krivi dobavljač', 'job' => 'pilot-3001', 'package' => 'P1', 'supplier_id' => 'mock-b']), 'Credit belongs to a supplier in the package');
$closed = Settlement::close($state, '2026-12', $options, 1766000000);
verify($closed['status'] === 'closed' && strlen($closed['hash']) === 64, 'Closing stores a hashed snapshot');
verify(Settlement::close($state, '2026-12', $options, 1766000999) === $closed, 'Closing again with the same input returns the snapshot');
rejects(fn () => Settlement::close($state, '2026-12', ['common_costs' => []], 1766000000), 'A closed period cannot be closed differently');
rejects(fn () => Settlement::addCorrection($state, ['id' => 'refund-1', 'period' => '2026-12', 'type' => 'customer_refund',
    'amount_minor' => 1700, 'reason' => 'Povrat', 'job' => 'pilot-3001', 'package' => 'P1']), 'Closed periods take no corrections');
CodRemittance::post($state, CodRemittance::validate(['reference' => 'deposit-late', 'received_on' => '2026-12-30',
    'net_minor' => 10000, 'entries' => [['parcel_number' => 'TEST-BL-3004-P1', 'gross_minor' => 10000, 'fee_minor' => 0, 'net_minor' => 10000]]]));
verify(Settlement::statement($state, '2026-12', []) === $closed, 'A late remittance never rewrites the closed month');
Settlement::addCorrection($state, ['id' => 'credit-3', 'period' => '2027-01', 'type' => 'supplier_credit',
    'amount_minor' => 7000, 'reason' => 'Vraćena neoštećena roba', 'job' => 'pilot-3001', 'package' => 'P1', 'supplier_id' => 'mock-a']);
Settlement::addCorrection($state, ['id' => 'refund-2', 'period' => '2027-01', 'type' => 'customer_refund',
    'amount_minor' => 10000, 'reason' => 'Kupac vratio mašinicu', 'job' => 'pilot-3001', 'package' => 'P1']);
$january = Settlement::statement($state, '2027-01', []);
verify(count($january['packages']) === 1 && $january['packages'][0]['carried_from'] === '2026-12', 'Late remittance is carried into the open month');
verify($january['corrections'][0]['corrects'] === 'BL-3001/P1' && $january['totals']['corrections_minor'] === -3000, 'Return corrections link to the original package');
verify($january['suppliers']['mock-a']['purchase_minor'] === 7000 && $january['suppliers']['mock-a']['credits_minor'] === 7000 && $january['suppliers']['mock-a']['payable_minor'] === 0, 'Supplier balance nets the late purchase and the credit');
$csv = Settlement::supplierCsv($january, 'mock-a');
verify(str_contains($csv, '"BL-3001/P1"') && !str_contains($csv, 'mock-b') && !str_contains($csv, 'Kupac'), 'Supplier export hides customers and other partners');
rejects(fn () => Settlement::close($state, '2026-11', [], 1766000000), 'Earlier months cannot close after a later one');

// Preskočeni raniji mjesec: prosinac se zaključa prije studenoga, a studeni ima potvrđenu doznaku.
$skip = ['jobs' => ['pilot-3101' => $committed(['POC-A-CLIPPER' => 1], 3101), 'pilot-3102' => $committed(['POC-A-CLIPPER' => 1], 3102)]];
foreach (['pilot-3101', 'pilot-3102'] as $reference) {
    ShipmentSimulation::track($skip['jobs'][$reference], 'P1', 'scan-' . $reference, 'in_transit');
    ShipmentSimulation::track($skip['jobs'][$reference], 'P1', 'done-' . $reference, 'delivered');
}
CodRemittance::post($skip, CodRemittance::validate(['reference' => 'deposit-2027-11', 'received_on' => '2027-11-14',
    'net_minor' => 10000, 'entries' => [['parcel_number' => 'TEST-BL-3101-P1', 'gross_minor' => 10000, 'fee_minor' => 0, 'net_minor' => 10000]]]));
Settlement::addCorrection($skip, ['id' => 'skip-refund', 'period' => '2027-11', 'type' => 'customer_refund',
    'amount_minor' => 300, 'reason' => 'Oštećena kutija', 'job' => 'pilot-3101', 'package' => 'P1']);
$skippedDecember = Settlement::close($skip, '2027-12', [], 1767000000);
verify(count($skippedDecember['packages']) === 1 && $skippedDecember['packages'][0]['carried_from'] === '2027-11'
    && $skippedDecember['totals']['gross_minor'] === 10000, 'Closing December first carries the skipped November remittance');
verify(array_column($skippedDecember['corrections'], 'id') === ['skip-refund'], 'Closing December also carries the open November correction');
$decemberSnapshot = $skip['settlements']['2027-12'];
rejects(fn () => Settlement::close($skip, '2027-11', [], 1767000000), 'The skipped month stays skipped after a later close');
CodRemittance::post($skip, CodRemittance::validate(['reference' => 'deposit-late-12', 'received_on' => '2027-12-30',
    'net_minor' => 10000, 'entries' => [['parcel_number' => 'TEST-BL-3102-P1', 'gross_minor' => 10000, 'fee_minor' => 0, 'net_minor' => 10000]]]));
Settlement::addCorrection($skip, ['id' => 'skip-late', 'period' => '2027-11', 'type' => 'customer_refund',
    'amount_minor' => 200, 'reason' => 'Kasna reklamacija', 'job' => 'pilot-3102', 'package' => 'P1']);
$skippedJanuary = Settlement::close($skip, '2028-01', [], 1768000000);
verify(array_column($skippedJanuary['packages'], 'key') === ['pilot-3102/P1'] && $skippedJanuary['packages'][0]['carried_from'] === '2027-12',
    'A late remittance for the closed December enters January, and November is not counted again');
verify(array_column($skippedJanuary['corrections'], 'id') === ['skip-late'], 'A later correction dated in the skipped month enters January once');
$remitted = [];
foreach ($skip['settlements'] as $closedStatement) {
    foreach ($closedStatement['statement']['packages'] as $line) {
        $remitted[] = $line['key'] . '@' . $line['remittance'];
    }
}
sort($remitted);
verify($remitted === ['pilot-3101/P1@deposit-2027-11', 'pilot-3102/P1@deposit-late-12'], 'Every confirmed remittance is in exactly one closed statement');
verify($skip['settlements']['2027-12'] === $decemberSnapshot && Settlement::statement($skip, '2027-12', []) === $skippedDecember,
    'Earlier closed statements keep their content and hash');
$february = Settlement::statement($skip, '2028-02', []);
verify($february['packages'] === [] && $february['corrections'] === [], 'Nothing is carried twice into a later month');

echo json_encode(['passed' => $count, 'scope' => 'domain: routing, COD, money, idempotency, expiry, stock compensation, GLS tracking, package cancellation, settlements'], JSON_UNESCAPED_UNICODE), PHP_EOL;
