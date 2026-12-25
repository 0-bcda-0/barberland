<?php
declare(strict_types=1);

namespace Barberland\Poc;

/** One parcel per reference for an operator-run MyGLS sandbox pilot. */
final class MyGlsPilot
{
    private \Closure $transport;
    private \Closure $save;
    private array $credentials;

    public function __construct(
        private int $client,
        string $username,
        #[\SensitiveParameter] string $password,
        callable $transport,
        callable $save
    ) {
        if ($client < 1 || !filter_var($username, FILTER_VALIDATE_EMAIL) || $password === '') {
            throw new \InvalidArgumentException('Potreban je MyGLS testni ClientNumber i API račun.');
        }
        $this->credentials = [
            'Username' => $username,
            'Password' => array_values(unpack('C*', hash('sha512', $password, true))),
            'WebshopEngine' => 'woocommercehr',
        ];
        $this->transport = \Closure::fromCallable($transport);
        $this->save = \Closure::fromCallable($save);
    }

    private static function json(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function address(array $fields): array
    {
        $address = ['CountryIsoCode' => 'HR'];
        foreach (['Name', 'Street', 'HouseNumber', 'ZipCode', 'City', 'HouseNumberInfo', 'ContactName', 'ContactPhone', 'ContactEmail'] as $name) {
            if (!array_key_exists($name, $fields) && in_array($name, ['HouseNumberInfo', 'ContactName', 'ContactPhone', 'ContactEmail'], true)) {
                continue;
            }
            $value = $fields[$name] ?? null;
            if (!is_string($value) || trim($value) === '' || strlen($value) > 160 || preg_match('/[\x00-\x1f\x7f]/', $value)) {
                throw new \InvalidArgumentException('Neispravno adresno polje: ' . $name);
            }
            $address[$name] = trim($value);
        }
        if (($fields['CountryIsoCode'] ?? 'HR') !== 'HR' || !preg_match('/^\d{5}$/D', $address['ZipCode'])
            || !preg_match('/^\d+$/D', $address['HouseNumber'])) {
            throw new \InvalidArgumentException('Pilot podržava hrvatske adrese s odvojenim kućnim brojem i dodatkom.');
        }
        return $address;
    }

    private static function parcel(string $ref, int $client, array $input, bool $orderReference): array
    {
        $valid = $orderReference
            ? strlen($ref) <= 20 && preg_match('/^BL-[1-9][0-9]*-[1-9][0-9]*$/D',$ref)
            : preg_match('/^BLTEST-[A-Z0-9]{6,20}$/D', $ref);
        if (!$valid) {
            throw new \InvalidArgumentException('Koristi jedinstvenu referencu oblika BLTEST-ABC123.');
        }
        $cod = $input['cod_minor'] ?? null;
        $date = $input['pickup_date'] ?? '';
        if (!is_int($cod) || $cod < 0 || $cod > 99999999 || !is_string($date)) {
            throw new \InvalidArgumentException('Pouzeće mora biti cijeli broj centi, a datum u obliku YYYY-MM-DD.');
        }
        $pickup = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('Europe/Zagreb'));
        if (!$pickup || $pickup->format('Y-m-d') !== $date || (int) $pickup->format('N') > 5) {
            throw new \InvalidArgumentException('Odaberi radni dan prikupa u obliku YYYY-MM-DD.');
        }
        // The API takes a timestamp for a calendar day. Midday in Zagreb
        // keeps the same date even if the gateway first interprets it as UTC.
        $pickup = $pickup->setTime(12, 0);
        $parcel = [
            'ClientNumber' => $client,
            'ClientReference' => $ref,
            'Count' => 1,
            'PickupDate' => '/Date(' . $pickup->getTimestamp() . '000)/',
            'PickupAddress' => self::address($input['pickup'] ?? []),
            'DeliveryAddress' => self::address($input['delivery'] ?? []),
        ];
        if ($cod > 0) {
            $parcel['CODReference'] = $ref;
            $parcel['CODCurrency'] = 'EUR';
            $parcel['ServiceList'] = [['Code' => 'COD']];
        }
        return [$parcel, $cod];
    }

