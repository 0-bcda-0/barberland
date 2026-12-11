# GLS: istraživanje, automatske naljepnice i ispis

> **MASTER RULE — 2026-12-09:** operativni rad dopušten je samo na Barberlandu. Ostale produkcijske stranice i zajedničke hosting postavke ne dirati. Raniji Echosline/Nishman POC koraci u ovom dokumentu nisu aktualna dozvola za izvođenje; vrijedi [AGENTS.md](../../AGENTS.md).

Provjereno 2026-12-08. Nije izvršen stvarni GLS zahtjev. Pregledani su službeni WordPress dodatak **GLS Shipping for WooCommerce 1.5.8** i MyGLS dokumentacija. Ovo je odluka o smjeru POC-a, ne potvrda Hogarovih ugovornih ovlasti.

Jan je 10.12.2026. potvrdio mogućnost prikupa s različitih adresa pod Hogarovim ugovorom i uplate pouzeća Hogaru. Za API pristup i prvu provjeru slijedi [MyGLS sandbox pilot](../engineering/mygls-sandbox-pilot.md).

Lokalni Hub ima [GLS simulaciju](../engineering/poc-mariadb-gls.md) s pripremom paketa iz Woo narudžbe, provjerom ukupnog pouzeća, A4 PDF-om i praćenjem po paketu.

## Što smo pronašli

Službeni dodatak ima skupne operacije, položaj ispisa, reference, više računa i provjeru statusa. U pregledanom kodu nalaze se filter `gls_shipping_for_woocommerce_api_get_pickup_address`, hook `gls_label_generated`, metoda `generate_single_order_label()` i AJAX provjera statusa. To su opažanja verzije 1.5.8, ne stabilan ugovor našeg projekta s budućim verzijama. Nije pronađen opći periodični tracker: pronađeni zakazani poslovi odnose se na migraciju naljepnica. [S09]

MyGLS dokumentira odvojenu pripremu i dohvat PDF-a, A4_2x2 i početni PrintPosition, ClientReference/CODReference te pojedinačni i skupni dohvat statusa. Detalje i ograničenja potvrditi protiv API-ja dostupnog na našem računu. [S06]


### Provjera 1.5.8 na lokalnom WooCommerceu

Šest provjera prošlo je na WordPressu 7.1.5 i WooCommerceu 11.3.1 s HPOS-om. Na sintetičkim Woo nalozima pozvan je tvornički GLS generator podataka za zahtjev. Provjera pokriva sadržaj zahtjeva. Za administratorsko sučelje, aktivaciju dodatka i stvarni GLS poziv potrebne su zasebne provjere.

| Scenarij | Što je lokalno potvrđeno |
| --- | --- |
| Jedna obična Woo narudžba s payment method `cod` | GLS zahtjev koristi ukupni iznos narudžbe i podržava A4 početnu poziciju 4. |
| Dvije naljepnice iz iste Woo narudžbe | Zahtjev šalje jednu stavku s `Count=2`, jednom adresom prikupa i jednim iznosom od 134,00 €. |
| Dvije zasebne Woo narudžbe | Zahtjev ima dva unosa s 100,00 € i 34,00 €, dvije COD reference i različite adrese prikupa putem filtra. |
| Barberlandova trenutačna lokalna metoda `barberland_poc_cod` | Tvornički generator GLS zahtjeva izostavlja COD iznos za tu metodu. Prije uporabe treba mapiranje plaćanja ili paketni adapter. |

Za početak je službeni dodatak kandidat za jedan izravni paket iz jedne Woo narudžbe na Hubu. Podijeljena narudžba treba paketni tok koji zna iznos naplate i adresu prikupa za svaki paket. Dodatak može označiti Woo nalog dovršenim pri izradi naljepnice kad je uključena postavka `auto_complete_order`. U Barberlandovom toku status dostave treba podatak o stvarnoj isporuci, pa tu postavku ostavi isključenu.

