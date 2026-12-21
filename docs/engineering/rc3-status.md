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

[Lokalni izvještaj provjera RC.3](../../reports/pilot-1.0.0-rc.3.json). Prolazi u izvještaju razlikuju regresijsku bazu od provjera novog koda. CI definicija je dodana; pokretanje i rezultat na GitHubu zasebno se provjeravaju.

### Sljedeći tehnički redoslijed i kriteriji prolaza

| Gate | Kriterij koji mora biti dokazan lokalno prije stvarnog pilota |
| --- | --- |
| Profili i transport | Sintetički HTTPS peerovi s različitim ključevima, odbijanje krivog ključa/origina/preusmjeravanja, rotacija s ograničenim preklapanjem, replay i nedostupan partner; nijedan automatski poziv stvarnom partneru. |
| Odabrani inventar | Autoritativni Woo model uključuje zasebnu zalihu izabrane varijacije, lokalnu prodaju na izvoru, konkurenciju za posljednji komad i ERP neslaganje; nijedna rezervacija na zastarjeloj ili neautoriziranoj robi. |
| GLS | Povezati potvrđeni Hub paket i profil polazišta s trajnim MyGLS zapisom; jedan prepare, isti parcel ID za sva četiri A4 ispisa, nepoznati ishod zaustavlja ponovno kreiranje; poništavanje adresnice potvrđeno prije oslobađanja paketa. Kupcu i dobavljaču ne prikazivati simulaciju kao stvarnu adresnicu. |
| Pohrana | Verzijska migracija postojećeg dnevnika u transakcijske tablice uz jedinstvene reference i audit. Usporediti zbrojeve i statuse prije/poslije migracije i povrata; obuhvatiti paralelne poslove, parcijalne kvarove i više tisuća sintetičkih narudžbi. |
| Operativa | Uočljiva greška sinkronizacije, starost reda, zastoji naljepnica, konflikt nakon otkaza, neusklađeni COD; dokumentirani postupci oporavka, bez spremanja tajni ili osobnih podataka u testni izvještaj. |
| Vanjske provjere | Anonimizirani GLS/Synesis/bankovni uzorci ili zasebno odobren testni partner i račun. Dokazi o stvarnom toku, bez dodira živih webshopova u ovoj sesiji. |

Dodatne poznate granice: Bridge i dalje ima ograničeni izbor do tri artikla po profilu, POC košarica najviše pet različitih artikala i pet komada po artiklu. Odabrani način ne pokriva još istodobnu gostujuću prodaju na dobavljačevoj Woo blagajni, varijacije koje dijele roditeljevu zalihu, ni automatsko poništavanje svih prethodno rezerviranih dijelova pri svakoj vrsti novog konflikta. Postojeće regresije s fixture artiklima nisu dokaz za te scenarije. Prije produkcije treba i strukturirane kodove grešaka, umjesto zaključivanja o ishodu rezervacije prema tekstu poruke.

Ne zaobilaziti lokalni zaštitni uvjet samo zato što je kandidat preimenovan u RC.3. Konfiguracijski primjer izoliranih peerova nije konfiguracija stvarnih dobavljača.
