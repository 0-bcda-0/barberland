# POC — aktualno samo Barberland; produkcijski dobavljački koraci odgođeni

> **MASTER RULE — 2026-12-09:** operativni rad dopušten je samo na Barberlandu. Ostale produkcijske stranice i zajedničke hosting postavke ne dirati. Raniji Echosline/Nishman POC koraci u ovom dokumentu nisu aktualna dozvola za izvođenje; vrijedi [AGENTS.md](../../AGENTS.md).

Status nakon najnovije upute: **agent radi samo na Barberlandu**. Dobavljački produkcijski POC koraci ispod ostaju budući/historijski plan i ne izvode se bez nove konkretne korisnikove upute. Lokalni POC 0.2.0 sada ima dvije privatne kopije Barberlanda i potpisani loopback API s Node radnikom. [Izvedba i ograničenja](poc-transport.md) te [rezultati](../../reports/poc-0.2.0.json) opisuju stvarno izvršeno; sve faze ispod nisu time završene. Na aktivnim trgovinama POC dodaci nisu instalirani.

## Okruženja i uloge

| Strana | Uloga i ograničenje |
| --- | --- |
| Barberland, postojeći pre-production | Samo izvor njegove pune kopije. Nema instalacije POC-a ili pokusnih narudžbi na aktivnom webshopu. |
| Izdvojena lokalna kopija Barberlanda | Hub i lokalni Supplier mock; administratorski POC obrazac, privatni artikli, lokalna SQLite baza, blokirani mail/HTTP i samo loopback listener. |
| Echosline, produkcija | Izvan aktualnog operativnog opsega; bez instalacije, naloga i stock promjena. Raniji Supplier POC odgođen. |
| Nishman, produkcija | Izvan aktualnog operativnog opsega; raniji read-only/stock POC ne izvodi se. |
| Hogarov stvarni GLS | Dopuštene probne naljepnice s potvrđenim povlačenjem; live_label nije automatski live_shipment. |
| Postojeće stvarne Nishman pošiljke | Jan može probati transportni prefiks i pregledati doznaku; ne mijenja se njihov stvarni prodajni izvor. |
| Synesis | Zadržava se postojeći Nishmanov uvoz Woo narudžbi na zahtjev, ručna izrada Računa G i izvoz zalihe. Lokalni POC ne traži novi ERP konektor. |

Nishman/Echosline stvarno su isto skladište, zasebni operativni dobavljači. Mogu imati POC virtualne lokacije radi scenarija bez izmišljanja druge pravne osobe ili duplog fizičkog fonda.

## Stvarni Synesis tok i opseg

Jan učitava narudžbe s nishman.hr u Synesis i iz njih izrađuje Račun G. Spremanje dokumenta razdužuje skladište, a ručno pokrenuti sync šalje stanje zalihe u Woo. U Roba/Usluga → Slanje na web Nishman artikli imaju Da, a Echosline Ne. Zadržava se postojeća konfiguracija veze s nishman.hr.

Posljedica: ne treba graditi Synesis API/fiskalni adapter da bismo počeli POC. Prije produkcijskog pilota treba provjeriti vidi li Synesis odabrani Barberland zapis i može li se knjiženje završiti prije izvoza zalihe. Taj uži problem se ne može ignorirati pred stvarnu Barberland prodaju Nishman robe.

## Režimi dodatka

Odvojiti site_environment=production od operation_mode=poc_limited. Aktivacija Supplier dodatka ne smije automatski obrađivati sve obične narudžbe ili mijenjati cijeli katalog. Dopušteni Hub, ključevi, product/variation ID-jevi i označeni nalozi određuju scope. Izvan scopea dodatak ne dira checkout, stock, e-mailove, proviziju ni postojeći GLS rad.