Reprodukcija na svježem MariaDB demo paru iz [uputa za POC](../engineering/poc-release.md), s izvornim službenim dodatkom 1.5.8 raspakiranim izvan repozitorija:

```sh
php tests/official-gls-payload.php /putanja/do/demo/peers/hub /putanja/do/gls-shipping-for-woocommerce
```

## Preporučeni smjer

POC prvo uspoređuje službeni dodatak i tanki centralni MyGLS adapter. Produkcijski cilj je **jedan vlasnik kreiranja pošiljki na Hubu**, uz Hogarove vjerodajnice samo ondje. Ne instalirati Hogarov glavni GLS pristup kod svakog partnera. Službeni dodatak može poslužiti kao kontrolni primjer i opcionalni centralni adapter ako testovi potvrde per-package iznose, različite prikupne adrese, pozadinske poslove i sigurne ponovne ispise. Ne forkati njegov cijeli kod niti spajati kroz nestabilne privatne metode bez verzijske zaštite.

Ako to zahtijeva borbu s njegovim order-level pretpostavkama, mali transportni adapter prema službenom API-ju prikladniji je: naš Hub već zna shipment_id, COD i origin. To je inženjerska preporuka za provjeru, ne tvrdnja da službeni dodatak ne može raditi.

## Od narudžbe do PDF-a

1. Hub potvrdi plan, rezervacije, adresu, broj paketa i iznos naplate.
2. Za izravni dio automatski pripremi pošiljku i naljepnicu; kod čekanja ture ne pravi kupčevu naljepnicu na partnerovoj adresi.
3. Supplier u Woo narudžbi pokaže status pripreme PDF-a i gumb za postojeću naljepnicu. Nema ručnog prepisivanja forme.
4. Ugovoreni datum prikupa nije automatski trenutak stvaranja PDF-a: može biti sljedeći mogući radni termin.
5. „Preuzmi PDF” ili „Ispiši od položaja 3” ne kreira drugu pošiljku. Svaki retry čuva prethodni identitet i broj.
6. GLS prikup slijedi spremnost i potvrđeni transportni tijek. Print/PDF download nije dokaz fizičke predaje.

Sigurnije je čuvati stanje prepared / label_ready / pickup_requested odvojeno. Ako API odbije isti broj za ponovni ispis, riješiti postojeći dokument/reprint operaciju; ne ponoviti kreiranje novog paketa.

## A4 papir i pozicije

| Pozicija | Položaj na listu |
| --- | --- |
| 1 | Gornje lijevo |
| 2 | Gornje desno |
| 3 | Donje lijevo |
| 4 | Donje desno |

Šest naljepnica od pozicije 1 zauzima **dva fizička A4 lista**: prvi pun, drugi s naljepnicama na 1 i 2. Sljedeća može početi na 3; ne radi se o dva i pol lista.

Jan potvrđuje da MyGLS-ov dijalog odabirom 1–4 označava prvi slobodni kvadrant za jednu ili više odabranih adresnica. Predloženi ispis slijedi isti redoslijed. Označi jedan ili više svojih paketa, odaberi početnu poziciju i preuzmi PDF za A4_2x2. Za partnera se može pamtiti zadnja odabrana/sugerirana pozicija, ali ne smije automatski tvrditi da je list potrošen samo zato što je PDF preuzet. Stvarni ispis može biti otkazan, neuspješan ili na drugom pisaču.

Početni MVP: ručni izbor pozicije uz sugestiju. Kasnije: odvojeni print station, ispisni posao i potvrda „Ispisano”; zaključavanje kod više operatera. Ako list ima proizvoljne rupe (npr. slobodni 1 i 4), početna pozicija nije puna maska slobodnih mjesta: zasebni ispisi ili kasniji vlastiti raspored, bez prekrivanja naljepnica. Prvo koristiti izvorni PDF raspored API-ja, bez ručnog crtanja barkoda ili rastezanja.

