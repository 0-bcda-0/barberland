<?php
declare(strict_types=1);

namespace Barberland\Poc;

/**
 * Hub-initiated work with suppliers after confirmation: deliver labels, read
 * handovers and release cancelled packages. Every call goes Hub -> supplier.
 */
final class SupplierLink
{
    /** Direct packages carry exactly one supplier order. */
    public static function directParts(array $job): array
    {
        $parts = [];
        foreach ($job['plan']['packages'] ?? [] as $package) {
            if ($package['mode'] !== 'direct') {
                continue;
            }
            $suppliers = array_unique(array_column($package['lines'], 'supplier_id'));
            if (count($suppliers) === 1) {
                $parts[reset($suppliers)] = $package['reference_suffix'];
            }
        }
        return $parts;
    }

    public static function needsWork(array $job): bool
    {
        if (($job['status'] ?? '') !== 'committed') {
            return false;
        }
        if (PackageCancellation::pending($job) || self::pendingRefunds($job)) {
            return true;
        }
        foreach ($job['parts'] as $id => $part) {
            $shipment = $job['shipments'][self::suffixOf($job, $id)] ?? null;
            if (!empty($part['cancelled']) || !$shipment || $shipment['status'] !== 'prepared') {
                continue;
            }
            if (empty($part['handover']) || (isset(self::directParts($job)[$id]) && empty($part['label']))) {
                return true;
            }
        }
        return false;
    }

    public static function suffixOf(array $job, string $supplier): string
    {
        foreach ($job['plan']['packages'] as $package) {
            if (in_array($supplier, array_column($package['lines'], 'supplier_id'), true)) {
                return $package['reference_suffix'];
            }
        }
        throw new \DomainException('Dobavljač nema paket u ovoj narudžbi.');
    }

    public static function pendingRefunds(array $job): array
    {
        if (empty($job['checkout_order_id'])) {
            return [];
        }
        return array_keys(array_filter($job['package_cancellations'] ?? [],
            static fn (array $cancellation): bool => $cancellation['status'] === 'cancelled' && empty($cancellation['refund_id'])));
    }

    public static function run(HubApi $hub, LocalSupplierClient $supplier, array $job): void
    {
        $ref = $job['reference'];
        foreach (PackageCancellation::pending($job) as $suffix) {
            self::releasePackage($hub, $supplier, $ref, $suffix);
        }
        $job = $hub->job($ref);
        foreach (self::pendingRefunds($job) as $suffix) {
            $hub->refundPackage($ref, $suffix);
        }
        $job = $hub->job($ref);
        foreach (self::directParts($job) as $id => $suffix) {
            $part = $job['parts'][$id];
            $shipment = $job['shipments'][$suffix] ?? null;
            if (empty($part['label']) && empty($part['cancelled']) && $shipment && $shipment['status'] === 'prepared'
                && !isset($job['package_cancellations'][$suffix])) {
                self::pushLabel($hub, $supplier, $job, $id, $suffix);
            }
        }
        $job = $hub->job($ref);
        foreach ($job['parts'] as $id => $part) {
            $shipment = $job['shipments'][self::suffixOf($job, $id)] ?? null;
            if (empty($part['handover']) && empty($part['cancelled']) && ($shipment['status'] ?? '') === 'prepared') {
                $record = $supplier->request('GET', 'reservation/' . $part['reference'], null, $id);
                if (!empty($record['handover']) && is_int($record['handover']['at'] ?? null)) {
                    $hub->recordHandover($ref, $id, $record['handover']);
                }
            }
        }
    }

    private static function pushLabel(HubApi $hub, LocalSupplierClient $supplier, array $job, string $id, string $suffix): void
    {
        $shipment = $job['shipments'][$suffix];
        $pdfs = [];
        foreach ([1, 2, 3, 4] as $position) {
            $pdfs[(string) $position] = base64_encode(ShipmentSimulation::labelPdf([$suffix => $shipment], $position));
        }
        $result = $supplier->request('POST', 'label', [
            'reference' => $job['parts'][$id]['reference'], 'client_reference' => $shipment['client_reference'],
            'parcel_number' => $shipment['number'], 'cod_minor' => $shipment['cod_minor'], 'pdf_base64' => $pdfs,
        ], $id);
        if (($result['label']['client_reference'] ?? null) !== $shipment['client_reference']) {
            throw new \RuntimeException('Supplier did not store the label.');
        }
        $hub->recordLabel($job['reference'], $id, $shipment['client_reference']);
    }

    private static function releasePackage(HubApi $hub, LocalSupplierClient $supplier, string $ref, string $suffix): void
    {
        $job = $hub->job($ref);
        $released = [];
        foreach ($job['package_cancellations'][$suffix]['parts'] as $id) {
            // GLS truth wins over a pending cancellation: once the parcel is scanned, the supplier keeps
            // its order and stock. Re-read before every release so a scan recorded meanwhile stops the rest.
            if ($hub->job($ref)['shipments'][$suffix]['status'] !== 'prepared') {
                $hub->completePackageCancellation($ref, $suffix, $released);
                return;
            }
            try {
                $result = $supplier->request('POST', 'cancel', ['reference' => $job['parts'][$id]['reference']], $id);
                if (($result['status'] ?? '') !== 'cancelled') {
                    throw new \RuntimeException('Supplier did not release the package.');
                }
            } catch (LocalSupplierConflict $error) {
                if ($error->getMessage() !== 'Package already handed over.') {
                    throw $error;
                }
                $hub->refusePackageCancellation($ref, $suffix, 'Dobavljač je već predao robu.', $released);
                return;
            }
            $released[] = $id;
        }
        $hub->completePackageCancellation($ref, $suffix, $released);
    }
}
