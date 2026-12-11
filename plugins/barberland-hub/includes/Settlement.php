<?php
declare(strict_types=1);

namespace Barberland\Poc;

/**
 * Monthly management statement from confirmed COD remittances, in integer cents.
 *
 * A package enters the period of its confirmed remittance. Delivery alone, a planned
 * estimate or a returned parcel never creates income. Closed periods are immutable:
 * later facts arrive as corrections in an open period and point at the original package.
 */
final class Settlement
{
    public const CORRECTIONS = [
        'supplier_credit' => 'Odobrenje nabave dobavljača',
        'return_cost' => 'Trošak povrata ili nepreuzimanja',
        'customer_refund' => 'Povrat novca kupcu',
        'other' => 'Ostala potpisana korekcija',
    ];

    public static function period(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^(20\d{2})-(0[1-9]|1[0-2])$/D', $value)) {
            throw new \InvalidArgumentException('Razdoblje unesi kao GGGG-MM.');
        }
        return $value;
    }

    /** Validate operator input for one statement; amounts in cents. */
    public static function options(array $input): array
    {
        $costs = [];
        foreach ($input['common_costs'] ?? [] as $cost) {
            $label = $cost['label'] ?? '';
            $amount = $cost['amount_minor'] ?? null;
            if (!is_string($label) || trim($label) === '' || strlen($label) > 120
                || !is_int($amount) || $amount < 0 || $amount > 100000000) {
                throw new \InvalidArgumentException('Zajednički trošak treba naziv i nenegativan iznos.');
            }
            $costs[] = ['label' => trim($label), 'amount_minor' => $amount];
        }
        $fee = $input['jan_fee_minor'] ?? 0;
        $owner = $input['odd_cent_owner'] ?? 'ivan';
        if (!is_int($fee) || $fee < 0 || $fee > 100000000 || !in_array($owner, ['ivan', 'jan'], true)) {
            throw new \InvalidArgumentException('Provjeri Janovu naknadu i vlasnika neparnog centa.');
        }
        return ['common_costs' => $costs, 'jan_fee_minor' => $fee, 'odd_cent_owner' => $owner];
    }

    public static function addCorrection(array &$state, array $input): array
    {
        $id = Protocol::reference($input['id'] ?? null);
        $period = self::period($input['period'] ?? null);
        $type = $input['type'] ?? '';
        $amount = $input['amount_minor'] ?? null;
        $reason = $input['reason'] ?? '';
        $job = $input['job'] ?? '';
        $package = $input['package'] ?? '';
        if (!isset(self::CORRECTIONS[$type]) || !is_int($amount) || $amount < 1 || $amount > 100000000
            || !is_string($reason) || trim($reason) === '' || strlen($reason) > 300
            || !is_string($job) || !is_string($package)) {
            throw new \InvalidArgumentException('Korekcija treba vrstu, pozitivan iznos i razlog.');
        }
        $shipment = $state['jobs'][$job]['shipments'][$package] ?? null;
        if ($shipment === null) {
            throw new \DomainException('Korekcija mora pokazivati na postojeći paket.');
        }
        $supplier = null;
        if ($type === 'supplier_credit') {
            $supplier = $input['supplier_id'] ?? '';
            $purchase = self::purchase(PackageCancellation::package($state['jobs'][$job], $package));
            if (!is_string($supplier) || !isset($purchase[$supplier])) {
                throw new \DomainException('Odobrenje nabave mora pripadati dobavljaču iz paketa.');
            }
            $credited = $amount;
            foreach ($state['settlement_corrections'] ?? [] as $other) {
                if ($other['id'] !== $id && $other['type'] === 'supplier_credit' && $other['job'] === $job
                    && $other['package'] === $package && $other['supplier_id'] === $supplier) {
                    $credited += $other['amount_minor'];
                }
            }
            if ($credited > $purchase[$supplier]) {
                throw new \DomainException('Odobrenje ne smije premašiti nabavu iz izvornog paketa.');
            }
        }
        $correction = [
            'id' => $id, 'period' => $period, 'type' => $type, 'amount_minor' => $amount,
            'reason' => trim($reason), 'job' => $job, 'package' => $package, 'supplier_id' => $supplier,
            'corrects' => 'BL-' . ($state['jobs'][$job]['woo_order_id'] ?? 0) . '/' . $package,
        ];
        $existing = $state['settlement_corrections'][$id] ?? null;
        if ($existing !== null) {
            if ($existing !== $correction) {
                throw new \DomainException('Korekcija s tom oznakom već postoji s drugim podacima.');
            }
            return $existing;
        }
        if (isset($state['settlements'][$period])) {
            throw new \DomainException('Razdoblje je zaključano; korekciju upiši u otvoreno razdoblje.');
        }
        return $state['settlement_corrections'][$id] = $correction;
    }

    private static function purchase(array $package): array
    {
        $purchase = [];
        foreach ($package['lines'] as $line) {
            $purchase[$line['supplier_id']] = ($purchase[$line['supplier_id']] ?? 0) + $line['cost_minor'] * $line['quantity'];
        }
        ksort($purchase);
        return $purchase;
    }

    public static function statement(array $state, string $period, array $options): array
    {
        $period = self::period($period);
        if (isset($state['settlements'][$period])) {
            return $state['settlements'][$period]['statement'];
        }
        $options = self::options($options);
        // Every remittance and correction enters exactly one closed statement: the first one closed
        // for its own month or any later month. A skipped or already closed month carries forward.
        $included = $includedCorrections = [];
        foreach ($state['settlements'] ?? [] as $closed) {
            foreach ($closed['statement']['packages'] as $line) {
                $included[$line['key']] = true;
            }
            foreach ($closed['statement']['corrections'] as $correction) {
                $includedCorrections[$correction['id']] = true;
            }
        }
        $packages = $open = [];
        $suppliers = [];
        $totals = array_fill_keys(['gross_minor', 'cod_fees_minor', 'purchase_minor', 'shipping_standard_minor',
            'pickup_standard_minor', 'corrections_minor'], 0);
        foreach ($state['jobs'] ?? [] as $reference => $job) {
            foreach ($job['shipments'] ?? [] as $suffix => $shipment) {
                $key = $reference . '/' . $suffix;
                $package = PackageCancellation::package($job, $suffix);
                $purchase = self::purchase($package);
                $remittance = $shipment['remittance'] ?? null;
                if ($remittance === null) {
                    if (in_array($shipment['status'], ['delivered', 'returned'], true)) {
                        $open[] = ['key' => $key, 'client_reference' => $shipment['client_reference'] ?? '',
                            'status' => $shipment['status'], 'cod_minor' => $shipment['cod_minor'],
                            'purchase_minor' => array_sum($purchase)];
                    }
                    continue;
                }
                $month = substr($remittance['received_on'], 0, 7);
                if ($month > $period || isset($included[$key])) {
                    continue;
                }
                $late = $month < $period;
                $standard = $job['plan']['config_snapshot']['shipping_minor'];
                $pickup = $package['mode'] === 'consolidated' ? $job['plan']['pickup_minor'] : 0;
                $line = [
                    'key' => $key, 'client_reference' => $shipment['client_reference'] ?? '',
                    'woo_order_id' => $job['woo_order_id'], 'remittance' => $remittance['reference'],
                    'received_on' => $remittance['received_on'], 'carried_from' => $late ? $month : null,
                    'gross_minor' => $remittance['gross_minor'], 'cod_fee_minor' => $remittance['fee_minor'],
                    'purchase' => $purchase, 'shipping_standard_minor' => $standard, 'pickup_standard_minor' => $pickup,
                ];
                $line['contribution_minor'] = $line['gross_minor'] - $line['cod_fee_minor'] - array_sum($purchase) - $standard - $pickup;
                $packages[] = $line;
                $totals['gross_minor'] += $line['gross_minor'];
                $totals['cod_fees_minor'] += $line['cod_fee_minor'];
                $totals['purchase_minor'] += array_sum($purchase);
                $totals['shipping_standard_minor'] += $standard;
                $totals['pickup_standard_minor'] += $pickup;
                foreach ($purchase as $supplier => $amount) {
                    $suppliers[$supplier]['purchase_minor'] = ($suppliers[$supplier]['purchase_minor'] ?? 0) + $amount;
                    $suppliers[$supplier]['packages'][] = $line['client_reference'];
                }
            }
        }
        $corrections = [];
        foreach ($state['settlement_corrections'] ?? [] as $correction) {
            if ($correction['period'] > $period || isset($includedCorrections[$correction['id']])) {
                continue;
            }
            $effect = $correction['type'] === 'supplier_credit' ? $correction['amount_minor'] : -$correction['amount_minor'];
            $corrections[] = $correction + ['effect_minor' => $effect];
            $totals['corrections_minor'] += $effect;
            if ($correction['type'] === 'supplier_credit') {
                $supplier = $correction['supplier_id'];
                $suppliers[$supplier]['credits_minor'] = ($suppliers[$supplier]['credits_minor'] ?? 0) + $correction['amount_minor'];
            }
        }
        ksort($suppliers);
        foreach ($suppliers as &$supplier) {
            $supplier += ['purchase_minor' => 0, 'credits_minor' => 0, 'packages' => []];
            $supplier['payable_minor'] = $supplier['purchase_minor'] - $supplier['credits_minor'];
        }
        unset($supplier);
        usort($packages, static fn (array $a, array $b): int => [$a['received_on'], $a['key']] <=> [$b['received_on'], $b['key']]);
        $contribution = $totals['gross_minor'] - $totals['cod_fees_minor'] - $totals['purchase_minor']
            - $totals['shipping_standard_minor'] - $totals['pickup_standard_minor'] + $totals['corrections_minor'];
        $common = array_sum(array_column($options['common_costs'], 'amount_minor'));
        $distributable = $contribution - $common;
        return [
            'period' => $period, 'packages' => $packages, 'suppliers' => $suppliers, 'corrections' => $corrections,
            'open_items' => $open, 'totals' => $totals + [
                'contribution_minor' => $contribution, 'common_costs_minor' => $common,
                'distributable_minor' => $distributable,
            ],
            'common_costs' => $options['common_costs'],
            'shares' => Money::shares($distributable, $options['jan_fee_minor'], $options['odd_cent_owner']),
            'status' => 'draft',
        ];
    }

    public static function close(array &$state, string $period, array $options, int $now): array
    {
        $period = self::period($period);
        if (isset($state['settlements'][$period])) {
            $closed = $state['settlements'][$period];
            if ($closed['options'] !== self::options($options)) {
                throw new \DomainException('Razdoblje je već zaključano s drugim troškovima.');
            }
            return $closed['statement'];
        }
        foreach (array_keys($state['settlements'] ?? []) as $closedPeriod) {
            if ($closedPeriod > $period) {
                throw new \DomainException('Kasnije razdoblje je već zaključano.');
            }
        }
        $statement = self::statement($state, $period, $options);
        $statement['status'] = 'closed';
        $statement['closed_at'] = gmdate('c', $now);
        $statement['hash'] = hash('sha256', json_encode($statement, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $state['settlements'][$period] = ['options' => self::options($options), 'statement' => $statement];
        return $statement;
    }

    /** One supplier's lines only: no other partner, customer or Barberland totals. */
    public static function supplierCsv(array $statement, string $supplier): string
    {
        if (!isset($statement['suppliers'][$supplier])) {
            throw new \DomainException('Dobavljač nema stavki u ovom razdoblju.');
        }
        $rows = [['razdoblje', 'referenca_paketa', 'datum_doznake', 'nabava_eur', 'vrsta']];
        foreach ($statement['packages'] as $line) {
            if (isset($line['purchase'][$supplier])) {
                $rows[] = [$statement['period'], $line['client_reference'], $line['received_on'],
                    Money::decimal($line['purchase'][$supplier]), 'nabava'];
            }
        }
        foreach ($statement['corrections'] as $correction) {
            if ($correction['supplier_id'] === $supplier) {
                $rows[] = [$statement['period'], $correction['corrects'], '', Money::decimal(-$correction['amount_minor']), 'odobrenje'];
            }
        }
        $rows[] = [$statement['period'], 'UKUPNO', '', Money::decimal($statement['suppliers'][$supplier]['payable_minor']),
            $statement['status'] === 'closed' ? 'zakljuceno' : 'nacrt'];
        $csv = '';
        foreach ($rows as $row) {
            $csv .= implode(',', array_map(static fn (string $value): string => '"' . str_replace('"', '""', $value) . '"', $row)) . "\r\n";
        }
        return $csv;
    }
}
