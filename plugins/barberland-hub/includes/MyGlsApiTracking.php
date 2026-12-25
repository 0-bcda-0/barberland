<?php
declare(strict_types=1);

namespace Barberland\Poc;

/**
 * Reads parcel statuses from the MyGLS API and turns them into rows for MyGlsTrackingImport.
 *
 * GLS has no webhooks, so the Hub asks. GetParcelList (by print date) binds a Barberland client
 * reference to the GLS parcel number, and GetParcelListStatuses (at most 100 numbers per call)
 * returns the status history. The API carries no COD amount and no price.
 */
final class MyGlsApiTracking
{
    public const BATCH = 100;
    /** GLS Appendix G: 51 and 52 mean "data entered", not yet handed over. */
    private const NOT_HANDED_OVER = [51, 52];
    // Only codes exercised in the local contract; unknown codes are not proof of handover.
    private const HANDED_OVER = [1, 2, 4];
    private const DELIVERED = [5, 54, 55, 58];
    private const RETURNED = [23, 40];

    private \Closure $transport;
    private array $credentials;

    public function __construct(
        private int $client,
        string $username,
        #[\SensitiveParameter] string $password,
        callable $transport
    ) {
        if ($client < 1 || !filter_var($username, FILTER_VALIDATE_EMAIL) || $password === '') {
            throw new \InvalidArgumentException('Potreban je MyGLS ClientNumber i API korisnik.');
        }
        $this->credentials = [
            'Username' => $username,
            'Password' => array_values(unpack('C*', hash('sha512', $password, true))),
        ];
        $this->transport = \Closure::fromCallable($transport);
    }

    /** Statuses that still need GLS: open packages, and cancelled ones GLS might still move. */
    public static function watched(array $jobs): array
    {
        $watched = [];
        foreach ($jobs as $ref => $job) {
            if (($job['status'] ?? '') !== 'committed') {
                continue;
            }
            foreach ($job['shipments'] ?? [] as $suffix => $shipment) {
                $cancellation = $job['package_cancellations'][$suffix] ?? [];
                $open = in_array($shipment['status'], ['prepared', 'in_transit'], true);
                $cancelled = $shipment['status'] === 'void' && ($cancellation['status'] ?? '') === 'cancelled'
                    && !isset($cancellation['late_scan']);
                $delivered = $shipment['status'] === 'delivered' && !empty($shipment['gls_parcel_number']);
                if ($open || $cancelled || $delivered) {
                    $reference = $shipment['client_reference'] ?? ShipmentSimulation::clientReference($job['woo_order_id'], $suffix);
                    $watched[$reference] = isset($shipment['gls_parcel_number']) ? (string) $shipment['gls_parcel_number'] : null;
                }
            }
        }
        return $watched;
    }

    /**
     * @param array<string, ?string> $watched client reference => known GLS number (or null)
     * @return list<array{client_reference: string, number: string, status: string, code: int, cod_minor: null, currency: null}>
     */
    public function poll(array $watched, \DateTimeImmutable $now, int $days = 14): array
    {
        $numbers = array_filter($watched, 'is_string');
        $missing = array_diff_key($watched, $numbers);
        if ($missing) {
            $list = $this->call('GetParcelList', [
                'PrintDateFrom' => self::date($now->modify('-' . $days . ' days')),
                'PrintDateTo' => self::date($now->modify('+1 day')),
            ], 'GetParcelListErrors');
            foreach ($list['PrintDataInfoList'] ?? [] as $info) {
                $reference = $info['ClientReference'] ?? ($info['Parcel']['ClientReference'] ?? null);
                $number = $info['ParcelNumber'] ?? null;
                if (is_string($reference) && array_key_exists($reference, $missing)
                    && (is_int($number) || (is_string($number) && ctype_digit($number)))) {
                    $number = (string) $number;
                    if (isset($missing[$reference]) && $missing[$reference] !== $number) {
                        throw new \DomainException('MyGLS vraća više brojeva paketa za ' . $reference . '; provjeri ručno.');
                    }
                    $missing[$reference] = $number;
                }
            }
            $numbers += array_filter($missing, 'is_string');
        }
        $rows = [];
        foreach (array_chunk(array_values(array_unique($numbers)), self::BATCH) as $chunk) {
            $statuses = $this->call('GetParcelListStatuses', [
                'ParcelNumberList' => array_map('intval', $chunk),
                'LanguageIsoCode' => 'HR',
            ], 'GetParcelListStatusesErrors');
            foreach ($statuses['ParcelList'] ?? [] as $parcel) {
                $reference = $parcel['ClientReference'] ?? null;
                $known = is_string($reference) ? ($numbers[$reference] ?? null) : null;
                // The API returns a Long; a number bound from the CSV may keep leading zeros. Keep the bound form.
                if ((int) ($parcel['ClientNumber'] ?? 0) !== $this->client || $known === null
                    || ltrim($known, '0') !== ltrim((string) ($parcel['ParcelNumber'] ?? ''), '0')) {
                    continue;
                }
                [$status, $code] = self::status($parcel['ParcelStatusList'] ?? []);
                $rows[] = ['client_reference' => $reference, 'number' => $known, 'status' => $status, 'code' => $code,
                    'cod_minor' => null, 'currency' => null];
            }
        }
        return $rows;
    }

    /** Map a GLS status history to the statuses MyGlsTrackingImport understands. */
    public static function status(array $history): array
    {
        $codes = [];
        foreach ($history as $entry) {
            $code = $entry['StatusCode'] ?? null;
            if (is_string($code) && ctype_digit($code)) {
                $code = (int) $code;
            }
            if (is_int($code)) {
                $codes[] = $code;
            }
        }
        $latest = $codes ? $codes[array_key_last($codes)] : 0;
        if (array_intersect($codes, self::RETURNED)) {
            return ['Returned', $latest];
        }
        if (array_intersect($codes, self::DELIVERED)) {
            return ['Delivered', $latest];
        }
        if (array_intersect($codes, self::HANDED_OVER)) {
            return ['DeliveryInProgress', $latest];
        }
        if (array_diff($codes, self::NOT_HANDED_OVER)) {
            return ['Unmapped', $latest];
        }
        return ['BeforeDelivery', $latest];
    }

    private static function date(\DateTimeImmutable $day): string
    {
        return '/Date(' . $day->setTime(0, 0)->getTimestamp() . '000)/';
    }

    private function call(string $method, array $data, string $errors): array
    {
        $body = json_encode($this->credentials + $data,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $response = ($this->transport)($method, $body);
        if (!is_array($response) || !array_key_exists($errors, $response)) {
            throw new \RuntimeException('MyGLS nije odgovorio na ' . $method . '.');
        }
        foreach ($response[$errors] ?? [] as $error) {
            $code = (int) ($error['ErrorCode'] ?? 0);
            throw new \RuntimeException($code === 31
                ? 'MyGLS je odbio isti upit poslan 5 puta u 5 minuta; sljedeća provjera ide prema rasporedu.'
                : 'MyGLS greška ' . $code . ' za ' . $method . '.');
        }
        return $response;
    }
}
