<?php
declare(strict_types=1);

namespace Barberland\Poc;

/** Local proof of concept. No HTTP, WordPress globals or production inventory. */
final class Money
{
    public static function decimal(int $cents): string
    {
        return ($cents < 0 ? '-' : '') . intdiv(abs($cents), 100) . '.' . str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function parse(string $value): int
    {
        $value = str_replace(',', '.', trim($value));
        if (!preg_match('/^\d{1,6}(?:\.\d{1,2})?$/D', $value)) {
            throw new \InvalidArgumentException('Neispravan novčani iznos.');
        }
        $parts = explode('.', $value);
        return (int) $parts[0] * 100 + (int) str_pad($parts[1] ?? '', 2, '0');
    }

    public static function standardCommission(int $sales): int
    {
        if ($sales < 0) {
            throw new \InvalidArgumentException('Negativna prodajna osnovica.');
        }
        return intdiv($sales * 3 + 3, 7);
    }

    public static function shares(int $contribution, int $janFee = 0, string $oddCentOwner = 'ivan'): array
    {
        if ($janFee < 0 || !in_array($oddCentOwner, ['ivan', 'jan'], true)) {
            throw new \InvalidArgumentException('Neispravna raspodjela.');
        }
        $ivan = intdiv($contribution, 2);
        $jan = $ivan;
        $remainder = $contribution - $ivan - $jan;
        if ($oddCentOwner === 'ivan') {
            $ivan += $remainder;
        } else {
            $jan += $remainder;
        }
        return ['ivan_minor' => $ivan, 'jan_before_fee_minor' => $jan, 'jan_fee_minor' => $janFee, 'jan_after_fee_minor' => $jan - $janFee, 'odd_cent_owner' => $oddCentOwner];
    }
}

final class Fixtures
{
    public static function catalogue(): array
    {
        return [
            'POC-A-CLIPPER' => self::item('POC mašinica A', 'mock-a', 'mock-zg-a', 10000, 7000, true),
            'POC-A-WAX' => self::item('POC vosak A', 'mock-a', 'mock-zg-a', 1700, 1190, true),
            'POC-B-CLIPPER' => self::item('POC mašinica B', 'mock-b', 'mock-zg-b', 9000, 6300, true),
            'POC-B-BRUSH' => self::item('POC četka B', 'mock-b', 'mock-zg-b', 1700, 1190, true),
            'POC-C-DRYER' => self::item('POC fen C', 'mock-c', 'mock-outside-zg', 10000, 8300, false),
        ];
    }

    private static function item(string $name, string $supplier, string $location, int $price, int $cost, bool $collectable): array
    {
        return ['name' => $name, 'supplier_id' => $supplier, 'location_id' => $location, 'price_minor' => $price, 'cost_minor' => $cost, 'collectable' => $collectable, 'quantity' => 100];
    }

    public static function config(): array
    {
        return ['shipping_minor' => 700, 'free_above_minor' => 4000, 'minimum_minor' => 500, 'minimum_bps' => 800, 'pickup_minor' => 200];
    }

    public static function state(): array
    {
        return ['schema' => 1, 'catalogue' => self::catalogue(), 'reservations' => []];
    }
}

final class Planner
{
    public static function quote(array $lines, array $config): array
    {
        foreach (Fixtures::config() as $key => $_) {
            if (!isset($config[$key]) || !is_int($config[$key]) || $config[$key] < 0 || $config[$key] > 100000000) {
                throw new \InvalidArgumentException('Neispravne probne postavke.');
            }
        }
        if (!$lines) {
            throw new \InvalidArgumentException('Košarica je prazna.');
        }
        $locations = [];
        $goods = $cost = 0;
        foreach ($lines as $line) {
            $goods += $line['price_minor'] * $line['quantity'];
            $cost += $line['cost_minor'] * $line['quantity'];
            $locations[$line['location_id']][] = $line;
        }
        ksort($locations);
        $shipping = $goods > $config['free_above_minor'] ? 0 : $config['shipping_minor'];
        $minimum = max($config['minimum_minor'], intdiv($goods * $config['minimum_bps'] + 9999, 10000));
        $packages = [];
        foreach ($locations as $id => $items) {
            $packages[] = self::package($id, $items, 'direct');
        }
        $direct = $goods + $shipping - $cost - count($packages) * $config['shipping_minor'];
        $pickupCost = 0;
        if (count($locations) === 1) {
            $mode = 'direct';
            $contribution = $direct;
        } elseif ($direct >= $minimum) {
            $mode = 'multi_direct';
            $contribution = $direct;
        } else {
            $collectable = [];
            $packages = [];
            foreach ($locations as $id => $items) {
                if (array_reduce($items, static fn(bool $yes, array $item): bool => $yes && $item['collectable'], true)) {
                    array_push($collectable, ...$items);
                } else {
                    $packages[] = self::package($id, $items, 'direct');
                }
            }
            $collectableLocations = array_unique(array_column($collectable, 'location_id'));
            if (count($collectableLocations) < 2) {
                throw new \DomainException('Za ovu košaricu nema održivog plana dostave.');
            }
            $mode = $packages ? 'hybrid' : 'consolidated';
            $packages[] = self::package('mock-barberland-consolidation', $collectable, 'consolidated');
            $pickupCost = $config['pickup_minor'];
            $contribution = $goods + $shipping - $cost - count($packages) * $config['shipping_minor'] - $pickupCost;
        }
        if ($contribution < $minimum) {
            throw new \DomainException('Košarica nedosahuje probni minimalni doprinos; prilagodite ponudu prije prihvata.');
        }
        foreach ($packages as $index => &$package) {
            $package['shipping_charge_minor'] = $index === 0 ? $shipping : 0;
            $package['cod_minor'] = $package['goods_minor'] + $package['shipping_charge_minor'];
            $package['reference_suffix'] = 'P' . ($index + 1);
        }
        unset($package);
        if (array_sum(array_column($packages, 'cod_minor')) !== $goods + $shipping) {
            throw new \LogicException('Pouzeće nije usklađeno.');
        }
        return ['mode' => $mode, 'goods_minor' => $goods, 'purchase_minor' => $cost, 'customer_shipping_minor' => $shipping, 'total_minor' => $goods + $shipping, 'shipping_cost_minor' => count($packages) * $config['shipping_minor'], 'pickup_minor' => $pickupCost, 'minimum_minor' => $minimum, 'contribution_minor' => $contribution, 'packages' => $packages, 'config_snapshot' => $config];
    }

