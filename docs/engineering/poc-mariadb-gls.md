# Lokalni MariaDB test, oporavak i GLS simulacija

Ovo je opis verzije 0.4.0. Za aktualnu verziju pogledaj [lokalno izdanje](poc-release.md).

POC 0.4.0 koristi dvije zasebne lokalne WordPress i WooCommerce instalacije. Testni artikli i narudžbe nalaze se u privremenim bazama. Sve HTTP veze unutar testa koriste loopback.

## Test zadnjeg komada

Kupac na Barberlandovoj blagajni i kupac na dobavljačevoj blagajni pripreme košarice s istim izvornim artiklom, kojem je ostao jedan komad. Test šalje potvrde paralelno. Na dobavljačevoj kopiji testna kuka zaustavlja oba PHP zahtjeva neposredno prije Woo rezervacije dok oba ne stignu. Bilježe se različiti PID-ovi i oba zahtjeva se puste na istu InnoDB zalihu. Jedna kupnja smije proći. Ako Barberland izgubi, kupcu se prikazuje odbijanje uz sačuvanu košaricu. Ako Barberland pobijedi, test otkazuje kupnju i provjerava povrat jednog komada. Na kraju se količina provjerava i izravno u Woo bazi.

Test koristi klasičnu gostujuću blagajnu i jednostavne proizvode na izvornim Woo rezervacijama. Optimizacija za produkcijski katalog i opterećenje s većim brojem narudžbi traže zaseban test.

## Oporavak prekinute obrade

Radnik nastavlja s istom poslovnom referencom i sačuvanim stavkama. Ako se odgovor izgubi nakon spremanja dobavljačkog Woo naloga, kod provjerava postojeću uputu, status i Woo zapise o skinutoj količini. Na Barberlandu uspoređuje status, spremljeni plan i identifikatore dobavljačkih naloga. Tek kad se poklope, ažurira zapis obrade. Konačno odbijena dostupnost pokreće oslobađanje prethodno potvrđenih rezervacija. Neodređen mrežni kvar zadržava posao za ponovni pokušaj.

Test namjerno prekida obradu nakon uspješnog Woo zapisa, prije ažuriranja dnevnika, jednom kod dobavljača i jednom na Barberlandu. Sljedeći pokušaj koristi postojeće naloge. Prekid usred samih Woo upisa, bez potpunih zapisa, i dalje može zahtijevati ručnu provjeru kako bi se izbjeglo ponovno skidanje zalihe.

## GLS simulacija

Na lokalnom Hubu otvori **Barberland POC → GLS simulacija** i pripremi pakete iz potvrđene Woo narudžbe. Svaki paket ima probni broj `TEST-BL-…`, rutu i vlastito pouzeće. Priprema provjerava da zbroj naplata odgovara ukupnom iznosu Woo narudžbe. Preuzimanje A4 PDF-a s početnom pozicijom 1–4 koristi postojeće brojeve, s praznim prethodnim pozicijama na prvom listu. Svaka naljepnica ima oznaku **SIMULACIJA — NE SLATI**.

Simulirana predaja, dostava i povrat vode se po paketu. Ponovljeni događaj ne vrati paket u raniji status i ne knjiži naplatu. Cijeli otkaz prije predaje poništava probne naljepnice. Nakon predaje paket zahtijeva zaseban povrat, pa je cijeli otkaz iz ovog ekrana blokiran. PDF i statusi služe provjeri toka u lokalnom Hubu. Pravi MyGLS brojevi, prikup, doznake, partnerska dostava PDF-a i vanjsko praćenje ostaju za ugovoreni pilot.

## Rezultat

U MariaDB utrci oba zahtjeva stigla su do rezervacije u različitim PHP procesima. U jednom prolazu zadnji komad dobio je Barberland, dobavljačeva blagajna odbila je kupnju, a otkaz je vratio točno jedan komad. U završnom prolazu pobijedila je dobavljačeva blagajna i kupac na Barberlandu dobio je odbijenicu. Pristup Woo količini iz baze potvrdio je da nijedan probni artikl nema negativnu količinu.

U testu objedinjene narudžbe PDF je imao jedno pouzeće od 41,00 €. U hibridnom primjeru dva paketa imala su 100,00 € i 34,00 € te su s početkom na poziciji 4 stala na dvije A4 stranice. Ponovljena priprema zadržala je brojeve, ponovljeni događaj sačuvao je status, a nakon probne predaje cijeli otkaz bio je blokiran. [Izvještaj s provjerama i granicama](../../reports/poc-0.4.0.json)

## Reprodukcija

Pokreni u Linuxu, macOS-u ili WSL-u jer test treba više PHP radnika. Potrebni su Node, Python 3, nativni PHP CLI s mysqli, DOM i mbstring te `mariadbd`, `mariadb` i `mariadb-install-db`. Kao izvor koristi mapu `site` iz privatne lokalne kopije. Odredište mora biti novo i izvan repozitorija.

```sh
npm ci
python3 tools/test-local-mariadb.py /putanja/do/site /putanja/do/novog-mariadb-testa
```

Alat priprema kopije, stvara dvije prazne baze i pokreće cijelu provjeru. Na kraju ugasi oba WordPress procesa i MariaDB. Rezultati i probni PDF-ovi ostaju u podmapi `results`. Opcije `--php` i `--mariadb-base` prihvaćaju poseban lokalni PHP ili raspakiranu MariaDB instalaciju. Za pregled sučelja na prethodnoj SQLite kopiji vrijedi postojeći [pokretač dviju lokalnih trgovina](poc-checkout.md).
