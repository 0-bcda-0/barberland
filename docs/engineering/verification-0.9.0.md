# Barberland 0.9.0

Hub pri potvrdi kupnje priprema jedan zapis po paketu i dodjeljuje mu referencu klijenta. Operator je vidi na ekranu **Barberland POC → GLS simulacija** i na probnom A4 PDF-u. Ista narudžba zadržava reference pri ponavljanju potvrde ili ispisa.

## Podaci i provjere

Izvorni anonimizirani SearchExport pročitan je kao tri retka s praznim referencama klijenta. U kopiji za provjeru jedna dodana referenca izdvaja točno jedan paket. U repozitoriju su samo sintetički testovi. Upute za stvarni CSV postupak opisane su u [GLS dokumentaciji projekta](../operations/gls-labels-tracking.md#pregled-mygls-searchexport-csv-a).

Na svježim loopback WooCommerce instalacijama, s odvojenim MariaDB bazama za Hub i tri dobavljača, prolaz obuhvaća:

- Potvrdu gostujuće narudžbe, rezervacije dobavljača i automatsku dodjelu referenci.
- Učitavanje Windows-1250 CSV-a kroz WordPress administratorski obrazac, čitanje bez promjene i zaštitu upisa nonceom.
- Odbijanje cijelog uvoza ako kasniji red ima krivi iznos pouzeća.
- Zaseban GLS broj i stanje svakog paketa, djelomičnu dostavu i ponovni uvoz starijeg izvještaja.
- Evidenciju probne doznake po GLS broju i odbijanje dvostrukog knjiženja kad je naveden i interni broj.

Prošlo je 111 provjera s uključenim HPOS-om i 111 s klasičnom Woo pohranom. Prošlo je i 66 domenskih provjera, 33 provjere simuliranog MyGLS adaptera i 33 provjere postojećeg kataloškog dodatka. [Izvještaj](../../reports/poc-0.9.0.json)

## Ponovno pokretanje

```sh
npm test
npm run test:mygls
python3 tools/test-local-mariadb.py /putanja/do/site /putanja/do/legacy-testa \
  --split-suppliers --invoice-boundary --erp-guard --cod-remittance
python3 tools/test-local-mariadb.py /putanja/do/site /putanja/do/hpos-testa \
  --split-suppliers --invoice-boundary --erp-guard --cod-remittance --hpos
```

## Granice pilota

Hub i Supplier još su ograničeni na lokalne kopije s testnim katalogom. Za stvarni GLS tok treba provjeriti da se referenca s nove adresnice na Hogarovu računu očuva u SearchExportu. Slijede provjera automatske izrade adresnice i ovlasti računa, stvarni pregled doznake i veza s bankovnim priljevom. Djelomični otkazi, korekcije povrata i mjesečni obračuni ostaju zasebni dijelovi produkcijske pripreme. Prije produkcijskog spajanja dobavljača treba uvesti stvarne profile partnera i katalog, siguran HTTPS transport po partneru te provjeriti knjiženje računa i tok zalihe. Ovlasti za rad na stranicama dobavljača slijede [aktualni opseg](../../AGENTS.md).