Carrier mode ima dry_run, live_label i kasnije live_shipment. U live_label dopušten je stvarni dokument, ali ne automatski zahtjev za prikup ili naplatu. Treba provjeriti stvarno ponašanje ugovora/adaptera: ako sam poziv implicitno najavljuje prikup, to mora biti vidljivo prije pokusa. Testni PDF se ne predaje vozaču. Korisnik je već dopustio kreiranje/povlačenje labela; ne tražiti istu generičku dozvolu ponovno.

## Trenutačno dopušten prvi prolaz

Inventura samo Barberland instalacije; razvoj Hub/Supplier izvornog koda u repozitoriju/lokalnom testu; sintetički katalog i mock supplier endpointi. Barberland testna kupnja ne smije stvoriti nalog ili promjenu stocka na drugim webshopovima. Provjeriti da su svi stvarni dobavljački konektori/pozadinski poslovi koji bi mogli zahvatiti druge stranice neaktivni. Ne stvarati dodatnu hosting instalaciju bez posebne upute.

## Sljedeći integracijski pilot — Echosline i Barberland

Jan je 10.12. odredio da agent koristi lokalne simulacije i Barberland prije javne prodaje. Kad odgovarajući dodaci prođu provjere spremnosti, Jan osobno radi na stvarnim Echosline/Nishman instalacijama. [Trenutačni dokazi i preduvjeti prodaje](verification-0.7.0.md)

Prvi stvarni test veze provjerava prijenos **dvaju ili triju Echosline artikala** kroz dobavljački dodatak u Barberland. Provjera klasične Woo blagajne može teći paralelno. Javna objava trgovine i stvarna isporuka nisu uvjet za ovaj pilot.

| Redoslijed | Provjera | Ishod |
| --- | --- | --- |
| 1. Priprema dodataka | Pripremi dobavljački endpoint za katalog s popisom dopuštenih SKU-ova ili izvornih Woo ID-jeva, zasebnim ključem i potpisanim HTTPS zahtjevom s Barberlanda. Na Barberland strani pripremi uvoz samo u skice. Provjeri ponašanje na izoliranim Woo kopijama. | Ispravan zahtjev vraća samo odabrane artikle. Pogrešan potpis ili nedopušteni artikl odbija se. |
| 2. Prvi spoj s Echoslineom | Jan navodi 2–3 SKU-a i potvrđuje cilj za probu dodatka. Po odobrenju postavi ili konfiguriraj samo katalog. Barberland povlači naziv, SKU, prikladnu varijantu, slike, opis i cijenu u skice. Brojčanu zalihu prikaži samo kad postoji u izvornom Woo zapisu. | Isti artikli postoje kao skice, s očuvanim izvornim identitetom. Ponovljeni uvoz osvježi iste zapise. Provjereni su vidljivi rezultati na obje strane. |
| 3. Povratni test komunikacije | Nakon prolaza kataloga, pošalji jedan označeni probni radni nalog iz Barberlanda na odobrenu Echosline probnu okolinu. Ponovi isti zahtjev i otkaži nalog. Na lokalnoj kopiji ili izdvojenom probnom fondu provjeri rezervaciju i povrat količine. | Echosline potvrđuje jedan povezani nalog i jedan otkaz za istu referencu. Količina u probnom fondu vraća se na početnu vrijednost. |

Izvorne Echosline spremišne količine i narudžbe kupaca ostaju u postojećem načinu rada. Katalog prikazuje nepoznatu količinu kad Woo njome ne upravlja. Ključevi i identifikatori odabranih pilot artikala drže se u konfiguraciji, izvan javne dokumentacije. Prva faza odobrenja odnosi se na katalog. Pisanje podnaloga ili rezervacija na stvarnoj Echosline instalaciji traži odobrenje tog zasebnog koraka. [Opseg i pristup](../../AGENTS.md)

### Probno izdanje veze kataloga 0.1.0

