<?php
declare(strict_types=1);

namespace Barberland\Poc;

/** Reconcile a verified deposit to existing local shipment references in integer cents. */
final class CodRemittance
{
    private const MAX_ENTRIES = 100;
    private const FIELDS = ['parcel_number', 'gross_minor', 'fee_minor', 'net_minor'];

    public static function readCsv(string $contents): array
    {
        if (strlen($contents) > 16000) {
            throw new \InvalidArgumentException('CSV prelazi dopuštenu veličinu.');
        }
        $lines = preg_split('/\r\n|\n|\r/', rtrim($contents, "\r\n"));
        if (str_getcsv($lines[0], ',', '"', '') !== self::FIELDS || count($lines) < 2 || count($lines) > self::MAX_ENTRIES + 1) {
            throw new \InvalidArgumentException('CSV mora imati propisana četiri stupca i do 100 paketa.');
        }
        $entries = [];
        foreach (array_slice($lines, 1) as $line) {
            $values = str_getcsv($line, ',', '"', '');
            if (count($values) !== count(self::FIELDS)) {
                throw new \InvalidArgumentException('Red CSV-a mora imati četiri vrijednosti.');
            }
            $entry = array_combine(self::FIELDS, $values);
            foreach (array_slice(self::FIELDS, 1) as $field) {
                if (!is_string($entry[$field]) || !preg_match('/^\d{1,8}$/D', $entry[$field])) {
                    throw new \InvalidArgumentException('Iznose u CSV-u unesi kao cijele brojeve centi.');
                }
                $entry[$field] = (int) $entry[$field];
            }
            $entries[] = $entry;
        }
        return $entries;
    }

    public static function validate(array $body): array
    {
        $reference = Protocol::reference($body['reference'] ?? null);
        $date = $body['received_on'] ?? '';
        $net = $body['net_minor'] ?? null;
        $input = $body['entries'] ?? null;
        $day = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
            ? \DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
        if (!$day || $day->format('Y-m-d') !== $date || !is_int($net) || $net < 1
            || !is_array($input) || !$input || count($input) > self::MAX_ENTRIES) {
            throw new \InvalidArgumentException('Provjeri datum, neto doznaku i popis paketa.');
        }

        $entries = [];
        foreach ($input as $line) {
            $parcel = $line['parcel_number'] ?? '';
            $gross = $line['gross_minor'] ?? null;
            $fee = $line['fee_minor'] ?? null;
            $paid = $line['net_minor'] ?? null;
            if (!is_string($parcel) || !preg_match('/^(?:TEST-BL-[1-9]\d{0,14}-P[1-9]\d{0,2}|\d{1,20})$/D', $parcel)
                || !is_int($gross) || $gross < 1 || $gross > 99999999 || !is_int($fee) || $fee < 0
                || !is_int($paid) || $paid < 0 || $gross - $fee !== $paid || isset($entries[$parcel])) {
                throw new \InvalidArgumentException('Provjeri jedinstveni broj paketa i odnos bruto, odbitka i neto iznosa.');
            }
            $entries[$parcel] = ['gross_minor' => $gross, 'fee_minor' => $fee, 'net_minor' => $paid];
        }
        if (array_sum(array_column($entries, 'net_minor')) !== $net) {
            throw new \InvalidArgumentException('Neto iznosi po paketima moraju odgovarati doznaci.');
        }
        ksort($entries);
        return ['reference' => $reference, 'received_on' => $date, 'net_minor' => $net, 'entries' => $entries];
    }

    public static function post(array &$state, array $remittance): array
    {
        $reference = $remittance['reference'];
        $previous = $state['cod_remittances'][$reference] ?? null;
        if ($previous !== null) {
            if ($previous !== $remittance) {
                throw new \DomainException('Ta doznaka je već evidentirana s drugim podacima.');
            }
            return $previous;
        }

        $locations = [];
        foreach ($state['jobs'] as $jobReference => $job) {
            foreach ($job['shipments'] ?? [] as $suffix => $shipment) {
                foreach ([$shipment['number'], $shipment['gls_parcel_number'] ?? ''] as $number) {
                    if (!isset($remittance['entries'][$number])) {
                        continue;
                    }
                    if (isset($locations[$number])) {
                        throw new \DomainException('Broj paketa nije jednoznačan.');
                    }
                    $locations[$number] = [$jobReference, $suffix];
                }
            }
        }
        $seenShipments = [];
        foreach ($remittance['entries'] as $number => $line) {
            if (!isset($locations[$number])) {
                throw new \DomainException('Jedan od paketa nema Barberland zapis.');
            }
            [$jobReference, $suffix] = $locations[$number];
            $shipment = $state['jobs'][$jobReference]['shipments'][$suffix];
            if (isset($seenShipments[$jobReference][$suffix])
                || $state['jobs'][$jobReference]['status'] !== 'committed' || isset($shipment['remittance'])
                || !in_array('delivered', $shipment['events'], true) || $line['gross_minor'] !== $shipment['cod_minor']) {
                throw new \DomainException('Provjeri isporuku, planirano pouzeće i prethodnu doznaku za paket ' . $number . '.');
            }
            $seenShipments[$jobReference][$suffix] = true;
        }
        foreach ($remittance['entries'] as $number => $line) {
            [$jobReference, $suffix] = $locations[$number];
            $state['jobs'][$jobReference]['shipments'][$suffix]['remittance'] = $line + [
                'reference' => $reference, 'received_on' => $remittance['received_on'],
            ];
        }
        return $state['cod_remittances'][$reference] = $remittance;
    }
}
