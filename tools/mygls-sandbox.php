<?php
declare(strict_types=1);

use Barberland\Poc\MyGlsPilot;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/../plugins/barberland-supplier/includes/Domain.php';
require __DIR__ . '/../plugins/barberland-hub/includes/MyGlsPilot.php';

function writePrivate(string $path, string $contents): void
{
    $temporary = tempnam(dirname($path), '.mygls-');
    if ($temporary === false) {
        throw new RuntimeException('Ne mogu stvoriti privremenu pilot datoteku.');
    }
    try {
        $file = fopen($temporary, 'wb');
        if (!$file) {
            throw new RuntimeException('Ne mogu otvoriti pilot datoteku.');
        }
        try {
            if (fwrite($file, $contents) !== strlen($contents) || !fflush($file) || !fsync($file)) {
                throw new RuntimeException('Ne mogu spremiti cjelovitu pilot datoteku.');
            }
        } finally {
            fclose($file);
        }
        if (!rename($temporary, $path)) {
            throw new RuntimeException('Ne mogu dovršiti spremanje pilota.');
        }
    } finally {
        if (is_file($temporary)) {
            unlink($temporary);
        }
    }
}

function sandboxRequest(string $method, #[SensitiveParameter] string $body): array
{
    if (!in_array($method, ['PrepareLabels', 'GetPrintedLabels', 'GetParcelStatuses', 'DeleteLabels'], true)) {
        throw new LogicException('Nepodržana operacija MyGLS pilota.');
    }
    $context = stream_context_create([
        'http' => [
            'method' => 'POST', 'header' => "Content-Type: application/json\r\nAccept: application/json",
            'content' => $body, 'timeout' => 20, 'follow_location' => 0, 'max_redirects' => 0, 'ignore_errors' => true,
        ],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);
    $raw = @file_get_contents('https://api.test.mygls.hr/ParcelService.svc/json/' . $method, false, $context, 0, 9000000);
    $status = $http_response_header[0] ?? '';
    if ($raw === false || !preg_match('~^HTTP/\S+ 200(?: |$)~', $status)) {
        throw new RuntimeException('MyGLS testni API nije potvrdio operaciju ' . $method . '. Provjeri stanje u portalu.');
    }
    $decoded = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($decoded)) {
        throw new RuntimeException('Neispravan MyGLS odgovor.');
    }
    return $decoded;
}

function readPilotInput(string $path, int $limit): array
{
    $data = file_get_contents($path, false, null, 0, $limit + 1);
    if ($data === false || strlen($data) > $limit) {
        throw new RuntimeException('Pilot datoteka nije dostupna ili je prevelika.');
    }
    $decoded = json_decode($data, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($decoded)) {
        throw new InvalidArgumentException('Pilot datoteka mora sadržavati JSON objekt.');
    }
    return $decoded;
}

try {
    umask(0077);
    [$command, $dir, $ref, $arg] = array_pad(array_slice($argv, 1), 4, '');
    $commands = ['prepare' => 5, 'pdf' => 5, 'tracking' => 4, 'withdraw' => 4, 'status' => 4];
    if (($commands[$command] ?? 0) !== $argc || !preg_match('/^BLTEST-[A-Z0-9]{6,20}$/D', $ref)) {
        throw new InvalidArgumentException('Uporaba: php tools/mygls-sandbox.php prepare|pdf|tracking|withdraw|status PRIVATNA_MAPA BLTEST-REFERENCA [JSON ili pozicija 1–4]');
    }
    $dir = realpath($dir);
    $repo = realpath(__DIR__ . '/..');
    if (!$dir || !is_dir($dir) || $dir === $repo || str_starts_with($dir, $repo . DIRECTORY_SEPARATOR)
        || (fileperms($dir) & 0077) !== 0) {
        throw new InvalidArgumentException('Koristi privatnu mapu (0700) izvan repozitorija.');
    }
    $lock = fopen($dir . '/' . $ref . '.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) {
        throw new RuntimeException('Ne mogu zaključati lokalni zapis paketa.');
    }
    $path = $dir . '/' . $ref . '.json';
    $state = is_file($path) ? readPilotInput($path, 12000000) : [];
    if ($state && ($state['reference'] ?? null) !== $ref) {
        throw new RuntimeException('Pilot zapis ne odgovara traženoj referenci.');
    }
    if ($command !== 'status') {
        $client = filter_var(getenv('BL_MYGLS_TEST_CLIENT'), FILTER_VALIDATE_INT);
        $pilot = new MyGlsPilot($client ?: 0, (string) getenv('BL_MYGLS_TEST_USER'), (string) getenv('BL_MYGLS_TEST_PASSWORD'),
            sandboxRequest(...), static fn(array $value) => writePrivate($path, json_encode($value, JSON_THROW_ON_ERROR)));
        if ($command === 'prepare') {
            $input = realpath($arg);
            if (!$input || !is_file($input) || !str_starts_with($input, $dir . DIRECTORY_SEPARATOR)) {
                throw new InvalidArgumentException('Datoteka paketa mora biti unutar privatne pilot mape.');
            }
            $state = $pilot->prepare($ref, readPilotInput($input, 16384), $state);
        } elseif ($command === 'pdf') {
            if (!preg_match('/^[1-4]$/D', $arg)) {
                throw new InvalidArgumentException('Pozicija ispisa mora biti 1–4.');
            }
            $pdf = $dir . '/' . $ref . '-A4-' . $arg . '.pdf';
            writePrivate($pdf, $pilot->pdf($state, (int) $arg));
            echo $pdf, PHP_EOL;
            exit(0);
        } elseif ($command === 'tracking') {
            echo json_encode($pilot->tracking($state), JSON_THROW_ON_ERROR), PHP_EOL;
            exit(0);
        } elseif ($command === 'withdraw') {
            $state = $pilot->withdraw($state);
            for ($position = 1; $position <= 4; $position++) {
                $pdf = $dir . '/' . $ref . '-A4-' . $position . '.pdf';
                if (is_file($pdf) && !unlink($pdf)) {
                    throw new RuntimeException('GLS je potvrdio povlačenje. Ukloni staru lokalnu kopiju PDF-a.');
                }
            }
        }
    }
    echo json_encode(array_intersect_key($state, array_fill_keys(['reference', 'status', 'parcel_id', 'parcel_number', 'cod_minor'], true)) ?: ['status' => 'not_started'], JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