    private static function package(string $location, array $lines, string $mode): array
    {
        return ['location_id' => $location, 'mode' => $mode, 'delivery_business_days' => $mode === 'direct' ? [1, 3] : [4, 5], 'lines' => $lines, 'goods_minor' => array_sum(array_map(static fn(array $line): int => $line['price_minor'] * $line['quantity'], $lines))];
    }
}

final class SupplierEngine
{
    public static function reserve(array &$state, string $reference, array $cart, array $config, int $now): array
    {
        if (!preg_match('/^[a-zA-Z0-9_-]{8,80}$/D', $reference) || !$cart) {
            throw new \InvalidArgumentException('Neispravna referenca ili prazna košarica.');
        }
        ksort($cart);
        $hash = hash('sha256', json_encode($cart, JSON_THROW_ON_ERROR));
        self::expire($state, $now);
        if (isset($state['reservations'][$reference])) {
            $old = $state['reservations'][$reference];
            if ($old['cart_hash'] !== $hash) {
                throw new \DomainException('Ista referenca ima drukčiju košaricu.');
            }
            if (in_array($old['status'], ['cancelled', 'expired'], true)) {
                throw new \DomainException('Rezervacija više nije aktivna; potrebna je nova ponuda.');
            }
            return $old;
        }
        $lines = [];
        foreach ($cart as $sku => $qty) {
            if (!is_int($qty) || $qty < 1 || $qty > 5 || !isset($state['catalogue'][$sku])) {
                throw new \InvalidArgumentException('Neispravan POC artikl ili količina (1–5).');
            }
            $source = $state['catalogue'][$sku];
            if ($source['quantity'] < $qty) {
                throw new \DomainException('Nema dovoljno simulirane zalihe.');
            }
            $lines[] = array_merge($source, ['sku' => $sku, 'quantity' => $qty]);
        }
        $plan = Planner::quote($lines, $config);
        foreach ($cart as $sku => $qty) {
            $state['catalogue'][$sku]['quantity'] -= $qty;
        }
        return $state['reservations'][$reference] = ['reference' => $reference, 'cart_hash' => $hash, 'cart' => $cart, 'status' => 'reserved', 'expires_at' => $now + 300, 'plan' => $plan, 'woo_order_id' => null, 'supplier_order_ids' => [], 'handover' => false];
    }

    public static function claim(array &$state, string $reference, int $now): void
    {
        self::expire($state, $now);
        if (!isset($state['reservations'][$reference])) {
            throw new \DomainException('Nepoznata rezervacija.');
        }
        $r = &$state['reservations'][$reference];
        if (!$r || $r['status'] !== 'reserved') {
            throw new \DomainException('Rezervacija se već obrađuje ili nije aktivna.');
        }
        $r['status'] = 'creating';
    }

    public static function commit(array &$state, string $reference, int $orderId, array $supplierIds): array
    {
        if (!isset($state['reservations'][$reference])) {
            throw new \DomainException('Nepoznata rezervacija.');
        }
        $r = &$state['reservations'][$reference];
        if (!$r || !in_array($r['status'], ['creating', 'committed'], true) || $orderId < 1) {
            throw new \DomainException('Nije dopušteno potvrditi rezervaciju.');
        }
        if ($r['status'] === 'committed' && ($r['woo_order_id'] !== $orderId || $r['supplier_order_ids'] !== $supplierIds)) {
            throw new \DomainException('Potvrda već postoji s drugim nalozima.');
        }
        $r['status'] = 'committed';
        $r['woo_order_id'] = $orderId;
        $r['supplier_order_ids'] = $supplierIds;
        return $r;
    }

    public static function cancel(array &$state, string $reference): array
    {
        if (!isset($state['reservations'][$reference])) {
            throw new \DomainException('Nepoznata rezervacija.');
        }
        $r = &$state['reservations'][$reference];
        if ($r['handover']) {
            throw new \DomainException('Predani paket nije moguće poništiti ovim POC otkazom.');
        }
        if (in_array($r['status'], ['cancelled', 'expired'], true)) {
            return $r;
        }
        if ($r['status'] === 'creating') {
            throw new \DomainException('Obrada je započela; potreban je kontroliran oporavak, bez dvostrukog povrata.');
        }
        self::restore($state, $r);
        $r['status'] = 'cancelled';
        return $r;
    }

    public static function expire(array &$state, int $now): void
    {
        foreach ($state['reservations'] as &$r) {
            if ($r['status'] === 'reserved' && $r['expires_at'] <= $now) {
                self::restore($state, $r);
                $r['status'] = 'expired';
            }
        }
        unset($r);
    }

    private static function restore(array &$state, array $reservation): void
    {
        foreach ($reservation['cart'] as $sku => $qty) {
            $state['catalogue'][$sku]['quantity'] += $qty;
        }
    }
}