    private function call(string $method, array $data, string $errors): array
    {
        $response = ($this->transport)($method, self::json($this->credentials + $data));
        if (!is_array($response) || !array_key_exists($errors, $response) || !in_array($response[$errors], [[], null], true)) {
            throw new \RuntimeException('MyGLS nije potvrdio operaciju ' . $method . '. Provjeri zapis u testnom portalu.');
        }
        return $response;
    }

    public function prepare(string $ref, array $input, array $state): array
    {
        return $this->prepareReference($ref,$input,$state,false);
    }

    /** Testable boundary for the future Hub label workflow; transport and journal are injected. */
    public function prepareOrderPackage(array $job, string $suffix, array $input, array $state): array
    {
        if (($job['status'] ?? '') !== 'committed' || !is_int($job['woo_order_id'] ?? null)
            || isset($job['package_cancellations'][$suffix])) {
            throw new \DomainException('Paket nije dostupan za pripremu GLS adresnice.');
        }
        $shipment = $job['shipments'][$suffix] ?? [];
        $ref = ShipmentSimulation::clientReference($job['woo_order_id'],$suffix);
        $plan = $job['plan'] ?? [];
        $packages = $plan['packages'] ?? [];
        $matching = array_values(array_filter($packages,static fn(array $p): bool => ($p['reference_suffix'] ?? '') === $suffix));
        if (($shipment['status'] ?? '') !== 'prepared' || ($shipment['client_reference'] ?? '') !== $ref
            || !is_int($shipment['cod_minor'] ?? null) || count($matching) !== 1
            || ($matching[0]['cod_minor'] ?? null) !== $shipment['cod_minor']
            || !is_int($plan['total_minor'] ?? null) || array_sum(array_column($packages,'cod_minor')) !== $plan['total_minor']
            || (array_key_exists('cod_minor',$input) && $input['cod_minor'] !== $shipment['cod_minor'])) {
            throw new \DomainException('Referenca ili pouzeće paketa ne odgovaraju potvrđenoj narudžbi.');
        }
        $input['cod_minor']=$shipment['cod_minor'];
        return $this->prepareReference($ref,$input,$state,true);
    }

    private function prepareReference(string $ref, array $input, array $state, bool $orderReference): array
    {
        [$parcel, $cod] = self::parcel($ref, $this->client, $input, $orderReference);
        $serialized = self::json($parcel);
        // Emit the API Decimal from exact cents as a JSON number.
        if ($cod > 0) {
            $serialized = substr($serialized, 0, -1) . ',"CODAmount":' . Money::decimal($cod) . '}';
        }
        $fingerprint = hash('sha256', $serialized);
        if ($state) {
            if (($state['fingerprint'] ?? null) !== $fingerprint) {
                throw new \DomainException('Referenca je već vezana uz drugu pošiljku ili račun.');
            }
            if (in_array($state['status'], ['prepared', 'label_ready'], true)) {
                return $state;
            }
            throw new \DomainException('GLS stanje zahtijeva provjeru. Priprema se ne šalje ponovno.');
        }
        $state = ['reference' => $ref, 'client' => $this->client, 'fingerprint' => $fingerprint, 'status' => 'prepare_pending', 'cod_minor' => $cod];
        ($this->save)($state);
        $json = substr(self::json($this->credentials), 0, -1) . ',"ParcelList":[' . $serialized . ']}';
        $result = ($this->transport)('PrepareLabels', $json);
        $items = $result['ParcelInfoList'] ?? [];
        if (!is_array($items) || count($items) !== 1 || !is_array($items[0] ?? null)
            || ($items[0]['ClientReference'] ?? null) !== $ref || !self::positiveInt($items[0]['ParcelId'] ?? null)
            || !array_key_exists('PrepareLabelsError', $result) || !in_array($result['PrepareLabelsError'], [[], null], true)) {
            throw new \RuntimeException('Priprema nije potvrđena za zadanu referencu. Provjeri testni portal.');
        }
        $state['parcel_id'] = $items[0]['ParcelId'];
        $state['status'] = 'prepared';
        ($this->save)($state);
        return $state;
    }

