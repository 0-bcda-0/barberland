# Barberland 0.8.0

Lokalno izdanje dodaje zaštitu artikla od neusklađene ERP prijave zalihe, kupčev pregled dostave po paketu i uparivanje probne doznake. Reproducira rad četiri zasebne WooCommerce instalacije preko loopbacka. [Prethodno pokretanje i konfiguracija](verification-0.7.0.md)

## Zaštita ERP zalihe

U simulaciji dobavljačev Woo zadržava količinu kojom oba kanala raspolažu. Apsolutna količina bez potvrde o obuhvaćenim prodajama sama po sebi ne dokazuje da se Woo stanje može prepisati. Zato zaštita razlikuje dvije situacije na odabranom SKU-u.

| Woo REST prijava | Postupak |
| --- | --- |
| Količina jednaka trenutačnoj Woo zalihi bez otvorenog neslaganja | Zahtjev uspijeva bez promjene Woo količine |
| Količina različita ili postoji otvoreno neslaganje | HTTP 409, očitanje se evidentira i prodaja samo tog artikla pauzira se na oba kanala |

Prijave se provjeravaju standardnim Woo REST pozivom za pojedini proizvod ili po stavci unutar batch upita. Simulacija obuhvaća jedan jednostavan artikl s upravljanom cjelobrojnom količinom i isključenom prodajom bez zalihe. Postojeći Woo otkaz može osloboditi vlastite komade. Oglas ostaje zatvoren dok se neslaganje zasebno ne uskladi.

Na simuliranom dobavljaču **WooCommerce → Usklađivanje zalihe** prikazuje prijavljenu i trenutačnu Woo količinu. Osoba s ovlasti za upravljanje WooCommerceom unosi potvrđenu količinu i referencu svježeg izvještaja nakon razduženja otvorenih prodaja. Usklađivanje otvara prodaju samo ako potvrđena količina odgovara trenutačnoj Woo količini i koristi aktualnu referencu neslaganja. Dok se količine razlikuju, prvo treba provjeriti fizičko stanje, obuhvaćene račune i stvarne promjene robe. Ponovljena prijava ili ranija potvrda sama ne otvara artikl.

Pupilline upute potvrđuju da ePortal za Woo koristi REST API i ima opciju slanja samo šifre i stanja zalihe. Treba još potvrditi točnu verziju i polja instaliranog ePortala. Test koristi Woo REST v1, v2 i v3 unutar lokalnog WordPressa. Izravan upis u bazu, drugi konektor, varijacije i upis iz stvarnog Synesisa ovom provjerom nisu obuhvaćeni. [Pupilla, ePortal](https://www.pupilla.hr/pdf/eportal.pdf#page=9)

## Probne doznake

Potvrda kupnje prikazuje stanje pojedinog paketa. Kupac vidi koliko je paketa dostavljeno i iznos pouzeća po paketu.

U **Barberland POC → GLS simulacija** operater evidentira jednu probnu doznaku s referencom, datumom i neto iznosom. U CSV-u iznosi su u centima. Koristi brojeve postojećih simuliranih paketa. Primjer prikazuje bruto 85,00 €, odbitak 1,25 € i neto 83,75 €.

```csv
parcel_number,gross_minor,fee_minor,net_minor
TEST-BL-21-P1,5100,125,4975
TEST-BL-21-P2,3400,0,3400
```

Uvoz zahtijeva dokaz dostave za svaki paket, isti bruto kao na zaključanom planu pouzeća i zbroj koji odgovara neto doznaci. Ako jedan red ima grešku, cijeli se uvoz odbija. Potvrđena referenca i paket evidentiraju se jednom. Kasniji povrat čuva izvornu potvrdu doznake. Korekcija tek treba zaseban zapis vezan uz povrat.

Ovo je Barberlandov format za simulaciju. Pravi GLS izvoz treba mapirati nakon što je poznata veza između broja paketa, reference i bankovnog priljeva, osobito kad su u doznaci paketi drugih Hogarovih kanala.

Od 0.9.0 u stupcu `parcel_number` može se koristiti i GLS broj koji je prethodno povezan kroz [SearchExport](../operations/gls-labels-tracking.md#pregled-mygls-searchexport-csv-a). Jedan paket evidentira se samo jednom čak i ako doznaka navede oba njegova broja.

## Ponovljiva provjera

```sh
python3 tools/test-local-mariadb.py /putanja/do/site /putanja/do/legacy-testa \
  --split-suppliers --invoice-boundary --erp-guard --cod-remittance
python3 tools/test-local-mariadb.py /putanja/do/site /putanja/do/hpos-testa \
  --split-suppliers --invoice-boundary --erp-guard --cod-remittance --hpos
```

`--erp-guard` uključuje zaštitu samo na sintetičkom artiklu. `--erp-replay` ostaje zasebna provjera kako prethodno nezaštićeno stanje ponovno otvara prodani komad. [Rezultati izdanja](../../reports/poc-0.8.0.json)

Hub i Supplier još su ograničeni na lokalne testove. Stvarni MyGLS pozivi, uvoz stvarnog GLS izvještaja, djelomični otkaz koji preračunava narudžbu, korekcije za povrat i zaključavanje mjesečnih obračuna ostaju koraci do stvarne prodaje.
