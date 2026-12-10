# Barberland POC 0.5.0

Dva lokalna WooCommercea demonstriraju kupnju pouzećem, zajedničku dobavljačku Woo zalihu, izbor rute, slanje upute dobavljaču, simulaciju naljepnica i otkaz. Pet probnih proizvoda imaju vlastite slike, opise i cijene. Kupčevu maloprodajnu cijenu i opis nakon uvoza uređuje Hub. Uvozi se samo sintetički ogledni katalog.

## Pokretanje

Koristi odvojeno razvojno računalo ili WSL. Potrebni su Node, Python 3, nativni PHP CLI s mysqli, DOM i mbstring te MariaDB poslužitelj i klijent (`mariadbd`, `mariadb`, `mariadb-install-db`). Iz privatnog Barberland ZIP-a od 9.12. raspakiraj sanitiziranu mapu `site`. Za svako pokretanje odaberi novu mapu izvan repozitorija. Nativni par kopira samo WordPress, WooCommerce i standardnu temu, pa se otvara s novom bazom i testnim katalogom. Svaki par živi na fiksnim lokalnim portovima 9447/9448, pa kroz isti mrežni prostor pokreći jedan par istodobno.

```sh
npm ci
npm test
npm run build
python3 tools/test-local-mariadb.py /putanja/do/site /putanja/do/legacy-testa
python3 tools/test-local-mariadb.py /putanja/do/site /putanja/do/hpos-testa --hpos
python3 tools/test-local-mariadb.py /putanja/do/site /putanja/do/rucne-demo-kopije --serve
```

Prva dva MariaDB prolaza izvode test i gase trgovine. `--serve` ostavlja obje kopije pokrenute do Ctrl+C. Korisničko ime i jedinstvenu lokalnu lozinku za svaku trgovinu naći ćeš u `local-admin.json` u odabranoj demo mapi. Taj dokument zadrži lokalno. `--php` i `--mariadb-base` prihvaćaju posebnu lokalnu instalaciju.

1. Na [Barberland trgovini](http://127.0.0.1:9447/?bl_demo_shop=1) dodaj vosak i četku pa otvori klasičnu blagajnu. Probna konkurentska kupnja dostupna je na [dobavljačevoj trgovini](http://127.0.0.1:9448/?bl_demo_shop=1).
2. Na blagajni provjeri objedinjenu dostavu, očekivani rok i iznos pouzeća. Nakon potvrde pričekaj da WooCommerce otvori potvrdu kupnje.
3. U Hub administraciji otvori **Barberland POC → Veza s dobavljačem** i provjeri naloge. Kod dobavljača otvori njegov redovni WooCommerce nalog.
4. U **Barberland POC → GLS simulacija** pripremi i preuzmi A4 naljepnice. Odaberi početnu poziciju 1–4 prema preostalim mjestima na prvom listu.
5. Na potvrdi kupnje odaberi **Otkaži cijelu narudžbu** prije predaje paketa. Kupčev zahtjev oslobađa samo količine vezane uz tu narudžbu i poništava pripremljene naljepnice. Nakon simulirane predaje potreban je postupak povrata.

## Pozadinska obrada

- Potpisani zahtjevi idu na drugi lokalni WooCommerce. Lokalni pokretač poziva WordPressov Action Scheduler iz PHP CLI-ja. Node orkestrira pokretanje procesa. Raniji SQLite par koristi Node radnik i odvojene regresijske testove.
- Action Scheduler preuzima referencu iz trajnog Hub zapisa. U radu ponovno koristi izvornu referencu svakog dijela. Periodični posao traži aktivne narudžbe i osvježava zalihu čak i ako je početno zakazivanje propušteno. Privremene greške imaju do pet ponovnih pokušaja s odgodom. Nakon toga administrator može pokušati ponovno iz Hub ekrana. Nema ručnog prebacivanja kupca kroz faze.
- MariaDB transakcija zajedno potvrđuje lokalni Woo upis i njegov zapis u dnevniku. Kad jedan dobavljač odbije kupnju, red otkazuje već prihvaćene dijelove. WooCommerce kupčevu potvrdu prikazuje tek nakon potvrđenog Hub zapisa.
- Na proizvodu dobavljača Woo zadržava izvornu, upravljanu zalihu. Jednu raspoloživost dijele vlastita blagajna dobavljača i dolazna Barberlandova narudžba. Količine iz probnih baza i simulirane GLS pošiljke ostaju na lokalnom paru.

## Granice i prvi stvarni pilot

Ovo izdanje služi demonstraciji i lokalnoj provjeri. Podržava klasičnu blagajnu, jednostavne Woo proizvode i cijeli otkaz prije otpreme. Blok blagajna, varijacije, djelomični povrati, poslovni obračuni i vanjski produkcijski katalog i dalje su predmet specifikacija. Stvarni MyGLS, vanjski tracking, PDF na partnerskom ekranu, doznake i Synesis nisu spojeni. [Rezultati provjera](../../reports/poc-0.5.0.json)

Za jedan stvarni pilot pod Hogarom trebaju potvrđen dobavljač i odobreno pilot-okruženje. S njim se potvrđuju izvor zalihe, SKU-ovi, pravo na slike/opise, nabavne cijene i nekoliko isplativih artikala. Jan je potvrdio prikup s različitih adresa i doznaku Hogaru. Preostaje provjeriti API pristup, povratnu adresu i vidljivost reference iz stvarne doznake. [MyGLS testni pilot](mygls-sandbox-pilot.md) Po provjeri jednog izravnog paketa slijedi test otkaza i povrata. Prije stvarne prodaje provjeravaju se izdavanje računa u Hogaru, uvjeti kupnje i završni obračun. [GLS plan](../operations/gls-labels-tracking.md) · [Priprema za prodaju](../business/launch-readiness.md)

Za lokalnu provjeru nisu potrebne produkcijske prijave. Echosline, Nishman, Barberland produkcija i zajednički hosting izvan su opsega ovog izdanja.