Tehnička kontrola: isti parcel_id/number prije i poslije reprinta, PDF stvarne veličine 100 %, bez fit-to-page ako narušava mjerilo, test skeniranja i orijentacije na stvarnom papiru/pisaču. Termalni pisač je moguća kasnija opcija, nije obavezna investicija partnera.

## Automatsko praćenje

Hub u pozadini provjerava aktivne pošiljke, početno predloženo svakih 30 minuta u razdoblju očekivanog prometa, uz backoff i dogovorene API limite. Raspored je na Hubu, ne u Nishmanovu analitičkom dashboardu. Koristiti skupni dohvat gdje je podržan, pojedinačni fallback i pouzdan cron/worker. Ne zahtijevati da partner klikće „provjeri status” na svakoj narudžbi.

Čuvati sirovi kod, vrijeme događaja i mapirani interni status po paketu; otprema, dostava, povrat i problem ne smiju biti jedna Woo zastavica. Cijela kupnja je dostavljena tek kada svi aktivni dijelovi budu dostavljeni; djelomična isporuka ostaje vidljiva. Zastarjeli odgovor ne poništava noviji događaj. Konačni delivered nije zabrana evidentiranja kasnijeg stvarnog povrata.

Status pošiljke nije dokaz doznake. Automatizacija isporuke ne rješava bankovno uparivanje: COD izvještaj/reference i dalje su zasebni adapter/centralni uvoz.

## Reference i prikazani naziv

Predložene kratke reference `BL-<order>-<parcel>` i odgovarajuća COD referenca, unutar potvrđenih duljina i dopuštenih znakova. Treba testirati vidi li se ta referenca u GLS izvozu/bankovnoj doznaci. Naziv u pickup-address polju nije pouzdano rješenje uparivanja banke.

Na dostavljenoj slici naziv ugovornog klijenta u izborniku razlikuje se od naziva prikupne adrese. Promjena Ime → Barberland ne mijenja automatski nositelja GLS ugovora, račun za isplatu ili fakturiranje. Zoran treba potvrditi stvarni ClientNumber/ugovornu pravnu osobu i ovlasti prije produkcije. Osobni kontaktni podaci i broj klijenta sa slike nisu prepisani u javni repo.

Ako GLS dopušta prikaz brenda, koristiti odobreni naziv uz Hogar kao pravnog prodavatelja. Ne mijenjati pravni identitet radi kozmetičkog označavanja prometa.

## Što još treba dokazati POC-om

Jedno automatsko kreiranje; siguran reprint na 1–4; skupni PDF 6 naljepnica; sedma na 3; drugi prikup; centralna naplata; otkaz prije prikupa; tracker bez klikanja; referenca u COD izvještaju; stvarna povratna adresa. Javna dokumentacija ne potvrđuje cijeli taj poslovni niz za postojeći račun.

## Odobreni stvarni GLS pokusi

