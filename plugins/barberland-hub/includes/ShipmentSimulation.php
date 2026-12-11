<?php
declare(strict_types=1);

namespace Barberland\Poc;

final class ShipmentSimulation
{
    public const STATUS_LABELS = [
        'prepared' => 'Pripremljeno', 'in_transit' => 'U dostavi', 'delivered' => 'Dostavljeno',
        'returned' => 'Vraćeno', 'void' => 'Poništeno',
    ];

    private const NEXT = [
        'prepared' => ['in_transit'],
        'in_transit' => ['delivered', 'returned'],
        'delivered' => ['returned'],
    ];

    public static function clientReference(int $orderId, string $suffix): string
    {
        $reference = 'BL-' . $orderId . '-' . substr($suffix, 1);
        if ($orderId < 1 || !preg_match('/^P[1-9][0-9]*$/D', $suffix) || strlen($reference) > 20) {
            throw new \DomainException('Za paket se ne može izraditi GLS referenca klijenta do 20 znakova.');
        }
        return $reference;
    }

    public static function prepare(array &$job, int $wooTotal): array
    {
        if ($job['status'] !== 'committed') {
            throw new \DomainException('Pošiljke se pripremaju nakon potvrde narudžbe.');
        }

        $packages = $job['plan']['packages'];
        if (!$packages || $wooTotal !== $job['plan']['total_minor'] || array_sum(array_column($packages, 'cod_minor')) !== $wooTotal) {
            throw new \DomainException('Zbroj pouzeća mora odgovarati Woo narudžbi.');
        }
        if (isset($job['shipments'])) {
            return $job['shipments'];
        }

        foreach ($packages as $package) {
            $suffix = $package['reference_suffix'];
            $job['shipments'][$suffix] = [
                'number' => 'TEST-BL-' . $job['woo_order_id'] . '-' . $suffix,
                'client_reference' => self::clientReference($job['woo_order_id'], $suffix),
                'mode' => $package['mode'],
                'location' => $package['location_id'],
                'cod_minor' => $package['cod_minor'],
                'status' => 'prepared',
                'events' => ['prepared' => 'prepared'],
            ];
        }
        return $job['shipments'];
    }

    public static function track(array &$job, string $suffix, string $eventId, string $status): array
    {
        if ($job['status'] !== 'committed' || !isset($job['shipments'][$suffix])) {
            throw new \DomainException('Paket nije dostupan za praćenje.');
        }
        $shipment = &$job['shipments'][$suffix];
        if (isset($shipment['events'][$eventId])) {
            if ($shipment['events'][$eventId] !== $status) {
                throw new \DomainException('Ista referenca događaja ima drugi status.');
            }
            return $shipment;
        }
        if ($shipment['status'] === 'void' && ($job['package_cancellations'][$suffix]['status'] ?? '') === 'cancelled'
            && in_array($status, ['in_transit', 'delivered', 'returned'], true)) {
            // GLS saw a package that was already cancelled and released. Keep the cancellation and the
            // refund as they are, record the scan and show the conflict for manual review.
            $shipment['events'][$eventId] = $status;
            $job['package_cancellations'][$suffix]['late_scan'] ??= ['event_id' => $eventId, 'status' => $status];
            return $shipment;
        }
        if (!in_array($status, self::NEXT[$shipment['status']] ?? [], true)) {
            throw new \DomainException('Nedopušten prijelaz statusa paketa.');
        }
        $shipment['status'] = $status;
        $shipment['events'][$eventId] = $status;
        return $shipment;
    }

    public static function hasHandover(array $job): bool
    {
        foreach ($job['parts'] ?? [] as $part) {
            if (!empty($part['handover'])) {
                return true;
            }
        }
        foreach ($job['shipments'] ?? [] as $shipment) {
            if (in_array($shipment['status'], ['in_transit', 'delivered', 'returned'], true)) {
                return true;
            }
        }
        return false;
    }

    /** Labels that can still go on a box: cancelled (void) packages are left out of every A4 sheet. */
    public static function printable(array $job): array
    {
        $printable = [];
        foreach ($job['shipments'] ?? [] as $suffix => $shipment) {
            if ($shipment['status'] !== 'void') {
                $shipment['client_reference'] ??= self::clientReference($job['woo_order_id'], $suffix);
                $printable[$suffix] = $shipment;
            }
        }
        return $printable;
    }

    public static function labelPdf(array $shipments, int $position): string
    {
        if ($position < 1 || $position > 4 || !$shipments) {
            throw new \InvalidArgumentException('Odaberite početnu poziciju od 1 do 4.');
        }
        $sheets = [];
        foreach (array_values($shipments) as $index => $shipment) {
            $slot = $index + $position - 1;
            $sheet = intdiv($slot, 4);
            $x = 20 + ($slot % 2) * 295;
            $y = 820 - (intdiv($slot % 4, 2) * 420);
            $lines = [
                ['SIMULACIJA - NE SLATI', 15],
                [$shipment['number'], 13],
                ['Pouzece: ' . Money::decimal($shipment['cod_minor']) . ' EUR', 13],
                ['Ruta: ' . $shipment['location'], 10],
            ];
            if (isset($shipment['client_reference'])) {
                $lines[] = ['GLS referenca: ' . $shipment['client_reference'], 10];
            }
            $sheets[$sheet] = ($sheets[$sheet] ?? '') . sprintf("0.6 w %d %d 260 155 re S\n", $x - 5, $y - 162);
            foreach ($lines as $offset => [$line, $size]) {
                $safe = strtr(preg_replace('/[^\x20-\x7e]/', '?', $line), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
                $sheets[$sheet] .= sprintf("BT /F1 %d Tf %d %d Td (%s) Tj ET\n", $size, $x, $y - 27 - 24 * $offset, $safe);
            }
        }

        $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => '', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
        $kids = [];
        foreach ($sheets as $commands) {
            $page = count($objects) + 1;
            $stream = $page + 1;
            $kids[] = $page . ' 0 R';
            $objects[$page] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents {$stream} 0 R >>";
            $objects[$stream] = '<< /Length ' . strlen($commands) . " >>\nstream\n" . $commands . 'endstream';
        }
        $objects[2] = '<< /Type /Pages /Count ' . count($kids) . ' /Kids [' . implode(' ', $kids) . '] >>';
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$object}\nendobj\n";
        }
        $xref = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        return $pdf . "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
