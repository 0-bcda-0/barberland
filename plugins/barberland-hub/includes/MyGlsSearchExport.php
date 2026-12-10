<?php
declare(strict_types=1);

namespace Barberland\Poc;

/** SearchExport is an operational parcel list. Importing it is a read-only preview. */
final class MyGlsSearchExport
{
    public const MAX_BYTES = 1000000;
    private const MAX_ROWS = 5000;
    private const COLUMNS = [
        'number' => 'Broj paketa',
        'status' => 'Status',
        'delivered_on' => 'Datum isporuke',
        'cod' => 'Iznos pouzeća',
        'currency' => 'Valuta pouzeća',
        'cod_reference' => 'Referenca pouzeća',
        'client_reference' => 'Referenca klijenta',
        'sender' => 'Ime pošiljatelja',
    ];

    public static function preview(string $contents, string $sender = 'Barberland'): array
    {
        $sender = trim($sender);
        if ($sender === '' || strlen($sender) > 160 || preg_match('/[\x00-\x1f\x7f]/', $sender)) {
            throw new \InvalidArgumentException('Unesi ime pošiljatelja kakvo je upisano u MyGLS.');
        }
        if ($contents === '' || strlen($contents) > self::MAX_BYTES) {
            throw new \InvalidArgumentException('Odaberi MyGLS CSV do 1 MB.');
        }
        $contents = self::utf8($contents);
        $stream = fopen('php://temp', 'w+b');
        if (!$stream) {
            throw new \RuntimeException('CSV se ne može otvoriti.');
        }
        try {
            if (fwrite($stream, $contents) !== strlen($contents) || !rewind($stream)) {
                throw new \RuntimeException('CSV se ne može pročitati.');
            }
            $header = array_map(static fn ($field): string => trim((string) $field), fgetcsv($stream, 0, ';', '"', '') ?: []);
            $indexes = self::indexes($header);
            return self::rows($stream, $indexes, count($header), $sender);
        } finally {
            fclose($stream);
        }
    }

    private static function utf8(string $contents): string
    {
        $contents = str_starts_with($contents, "\xEF\xBB\xBF") ? substr($contents, 3) : $contents;
        if (preg_match('//u', $contents)) {
            return $contents;
        }
        $utf8 = function_exists('iconv') ? @iconv('Windows-1250', 'UTF-8', $contents)
            : (function_exists('mb_convert_encoding') ? mb_convert_encoding($contents, 'UTF-8', 'Windows-1250') : false);
        if ($utf8 === false) {
            throw new \InvalidArgumentException('CSV treba biti u formatu UTF-8 ili Windows-1250.');
        }
        return $utf8;
    }

    private static function indexes(array $header): array
    {
        $indexes = [];
        foreach (self::COLUMNS as $key => $name) {
            $matches = array_keys($header, $name, true);
            if (count($matches) !== 1) {
                throw new \InvalidArgumentException('MyGLS CSV mora imati jedan stupac „' . $name . '”.');
            }
            $indexes[$key] = $matches[0];
        }
        return $indexes;
    }

    private static function rows(mixed $stream, array $indexes, int $width, string $sender): array
    {
        $matched = [];
        $scanned = 0;
        $duplicates = 0;
        $delivered = 0;
        $reportedCod = [];
        while (($fields = fgetcsv($stream, 0, ';', '"', '')) !== false) {
            if ($fields === [null]) {
                continue;
            }
            ++$scanned;
            // Some exporters omit the empty field after the final semicolon.
            if ($scanned > self::MAX_ROWS || count($fields) > $width || count($fields) <= max($indexes)) {
                throw new \InvalidArgumentException('Provjeri oblik CSV-a i koristi najviše 5000 redaka.');
            }
            $row = [];
            foreach ($indexes as $key => $index) {
                $row[$key] = trim((string) $fields[$index]);
            }
            if (self::isBarberlandReference($row['client_reference']) || self::isBarberlandReference($row['cod_reference'])) {
                $row['matched_by'] = 'reference';
            } elseif (strcasecmp($row['sender'], $sender) === 0) {
                $row['matched_by'] = 'sender';
            } else {
                continue;
            }
            if (!preg_match('/^\d{1,20}$/D', $row['number']) || $row['status'] === ''
                || ($row['currency'] !== '' && !preg_match('/^[A-Z]{3}$/D', $row['currency']))) {
                throw new \InvalidArgumentException('CSV sadrži neispravan GLS broj, status ili valutu.');
            }
            $row['cod_minor'] = $row['cod'] === '' ? 0 : Money::parse($row['cod']);
            if ($row['cod_minor'] > 0 && $row['currency'] === '') {
                throw new \InvalidArgumentException('Nedostaje valuta pouzeća.');
            }
            unset($row['cod']);
            $key = 'parcel-' . $row['number'];
            if (isset($matched[$key])) {
                if ($matched[$key] !== $row) {
                    throw new \InvalidArgumentException('Isti GLS broj u CSV-u ima različite podatke.');
                }
                ++$duplicates;
                continue;
            }
            if ($row['status'] === 'Delivered') {
                ++$delivered;
            }
            if ($row['cod_minor'] > 0) {
                $currency = $row['currency'];
                $reportedCod[$currency] = ($reportedCod[$currency] ?? 0) + $row['cod_minor'];
            }
            $matched[$key] = $row;
        }
        return [
            'rows' => array_values($matched), 'scanned' => $scanned, 'duplicates' => $duplicates,
            'delivered' => $delivered, 'reported_cod_minor' => $reportedCod,
        ];
    }

    private static function isBarberlandReference(string $reference): bool
    {
        return (bool) preg_match('/^BL-[A-Z0-9][A-Z0-9-]{0,16}$/iD', $reference);
    }
}