Jan nema MyGLS sandbox račun. Za prvi usporedni prolaz odobrio je izradu jedne probne adresnice na postojećem Hogarovu računu i može je obrisati nakon provjere. Koristi portal s jasno odvojenim ispisom i prikupom. [Postupak i opseg](../engineering/mygls-sandbox-pilot.md#prvi-test-na-postojećem-mygls-računu)

Korisnik dopušta stvarnu izradu pa povlačenje probnih naljepnica, te osobno testiranje prefiksa na nekoliko postojećih stvarnih Nishman pošiljaka. POC stoga ne zahtijeva isključivo testni GLS račun. Mode live_label odvojen je od automatske najave prikupa i stvarnog slanja; očuvati audit i potvrdu povlačenja, ne samo ukloniti PDF lokalno. Jedna stvarna pošiljka smije imati samo jednu važeću naljepnicu.

Za probu reference na pravoj Nishman narudžbi mijenja se samo ugovorena GLS referenca/prefiks, ne prodajni izvor narudžbe, COD, adresa ili Janova redovna Nishman provizija. BL/BLTEST na transportnoj referenci nije kanonski `_barberland_origin`. Jan promatra stvarnu doznaku i javi što se u njoj vidi; ne kreirati drugu aktivnu naljepnicu za isti paket.

## Pokus preuzimanja s druge adrese

Jan može organizirati prikup na drugoj odabranoj adresi kao simulaciju Friska. Potrebno odvojeno dokazati: fizički prikup, ispravnog ugovornog nalogodavatelja, adresu povrata, primatelja COD-a i dostupnu referencu. Jedan uspješan prikup nije dokaz svih financijskih uvjeta. Točna adresa/termin/paket još nisu zadani i ovim zapisivanjem ništa nije naručeno.

## Pregled MyGLS SearchExport CSV-a

U izdanju 0.9.0 **Barberland POC → GLS simulacija → Pregled MyGLS popisa paketa** prima SearchExport CSV iz MyGLS-a. Prihvaća razdjelnik točka-zarez, UTF-8 ili Windows-1250 i iznose s decimalnim zarezom. Pregled prikazuje pripadajuće brojeve, statuse, datume isporuke, iznose i reference. Imena primatelja i izvorni CSV se ne spremaju.

Hub pri potvrdi narudžbe automatski dodjeljuje jedinstvenu referencu svakom paketu, primjerice `BL-2045-1` i `BL-2045-2`. Referenca je vidljiva na popisu paketa i probnom A4 PDF-u. Kod ručne izrade GLS adresnice operater prepisuje tu vrijednost u **Referenca klijenta**. Format koristi 20 ili manje znakova. Identifikacija koristi isključivo taj stupac. Ime pošiljatelja i referenca pouzeća ne utječu na pripadnost Barberlandu. [MyGLS upute](https://gls-group.com/HR/media/downloads/MyGLS_HR_kratke_upute.pdf#page=11) · [API, polja pošiljke](https://api.mygls.hr/docs/MyGLS_API.pdf#page=9)

**Prikaži pakete** provjerava datoteku i spaja identične duplikate. **Ažuriraj statuse** traži točno podudaranje s postojećim pripremljenim paketom i jednak iznos pouzeća. Jedan GLS broj može biti vezan uz samo jedan paket. Sukob broja, iznosa ili valute poništava cijeli upis. Nepovezane reference se broje i ostaju u pregledu.

Status `DeliveryInProgress` bilježi paket u dostavi, a `Delivered` dostavu. `BeforeDelivery` i nepoznati statusi ostavljaju postojeću fazu isporuke. Stari CSV ne vraća paket u raniju fazu. Kupac vidi GLS broj i fazu svakog paketa na potvrdi narudžbe. Prikaz i uvoz rade lokalno s izvoznom datotekom.

Stupac pouzeća iz adresnice služi provjeri iznosa planiranog za kupca. Za primitak uplate postoji zaseban uvoz probne doznake. Može upotrijebiti GLS broj paketa već povezan na Hubu. Stvarni format uplate i izvještaja Hogarova ugovora još treba potvrditi. [Probne doznake](../engineering/verification-0.8.0.md#probne-doznake)

## Stvarni oblik izvoza s mygls.hr

Korisnik je 11.12.2026. poslao izvoz s **mygls.hr → DynamicReport → SearchExport**, s izmišljenim podacima. Na tom se portalu danas ručno rade adresnice i prati status. Datoteka nije spremljena u repozitorij. Test u `tests/domain.php` ponavlja njezin raspored s drugim izmišljenim vrijednostima.

- Kodiranje Windows-1250, razdjelnik točka-zarez, vrijednosti u navodnicima, prazno polje kao `" "`, točka-zarez na kraju svakog retka.
- 18 stupaca: Status, Broj paketa, Praćenje paketa, Korisnički broj, Korisničko ime, Ime pošiljatelja, Referenca klijenta, Ime primatelja, Zemlja isporuke, Grad isporuke, Poštanski broj, Iznos pouzeća, Valuta pouzeća, Referenca pouzeća, Datum ispisa, Datum isporuke, Usluge, Težina.
- Datum je u obliku `12/11/2026 6:16:07 AM` (mjesec/dan). Iznos pouzeća ima decimalni zarez (`30,50`).
- Hogarove postojeće adresnice već nose **Referencu klijenta** u obliku `N-<narudžba>-<paket>`. Barberland koristi isti uzorak s prefiksom `BL-`. Uvoz uzima samo `BL-` retke, a ostale Hogarove pakete broji kao pregledane i ignorira.
- Referenca pouzeća je prazna. Za uparivanje doznake zato vrijedi broj paketa, ne referenca pouzeća.
- Nema cijene dostave, ulice ni telefona. Težina je 0.

Postojeći uvoz čita tu datoteku bez izmjene. Kad su reference zamijenjene oblikom `BL-`, oba su paketa prepoznata s ispravnim pouzećem u centima (2300 i 3050). Time su stupac i oblik reference potvrđeni. Janov paket još treba pokazati da se ručno ili automatski upisana `BL-` vrijednost pojavi u istom stupcu.

## Automatsko praćenje preko MyGLS API-ja

Službeni dodatak **GLS Shipping for WooCommerce 1.5.8** (autor GLS, podržava Hrvatsku) provjerava status samo na klik u narudžbi (`GetParcelStatuses`). Nema zakazanog praćenja, ne mijenja Woo status po dostavi i kupcu ne prikazuje praćenje. Opcija „Auto Complete Order” označava narudžbu dovršenom već pri izradi naljepnice, pa ostaje isključena. Na wordpress.org je testiran do WordPressa 6.9. Za Barberland zato ne preuzimamo njegov tracker, nego Hub izravno zove API.

Prema [MyGLS API dokumentaciji](https://api.mygls.hr/docs/MyGLS_API.pdf) (verzija 25.12.11):

- REST ili SOAP na `https://api.mygls.hr/ParcelService.svc/json/<metoda>`, testno `https://api.test.mygls.hr/…`. Prijava je MyGLS korisnik, lozinka kao SHA-512 i ClientNumber.
- `GetParcelListStatuses` vraća do 100 paketa po zahtjevu: broj paketa, ClientNumber, **ClientReference**, težinu i povijest statusa (StatusCode, StatusDate, DepotCity, StatusDescription, StatusInfo).
- `GetParcelList` vraća pakete po rasponu datuma ispisa ili prikupa.
- Nema webhooka; status se dohvaća. Greška 31 javlja isti zahtjev pet puta u pet minuta, pa ponavljanje mora imati odmak.
- Važniji kodovi: 1 predan GLS-u, 4 u dostavi danas, 5 dostavljen, 11–20 neuspjela dostava s razlogom, 23 i 40 vraćen pošiljatelju.

### Kako radi na Hubu

Hub od rc.2 sam pita MyGLS (`MyGlsApiTracking`, `MyGlsTracker`):

1. **Postavke:** u administraciji Huba, **Barberland → GLS simulacija → Automatsko praćenje (MyGLS API)**. Upisuju se ClientNumber, e-mail API korisnika, lozinka i okruženje (MyGLS test ili produkcija). Lozinka ostaje samo u opcijama Huba. Prazno polje zadržava spremljenu lozinku, a stranica je nikad ne ispisuje. MyGLS dobiva samo SHA-512 sažetak.
2. **Raspored:** nakon spremanja Action Scheduler pokreće provjeru svakih 30 minuta. Gumb **Provjeri MyGLS sada** pokreće je odmah. Brisanje postavki zaustavlja raspored.
3. **Koji se paketi prate:** pripremljeni i predani paketi. Prate se i otkazani paketi bez zabilježenog kasnog skena, jer bi ih GLS mogao ipak prevoziti. Dostavljeni i vraćeni paketi se više ne pitaju.
4. **Povezivanje broja:** paket bez GLS broja traži se u `GetParcelList` za zadnjih 14 dana ispisa, prema Referenci klijenta `BL-…`. Reference drugih prefiksa, npr. Hogarove `N-…`, se preskaču. Dva različita broja za istu referencu zaustavljaju provjeru za ručnu provjeru.
5. **Statusi:** `GetParcelListStatuses` se zove u serijama do 100 brojeva. Paket pod drugim ClientNumberom se preskače. Povijest statusa preslikava se ovako:

   | GLS kod | Stanje paketa |
   | --- | --- |
   | 23 ili 40 | vraćen |
   | 5, 54, 55 ili 58 | dostavljen |
   | bilo koji kod osim 51 i 52 | predan GLS-u |
   | samo 51 ili 52 (podaci uneseni, paket još nije predan) | bez promjene |

6. **Upis:** isti uvoz kao za CSV (`MyGlsTrackingImport`), pod zaključavanjem poslova s otkazom u tijeku. API ne daje iznos pouzeća, pa planirano pouzeće provjerava samo CSV. Otkazani paket koji GLS prevozi broji se kao sukob za ručnu provjeru.
7. **Greške:** greška 31 (isti upit 5 puta u 5 minuta), druga greška ili izostanak odgovora ne mijenjaju pakete. Poruka ostaje na stranici do sljedeće provjere.

CSV uvoz ostaje ručni rezervni put. Lokalne kopije blokiraju svaki vanjski HTTP zahtjev (`tools/local-isolation.php`), pa ni testno okruženje MyGLS-a odande nije dostupno bez zasebnog odobrenja. Za stvarno praćenje treba zaseban MyGLS API korisnik od Hogara. Prvo se provjerava na MyGLS testnom okruženju, a produkcija se uključuje tek uz odobrenje za isporuku na barberland.hr.

**Testovi:**
- `tests/domain.php`: preslikavanje kodova, povezivanje brojeva, serije od 100, tuđi ClientNumber i `N-` reference, povrat, sukob otkazanog paketa, greške 31 i 14 te nedostatak odgovora.
- `tests/classic-checkout.py` (`mygls_api_tracking`): na Woo kopijama Hub preko vlastite administracije sprema postavke i odgovara na grešku 31. Zatim jednom provjerom povezuje i pomiče oba paketa. Zahtjevi idu na lažni MyGLS u testnom dodatku (`pre_http_request`), pa nijedan ne napušta računalo.

## Cijena dostave

Obračun s partnerima koristi fiksni standard **7 EUR po paketu** (vidi [odluke](../project/decisions.md)). Stvarna GLS cijena paketa ne mijenja isplatu partneru ni iznos kupcu. Zato za pilot nije nužna.

Treba nam za kontrolu: je li standard 7 EUR stvaran, koliko koštaju povrat i nepreuzimanje te koliko iznosi naknada za pouzeće. Ni SearchExport ni API ne sadrže cijenu. Izvor je GLS-ova **specifikacija mjesečnog računa** i **izvještaj o doznaci pouzeća**. Za uparivanje po paketu korisni su ovi stupci:

| Izvor | Stupci | Zašto |
| --- | --- | --- |
| Specifikacija računa | broj paketa, datum, usluga (COD, povrat), osnovna cijena, dodaci (gorivo, pouzeće), PDV | usporedba sa standardom 7 i trošak povrata po `BL-` paketu |
| Doznaka pouzeća | broj paketa, naplaćeni iznos, naknada, datum i referenca uplate | potvrda da je kupčev novac stvarno stigao prije isplate partneru |

Dovoljan je jedan stvarni mjesečni primjer svakog izvoza s izmišljenim ili zamaskiranim podacima. Uvoz doznake po broju paketa već postoji. Uvoz specifikacije računa izrađuje se kad stigne primjer.
