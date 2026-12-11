<?php
declare(strict_types=1);

namespace Barberland\Poc;

final class MyGlsTrackingImport
{
    /** Apply parsed SearchExport rows inside the Hub repository transaction. */
    public static function apply(array &$state, array $rows): array
    {
        $byReference = [];
        $byNumber = [];
        foreach ($state['jobs'] as $jobReference => $job) {
            foreach ($job['shipments'] ?? [] as $suffix => $shipment) {
                $reference = $shipment['client_reference'] ?? ShipmentSimulation::clientReference($job['woo_order_id'], $suffix);
                $location = [$jobReference, $suffix];
                $number = $shipment['gls_parcel_number'] ?? null;
                if (isset($byReference[$reference]) || ($number !== null && isset($byNumber[$number]))) {
                    throw new \DomainException('GLS referenca ili broj paketa u Barberlandu nije jednoznačan.');
                }
                $byReference[$reference] = $location;
                if ($number !== null) {
                    $byNumber[$number] = $location;
                }
            }
        }

        $summary = ['linked' => 0, 'updated' => 0, 'unmatched' => 0, 'unmapped' => 0, 'conflicts' => 0];
        foreach ($rows as $row) {
            $reference = $row['client_reference'];
            $number = $row['number'];
            $location = $byReference[$reference] ?? null;
            if (isset($byNumber[$number]) && $byNumber[$number] !== $location) {
                throw new \DomainException('GLS broj ' . $number . ' već pripada drugom paketu.');
            }
            if ($location === null) {
                ++$summary['unmatched'];
                continue;
            }
            [$jobReference, $suffix] = $location;
            $job = &$state['jobs'][$jobReference];
            $shipment = &$job['shipments'][$suffix];
            $cancelled = ($job['package_cancellations'][$suffix]['status'] ?? '') === 'cancelled';
            if ($job['status'] !== 'committed' || ($shipment['status'] === 'void' && !$cancelled)
                || ($shipment['gls_parcel_number'] ?? $number) !== $number
                || $shipment['cod_minor'] !== $row['cod_minor']
                || ($row['currency'] !== 'EUR' && !($row['currency'] === '' && $row['cod_minor'] === 0))) {
                throw new \DomainException('Provjeri broj paketa, status i planirano pouzeće za ' . $reference . '.');
            }
            ++$summary['linked'];
            $before = $shipment;
            $shipment['client_reference'] = $reference;
            $shipment['gls_parcel_number'] = $number;
            $byNumber[$number] = $location;
            $status = $row['status'];
            if ($shipment['status'] === 'void') {
                // A cancelled package that GLS still moves: keep the cancellation, flag it for review.
                if ($status === 'Delivered' || $status === 'DeliveryInProgress') {
                    $hadScan = isset($job['package_cancellations'][$suffix]['late_scan']);
                    ShipmentSimulation::track($job, $suffix, 'mygls-' . $number . '-after-cancel', 'in_transit');
                    $summary['conflicts'] += $hadScan ? 0 : 1;
                }
            } elseif ($status === 'Delivered' || $status === 'DeliveryInProgress') {
                if ($shipment['status'] === 'prepared') {
                    ShipmentSimulation::track($job, $suffix, 'mygls-' . $number . '-handover', 'in_transit');
                }
                if ($status === 'Delivered' && $shipment['status'] === 'in_transit') {
                    ShipmentSimulation::track($job, $suffix, 'mygls-' . $number . '-delivered', 'delivered');
                }
            } elseif ($status !== 'BeforeDelivery') {
                ++$summary['unmapped'];
            }
            if ($shipment !== $before) {
                ++$summary['updated'];
            }
            unset($shipment, $job);
        }
        return $summary;
    }
}
