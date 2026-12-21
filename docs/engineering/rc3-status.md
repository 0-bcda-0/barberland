# RC.3 — radni kandidat, nije za produkciju

Polazište: `80480709939acb6809374489d0b10596a4836252`, grana `pilot/kandidat-1.0`.
Promjene su namjerno zadržale postojeće sigurnosne granice: samo izolirane lokalne Woo instance, bez pravih partnera, kupaca, GLS naljepnica, doznaka ili produkcijskih podataka.

## Što je implementirano

- Lokalni odabir artikala i varijacija putem Woo administratorskog obrasca s dogovorenom nabavnom cijenom u centima; izvorni ID i identifikator vezani su uz zasebnog dobavljača.
- Hub povezuje postojeću uvezenu skicu, ne izrađuje fixture i ne objavljuje artikl automatski. Woo prodajna cijena i opis ostaju pod uređivačevom kontrolom. Bridge 0.2.1 u odabranom lokalnom načinu daje različite lokalne SKU-ove artiklima s istim izvornim SKU-om kod različitih dobavljača. Neovisni Bridge i dalje blokira kupnju uvezenih skica. Nakon neuspjele sinkronizacije ili preslike starije od 120 s novi se checkout zatvara do svježe potvrde; uklanjanje artikla iz odabira stavlja njegovu lokalnu zalihu na nulu, a povijest ostaje.
- Prije rezervacije provjerava se pripadnost artikla i dogovorena nabava. Lokacija je ograničena na jednu po dobavljaču jer jedan podnalog ne može predstavljati dvije dostavne upute. Jednako nazvane lokacije različitih dobavljača ne spajaju se u isti paket.
- Lokalni profili moraju imati različite loopback adrese i HMAC ključeve. HTTPS aktivacija nije implementirana.
- Lokalni tracker odbija i stare spremljene produkcijske profile; nema preusmjeravanja HTTP zahtjeva. Nepoznati GLS status ne potvrđuje predaju; poznati dostavljeni paketi nastavljaju se pratiti zbog kasnijeg povrata. Šifre predaje ograničene su na dosad testirane primjere; mapiranje i razdoblje praćenja treba ugovoriti prema stvarnom GLS toku.
- ZIP-ovi koriste fiksne metapodatke i ZIP_STORED da rezultat ne ovisi o vremenu, dozvolama i verziji kompresora. To povećava veličinu paketa.
- Dodan je lokalni testni prolaz odabranog kataloga i CI definicija koja nema deploy korak ni produkcijske tajne.

## Pokretanje

```sh
npm ci
npm test
npm run test:mygls
npm run test:rc3
npm run build
python3 tools/run-pilot-checks.py /put/do/novog/izoliranog/radnog-direktorija --php /put/do/php --mariadb-base /put/do/mariadb
```

Samo odabrani katalog (koristi javno preuzeti, provjereni izvor iz prepare-public-source.py):

```sh
python3 tools/test-local-mariadb.py /put/do/izvora /put/do/nove-lokalne-kopije --php /put/do/php --mariadb-base /put/do/mariadb --split-suppliers --selected-catalogue
# Za HPOS dodati --hpos i drugi, novi direktorij.
```

Nemoj kopirati lokalne konfiguracije, MU pluginove ili sintetičke profile na stvarne stranice. ZIP-ovi su isključivo testni, ne instalirati u produkciji. Lokalni povratak: ugasi izolirane procese i pokreni novi disposable test iz prethodnog commita; nemoj prepisivati povijest stvarnih narudžbi.

## Otvoreni produkcijski gateovi

1. Katalog: upravljanje potpunim profilima i povijesti cjenika iz admin sučelja, veći izbor i više lokacija, granularna obrada inventurnih pogrešaka i dogovoreni produkcijski SLA sinkronizacije, ERP guard za stvarne odabrane artikle, konkurentna neovisna prodaja na odabranom katalogu.
2. Runtime: odvojeni stvarni Hub/Supplier profili, HTTPS putem strogo potvrđenih partnera, rotacija ključeva, autorizacija po partneru, mrežni timeouti, produkcijski queue/cron i operativni rollback.
3. GLS: metoda za pripremu iz potvrđenog Hub paketa sada izvodi referencu i COD iz plana i ima testove ponavljanja. Integrirati postojeći sandbox adapter u cijeli tok narudžbe, pripremu i ponovno ispisivanje, zaštitu od dvostrukog kreiranja, potvrđeno povlačenje prije otkaza, testirati stvarne šifre i sadržaj izvještaja. Trenutačno Hub i Supplier dijele simulirane PDF naljepnice.
4. Pohrana: razdvojiti posao/rezervacije/pakete i obračune od jedne rastuće JSON evidencije; migracija i povratak, konkurentni rad, opterećenje, audit/retencija i kontrola pristupa.
5. Dokazi: stvarna GLS referenca, izvještaj doznake, zbirni bankovni priljev, Synesis i dogovoreni troškovi partnera traže korisnikove anonimizirane uzorke ili zasebno dopuštenje za testni račun. Produkcijsku spremnost ne proglašavati na osnovi simulacija.

Prolazi u izvještaju razlikuju regresijsku bazu od provjera novog koda. CI definicija je dodana; pokretanje i rezultat na GitHubu zasebno se provjeravaju.