- Isti ZIP dodatak radi kao uvoznik na `https://barberland.hr`, a na dobavljačevoj instalaciji kao izvoznik. Veza se uključuje administratorski na obje strane s istim zasebnim ključem od 64 heksadecimalna znaka. Na Barberlandu se unosi glavna HTTPS adresa dobavljača. Na obje strane upisuju se isti parovi `Woo ID:SKU` ili `Woo ID:EAN`.
- Izvoznik nudi isključivo potpisani čitajući GET endpoint za odabrane objavljene jednostavne proizvode ili konkretne objavljene varijacije. Uvoznik provjerava identitet i valutu svakog zapisa te sprema naziv, kratki opis i opis, cijenu i glavnu sliku u WooCommerce skicu. Brojčana zaliha ostaje podatak o izvornom zapisu. Objavljena ili obrisana odredišna stavka i tuđi SKU zaustavljaju uvoz.
- Na Barberlandu **WooCommerce → Barberland katalog → Uvezi u skice** pokreće provjeru i uvoz. Ponovljeni uvoz zadržava ID skice i postojeću kopiju nepromijenjene glavne slike. Izvorni kataloški i skladišni podaci se samo čitaju.
- Produkcijski pokus obuhvaća dva proizvoda koja je Jan odabrao. Postavke parova i ključ spremaju se na ciljane instalacije. Kreiranje radnih naloga i rezervacije pripadaju drugoj fazi.
- Paket nastaje naredbom `python3 tools/build-plugins.py` kao `artifacts/barberland-catalog-bridge-0.1.0.zip`. [Lokalna provjera](../../tools/test-catalog-bridge.py) pokreće odvojene Woo baze i stvarni HTTP između kopija. Provjera pokriva potpis, odbijanje neodobrenih zahtjeva, SKU i EAN, skice, osnovnu sliku, stanje i ponavljanje uvoza.

Lokalna provjera izdanja 0.1.0 prošla je 22 testa s klasičnom Woo pohranom i 22 s HPOS-om. U oba prolaza izvezena su dva izmišljena proizvoda iz odvojene Woo baze kroz HTTP, uvezena kao skice, a ponovljeni zahtjev zadržao je iste ID-jeve proizvoda i slika. U tim prolazima produkcijske instalacije nisu bile dio testa.

## Odgođeni produkcijski scenariji P0–P7

Ostatak plana čuva ranije razrađene scenarije. Spominjanje Echosline/Nishman instalacije, čitanja stocka ili privremenih promjena ispod nije aktualna dozvola; primjenjuje se MASTER RULE i lokalna simulacija dok korisnik ne odredi novu konkretnu radnju.

## P0 — kratka inventura i oporavak

Zabilježiti WP/Woo/PHP, HPOS, checkout, stock dodatke, e-mail hookove, dashboard status filtere i način dolaska Synesis zalihe. Prije produkcijske instalacije imati odgovarajuću sigurnosnu kopiju i mogućnost brzog gašenja vlastitih hookova; ne planirati vraćanje cijele baze nakon što se dogodi stvarna prodaja.

Odabrati nekoliko Echosline artikala s dovoljno robe i provjeriti postoji li brojčana količina u Woo ili samo u Synesisu. Ako Woo quantity nema broj, posebno odrediti testnu količinu/overlay i sačuvati manage_stock/backorders postavke; fizičkih 100 komada nije automatski Woo stock=100. Početno dovoljni su simple i jedna varijacija, jedan jeftin i jedan skuplji proizvod. POC nabavni cjenik je ilustrativan, nije Friskov ugovor.

## P1 — prva izvediva vertikala

Razviti najmanji Hub/Supplier par: sigurno povezivanje, allowlist kataloga, uvoz 3–5 proizvoda na Barberland kao skice, odobravanje, stock prikaz i jedan jasno označen radni nalog u standardnom Echosline Woo order list/detailu. Slike, naziv, SKU, varijanta i količina ostaju vidljivi. Prodajni opisi/cijene postojećeg partnerova webshopa se ne mijenjaju.