    public function pdf(array $state, int $position): string
    {
        $id = $this->id($state, ['prepared', 'label_ready']);
        if ($position < 1 || $position > 4) {
            throw new \InvalidArgumentException('Odaberi poziciju 1–4.');
        }
        if (isset($state['labels'][$position])) {
            return self::decodePdf($state['labels'][$position]);
        }
        $result = $this->call('GetPrintedLabels', [
            'ParcelIdList' => [$id], 'TypeOfPrinter' => 'A4_2x2', 'PrintPosition' => $position, 'ShowPrintDialog' => false,
        ], 'GetPrintedLabelsErrorList');
        $items = $result['PrintDataInfoList'] ?? null;
        $item = $items[0] ?? [];
        $number = $item['ParcelNumber'] ?? null;
        if (!is_array($items) || count($items) !== 1 || ($item['ParcelId'] ?? null) !== $id
            || ($item['ClientReference'] ?? null) !== $state['reference'] || !self::positiveInt($number)
            || ($state['parcel_number'] ?? $number) !== $number) {
            throw new \RuntimeException('MyGLS ispis nema potvrđeni identitet paketa.');
        }
        $bytes = self::decodePdf($result['Labels'] ?? null);
        $state['parcel_number'] = $number;
        $state['labels'][$position] = base64_encode($bytes);
        $state['status'] = 'label_ready';
        ($this->save)($state);
        return $bytes;
    }

    public function withdraw(array $state): array
    {
        if (($state['status'] ?? '') === 'withdrawn' && ($state['client'] ?? 0) === $this->client) {
            return $state;
        }
        $id = $this->id($state, ['prepared', 'label_ready']);
        $state['status'] = 'withdrawal_pending';
        ($this->save)($state);
        $result = $this->call('DeleteLabels', ['ParcelIdList' => [$id]], 'DeleteLabelsErrorList');
        $deleted = $result['SuccessfullyDeletedList'] ?? [];
        if (!is_array($deleted) || count($deleted) !== 1 || ($deleted[0]['ParcelId'] ?? null) !== $id) {
            throw new \RuntimeException('MyGLS nije potvrdio povlačenje traženog paketa.');
        }
        $state['status'] = 'withdrawn';
        unset($state['labels']);
        ($this->save)($state);
        return $state;
    }

    public function tracking(array $state): array
    {
        $this->id($state, ['label_ready']);
        $number = $state['parcel_number'];
        $result = $this->call('GetParcelStatuses', [
            'ParcelNumber' => $number, 'ReturnPOD' => false, 'LanguageIsoCode' => 'HR',
        ], 'GetParcelStatusErrors');
        $events = $result['ParcelStatusList'] ?? null;
        if (($result['ParcelNumber'] ?? null) !== $number || ($result['ClientReference'] ?? null) !== $state['reference']
            || !is_array($events) || !array_is_list($events)) {
            throw new \RuntimeException('MyGLS nije vratio statuse traženog paketa.');
        }
        foreach ($events as $event) {
            if (!is_string($event['StatusCode'] ?? null) || !is_string($event['StatusDate'] ?? null)) {
                throw new \RuntimeException('MyGLS je vratio neispravan događaj praćenja.');
            }
        }
        // Tracking says nothing about the bank transfer or the remittance.
        return array_map(static fn(array $event): array => [
            'code' => $event['StatusCode'], 'date' => $event['StatusDate'],
        ], $events);
    }

    private function id(array $state, array $statuses): int
    {
        if (($state['client'] ?? 0) !== $this->client || !in_array($state['status'] ?? '', $statuses, true)
            || !self::positiveInt($state['parcel_id'] ?? null)) {
            throw new \DomainException('Paket nema potvrđeni MyGLS identitet za ovu radnju.');
        }
        return $state['parcel_id'];
    }

    private static function positiveInt(mixed $value): bool
    {
        return is_int($value) && $value > 0;
    }

    private static function decodePdf(mixed $data): string
    {
        if (is_string($data)) {
            $bytes = base64_decode($data, true);
        } elseif (is_array($data) && array_is_list($data) && count($data) <= 2000000) {
            foreach ($data as $byte) {
                if (!is_int($byte) || $byte < 0 || $byte > 255) {
                    throw new \RuntimeException('Neispravan GLS PDF.');
                }
            }
            $bytes = implode('', array_map(chr(...), $data));
        } else {
            $bytes = false;
        }
        if ($bytes === false || strlen($bytes) > 2000000 || !str_starts_with($bytes, '%PDF-')) {
            throw new \RuntimeException('Neispravan GLS PDF.');
        }
        return $bytes;
    }
}
