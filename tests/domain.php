<?php
declare(strict_types=1);

require __DIR__ . '/../plugins/barberland-supplier/includes/Domain.php';
require __DIR__ . '/../plugins/barberland-supplier/includes/Protocol.php';
require __DIR__ . '/../plugins/barberland-hub/includes/CodRemittance.php';

use Barberland\Poc\{CodRemittance, Money, Fixtures, Planner, SupplierEngine};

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

echo json_encode(['passed' => $count, 'scope' => 'domain: routing, COD, money, idempotency, expiry, stock compensation'], JSON_UNESCAPED_UNICODE), PHP_EOL;