Prvi pokus bez GLS slanja: Barberland testna kupnja → Echosline nalog → rezervacija odabranog artikla → otkaz → auditirano oslobađanje. Ne graditi sve financijske kartice prije ovog temeljnog prolaza.

## P2 — kontrolirane količine na Echoslineu

Uvesti testni budget po artiklu (npr. najviše 5 komada), jedinstvenu referencu i audit promjene. Ako je početno 100, test -5 daje 95. Ako se u međuvremenu stvarno proda 1, trenutnih 94 + povrat naših 5 treba dati 99, ne početnih 100. Ako je neki vanjski proces prepisao stanje ili se ne može dokazati pripadnost delte, ne vraćati broj naslijepo nego provesti usklađivanje.

Provjeriti retry, dvostruki commit, otkaz, promjenu količine i isteklu privremenu rezervaciju. Test zadnjeg komada na stvarnom javnom artiklu nije nužan prvi produkcijski pokus: konkurentnost dokazati na privatnom POC fondu ili kasnije ograničenim scenarijem. Nije dopušteno lažno ukinuti redovnu prodaju svih artikala radi testa.

## P3 — stvarne GLS naljepnice i reference

Na odobrenim testnim podacima automatski kreirati naljepnicu, spremiti jedan parcel ID, ispisati PDF od pozicije 1–4 i ponoviti ispis bez drugog paketa. Šest naljepnica od pozicije 1 zauzima dva A4 lista; sedma počinje na 3 na drugom listu. Nakon pokusa potvrditi povlačenje pošiljaka/naljepnica u GLS-u i sačuvati audit. Brisanje lokalnog PDF-a nije dokaz GLS otkaza niti jamstvo da ne postoji trošak poziva prema ugovoru.

Odvojeni Janov pokus: na nekoliko stvarnih Nishman pošiljaka izraditi ili ispravno zamijeniti jednu važeću naljepnicu s odabranom Client/COD referencom; ostaju stvarni kupac, iznos i prodajni izvor Nishman. Jan pri doznaci provjerava može li se ta referenca upariti s narudžbom. Referentni prefiks za probu nije `_barberland_origin` i ne smije poništiti redovnu Nishman proviziju. Bez izlaganja kupčevih podataka u javnom repozitoriju.

## P4 — Nishman početno read-only

Uvoziti odabrani katalog i stock bez izmjene Synesisa ili Slanje na web postavki. Promatrati barem jedan stvarni update i evidentirati vrijeme/sadržaj promjene na odabranom artiklu. Ako se želi testirati stvarni minus/release, prvo dokazati kako ga vanjski push može prepisati. Ne pretpostaviti ERP potvrdu koju trenutačni tok nema.

Privremena rezervacija može biti dodatna evidencija uz izvorni stock; konačno razduženje treba uskladiti s postojećim ručnim postupkom. POC ne proširuje projekt na novu Synesis integraciju, ali ne smije tvrditi da samo Woo GET/PUT rješava overwrite.

## P5 — dva dobavljača, hibrid i kupčeve izmjene

Scenariji: samo jedan izvor; dvije izravne pošiljke; objedinjavanje; hibrid izravno sada + zajednički ostatak kasnije. Lokacije i neke logističke događaje možemo simulirati, dok su dodaci na stvarnim stranicama. Kupčeva dostava 7 ukupno ili 0 iznad 40 robe, COD očuvan po paketima i neovisni rokovi. Testirati 39,99 / 40,00 / 40,01 te radne dane/GLS prozor 11–15.

Otkaz i uklanjanje artikla prije predaje; replan/COD nakon naljepnice; utrka s predajom; dio predan, dio još kod partnera. Automatski tracker na stvarnim dostupnim pošiljkama i zasebno simulacija djelomične dostave/povrata. Ne mijenjati stanje stvarne uredne narudžbe radi simulacije.

