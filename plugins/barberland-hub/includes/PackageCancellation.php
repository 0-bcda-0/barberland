<?php
declare(strict_types=1);

namespace Barberland\Poc;

/**
 * Self-service cancellation of one package before handover.
 *
 * The rule is deliberately narrow for the pilot: the remaining packages keep their
 * COD amounts and labels. A change that would move or add the customer's shipping
 * charge needs Barberland's confirmation and is refused here.
 */
final class PackageCancellation
{
    public static function package(array $job, string $suffix): array
    {
        foreach ($job['plan']['packages'] ?? [] as $package) {
            if ($package['reference_suffix'] === $suffix) {
                return $package;
            }
        }
        throw new \DomainException('Paket ne pripada ovoj narudžbi.');
    }

    /** Supplier parts whose goods travel in the package. */
    public static function parts(array $job, string $suffix): array
    {
        $parts = [];
        foreach (self::package($job, $suffix)['lines'] as $line) {
            $parts[$line['supplier_id']] = true;
        }
        $parts = array_keys($parts);
        sort($parts);
        foreach ($job['plan']['packages'] as $package) {
            if ($package['reference_suffix'] === $suffix) {
                continue;
            }
            foreach ($package['lines'] as $line) {
                if (in_array($line['supplier_id'], $parts, true)) {
                    throw new \DomainException('Dobavljačev nalog dijeli više paketa; otkaz ide kroz Barberland.');
                }
            }
        }
        return $parts;
    }

    public static function active(array $job): array
    {
        $active = [];
        foreach ($job['shipments'] ?? [] as $suffix => $shipment) {
            $cancellation = $job['package_cancellations'][$suffix]['status'] ?? null;
            if ($shipment['status'] !== 'void' && ($cancellation === null || $cancellation === 'refused')) {
                $active[] = $suffix;
            }
        }
        return $active;
    }

    /** Explain why a package cannot be cancelled by the customer, or return null. */
    public static function refusal(array $job, string $suffix): ?string
    {
        if (($job['status'] ?? '') !== 'committed' || !isset($job['shipments'][$suffix])) {
            return 'Paket nije dostupan za otkaz.';
        }
        if (isset($job['package_cancellations'][$suffix])) {
            return 'Otkaz ovog paketa već je zatražen.';
        }
        if ($job['shipments'][$suffix]['status'] !== 'prepared') {
            return 'Paket je predan ili zatvoren; za povrat se javi Barberlandu.';
        }
        try {
            $package = self::package($job, $suffix);
            $parts = self::parts($job, $suffix);
        } catch (\DomainException $error) {
            return $error->getMessage();
        }
        foreach ($parts as $part) {
            if (!empty($job['parts'][$part]['handover'])) {
                return 'Dobavljač je već predao robu za ovaj paket.';
            }
        }
        $remaining = array_values(array_diff(self::active($job), [$suffix]));
        if (!$remaining) {
            return 'Za zadnji paket otkaži cijelu narudžbu.';
        }
        if ($package['shipping_charge_minor'] !== 0) {
            return 'Paket nosi naplatu dostave; promjenu potvrđuje Barberland.';
        }
        if ($job['plan']['customer_shipping_minor'] === 0) {
            $goods = 0;
            foreach ($remaining as $other) {
                $goods += self::package($job, $other)['goods_minor'];
            }
            if ($goods <= $job['plan']['config_snapshot']['free_above_minor']) {
                return 'Ostatak bi izgubio besplatnu dostavu; promjenu potvrđuje Barberland.';
            }
        }
        return null;
    }

    public static function request(array &$job, string $suffix, string $requestId): array
    {
        if (!preg_match('/^[a-zA-Z0-9_-]{8,100}$/D', $requestId)) {
            throw new \InvalidArgumentException('Neispravan zahtjev za otkaz paketa.');
        }
        $existing = $job['package_cancellations'][$suffix] ?? null;
        if ($existing !== null) {
            if ($existing['request_id'] !== $requestId) {
                throw new \DomainException('Otkaz ovog paketa već je zatražen.');
            }
            return $existing;
        }
        $reason = self::refusal($job, $suffix);
        if ($reason !== null) {
            throw new \DomainException($reason);
        }
        $package = self::package($job, $suffix);
        return $job['package_cancellations'][$suffix] = [
            'request_id' => $requestId, 'status' => 'cancelling', 'parts' => self::parts($job, $suffix),
            'goods_minor' => $package['goods_minor'], 'cod_minor' => $package['cod_minor'],
        ];
    }