## P6 — financije bez kontaminacije postojećeg dashboarda

Postojeći woo-sales-dashboard zasad se ne mijenja, prema izričitoj korisnikovoj odluci. On još ne podržava novi Barberland 0 bucket. Zato lažne POC naloge na Nishmanu držati izvan processing/completed i redovnog obračuna, uz poseban testni status/kontekst. Sam origin meta ili prefiks ne jamči nultu proviziju.

Ispravnost budućeg 0 pravila dokazati specifikacijom/izoliranom računicom; produkcijski prihvat te funkcije čeka kasniju odobrenu izmjenu dashboarda. Pred stvarne Barberland prodaje kroz Nishman to mora biti riješeno, bez zahtjeva da sada mijenjamo taj repozitorij.

Za vanjskog partnera ilustracija 100 - 70 - 7 = 23 i 11,50 / 11,50 ostaje samo primjer. Za Nishman koristiti dogovoreni Standard Commission: na S=100 referentno 42,86 robne razlike; minus 7 daje 35,86 i 17,93 / 17,93 prije drugih troškova. Zajednički troškovi uvijek prethode 50/50; eventualna Hogarova naknada zasebno samo iz Janova dijela. Procjena je odvojena od stvarno odobrene isplate. Nema testne fakture ili bankovne isplate. Pripremiti listu za postojeći ručni račun u Synesisu, ne razvijati automatsku fiskalizaciju.

## P7 — demonstracija i sljedeći gate

Demonstracija: Barberland kupnja → standardni partnerov Woo nalog → PDF → spremno → praćenje → korektan otkaz/obračun. Jasno razlikovati što je stvarno dokazano, što simulirano i što je samo nacrt. Završiti pokus usklađenjem testnih količina i provjerom otvorenih rezervacija/naljepnica.

Prije Friska potrebno je imati ponovljiv prolaz, zaštićenu redovnu prodaju i operativni pregled. Prije stvarne javne Barberland prodaje trebaju ugovori/uvjeti, potvrđeni GLS tok i reference, poslovni cjenik, razriješena nulta Nishman komisija i postupak očuvanja rezervacije uz postojeći stock push. POC ne mora čekati potpis Friskova ugovora da bi razvoj počeo.

## Provjera drugog GLS prikupa

Jan predlaže vlastiti pokus prikupa s druge adrese kao simulaciju Friska. Zabilježiti odabranu lokaciju, datum, jednu stvarnu pošiljku i potvrdu prikupljanja; ne slati zahtjev za prikup bez konkretnih podataka i kontrole operative. Uspješan prikup ne dokazuje automatski tko dobiva COD ili što se vidi u doznaci: to zasebno provjeriti na izvještaju/naplati. Pristup hostingu prema [planu pristupa](access-and-deployment.md); sve tri stranice dijele MyDataKnox paket.

## Početna pripremna provjera — 2026-12-09

Odrađena je inventura samo Barberlandove Woo Status stranice, bez izmjene podataka/postavki. Poznate su instalirane WP/Woo/PHP verzije i klasični checkout; [pristupi](access-and-deployment.md) navode nalaz. SSH ključ je prema korisniku authorized, a izravna veza nije uspostavljena zbog DNS neuspjeha prije autentikacije. To ne blokira lokalnu izradu izvornog koda, ali stvarna instalacija i integracijski test na Barberlandu još nisu napravljeni.

Prvi mali cilj ostaje: sintetički katalog od 3–5 artikala → Barberland testna narudžba → simulirani dobavljački nalog i rezervacija → otkaz i povrat simulirane količine. To prvo dokazuje tok bez pristupa drugim webshopovima. Nakon toga proširiti na tri pravila dostave, ukupni COD i odvojene rokove; stvarni GLS adapter dolazi poslije. Test simuliranog dobavljača nije dokaz da rade stvarna sinkronizacija, konkurentnost izvornog stocka, GLS ili fiskalizacija.