    public static function pending(array $job): array
    {
        return array_keys(array_filter($job['package_cancellations'] ?? [],
            static fn (array $cancellation): bool => $cancellation['status'] === 'cancelling'));
    }

    /** Finish after every affected supplier released its order. */
    public static function complete(array &$job, string $suffix, array $released): array
    {
        $cancellation = &$job['package_cancellations'][$suffix];
        if (!$cancellation) {
            throw new \DomainException('Otkaz paketa nije zatražen.');
        }
        if (in_array($cancellation['status'], ['cancelled', 'conflict'], true)) {
            return $cancellation;
        }
        if ($cancellation['status'] !== 'cancelling') {
            throw new \DomainException('Svi dobavljači moraju potvrditi otkaz paketa.');
        }
        if ($job['shipments'][$suffix]['status'] !== 'prepared') {
            // Physical truth arrived first: GLS scanned the label while the cancellation was pending.
            // Persist the alarm instead of throwing, so the transaction keeps it for manual review.
            // Orders released before the scan was seen stay released; the rest stay active with their stock.
            $cancellation['status'] = 'conflict';
            $cancellation['released'] = array_values($released);
            foreach ($released as $part) {
                $job['parts'][$part]['cancelled'] = true;
            }
            $cancellation['reason'] = $released
                ? 'GLS je skenirao paket nakon što je dobavljač oslobodio robu; provjeri zalihu i pošiljku ručno.'
                : 'GLS je skenirao paket prije oslobađanja robe; dobavljačev nalog ostaje aktivan.';
            return $cancellation;
        }
        if ($released !== $cancellation['parts']) {
            throw new \DomainException('Svi dobavljači moraju potvrditi otkaz paketa.');
        }
        $cancellation['status'] = 'cancelled';
        $job['shipments'][$suffix]['status'] = 'void';
        foreach ($cancellation['parts'] as $part) {
            $job['parts'][$part]['cancelled'] = true;
        }
        self::assertCod($job);
        return $cancellation;
    }

    /** Packages that need manual review: a scan during the cancellation or after it was completed. */
    public static function conflicts(array $job): array
    {
        return array_keys(array_filter($job['package_cancellations'] ?? [],
            static fn (array $cancellation): bool => $cancellation['status'] === 'conflict' || isset($cancellation['late_scan'])));
    }

    /** The supplier refused because the goods were handed over meanwhile. */
    public static function refuse(array &$job, string $suffix, string $reason): array
    {
        $cancellation = &$job['package_cancellations'][$suffix];
        if (!$cancellation || $cancellation['status'] !== 'cancelling') {
            throw new \DomainException('Otkaz paketa nije u tijeku.');
        }
        $cancellation['status'] = 'refused';
        $cancellation['reason'] = $reason;
        return $cancellation;
    }

    /** Open COD of active packages plus cancelled COD always equals the original order total. */
    public static function assertCod(array $job): void
    {
        $open = $cancelled = 0;
        foreach ($job['shipments'] ?? [] as $suffix => $shipment) {
            if (($job['package_cancellations'][$suffix]['status'] ?? '') === 'cancelled') {
                $cancelled += $shipment['cod_minor'];
            } elseif ($shipment['status'] !== 'void') {
                $open += $shipment['cod_minor'];
            }
        }
        if ($job['status'] === 'committed' && $open + $cancelled !== $job['plan']['total_minor']) {
            throw new \LogicException('Pouzeće paketa nije usklađeno nakon otkaza.');
        }
    }

    public static function openCod(array $job): int
    {
        $open = 0;
        foreach ($job['shipments'] ?? [] as $suffix => $shipment) {
            if ($shipment['status'] !== 'void') {
                $open += $shipment['cod_minor'];
            }
        }
        return $open;
    }
}
