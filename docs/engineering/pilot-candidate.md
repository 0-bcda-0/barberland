# Kandidat za pilot 1.0.0-rc.2

Kandidat dovršava tok od kupnje do obračuna na izoliranim Woo kopijama. Hub prima narudžbu i dijeli je na podnaloge po dobavljaču. Hub centralno izrađuje GLS adresnicu i šalje je dobavljaču. Dobavljač u svom WooCommerceu vidi nalog, ispisuje naljepnicu i potvrđuje predaju. Hub vodi pakete, doznake i mjesečni obračun. Ništa od toga ne radi na produkcijskim stranicama: oba dodatka i dalje se aktiviraju samo na lokalnoj kopiji.

## Što je novo u odnosu na 0.9.0

### Dobavljač ispisuje naljepnicu i potvrđuje predaju

Nakon potvrde narudžbe Hub za svaki izravni paket izrađuje simuliranu adresnicu s Referencom klijenta. Šalje je dobavljaču potpisanim zahtjevom. Svaka adresnica ide u četiri PDF-a, za A4 početne pozicije 1–4. Dobavljač na standardnom ekranu Woo narudžbe vidi tri koraka: uzmi artikle, zalijepi naljepnicu, potvrdi predaju.

- **Ispiši GLS naljepnicu** preuzima postojeći PDF za odabranu poziciju. Ponovni ispis daje isti dokument i ne izrađuje novu pošiljku. Gumbi Barberlandova bloka vezani su atributom `form` na vlastite obrasce izvan Woo obrasca narudžbe, pa klik ide na `admin-post.php`, a Woo i dalje sprema narudžbu svojim gumbom.
- **Predano GLS-u** ili **Predano Barberlandu** (kod objedinjavanja) bilježi fizičku predaju kod dobavljača. Izravni paket bez naljepnice ne može se označiti predanim.
- Hub pri sljedećem prolazu reda poslova pročita predaju. Izravni paket prelazi u stanje „U dostavi”.
- Dobavljač vidi samo svoj nalog, nabavnu vrijednost i pouzeće svog paketa. Kupčev e-mail i tuđe naljepnice ne dobiva.

Sav promet ide od Huba prema dobavljaču, kao i do sada. GLS vjerodajnice ostaju samo na Hubu. Stvarnu MyGLS izradu adresnice zamjenjuje simulacija dok Hogarov račun ne potvrdi novu referencu ([GLS postupak](../operations/gls-labels-tracking.md)).

### Otkaz jednog paketa prije predaje

Kupac na potvrdi narudžbe uz svaki paket koji se smije otkazati vidi gumb **Otkaži paket**. Prvi korak samo prikazuje artikle i novo ukupno pouzeće. Promjena nastaje tek potvrdom. Hub tada oslobađa podnalog dobavljača i njegovu Woo zalihu. U kupčevu Woo narudžbu upisuje povrat bez kretanja novca i bez povrata zalihe na Hubu.

Samostalni djelomični otkaz dopušten je samo kad ne mijenja ostale pakete:

- paket nije predan kod dobavljača ni skeniran kod GLS-a;
- ostaje barem jedan drugi aktivni paket (zadnji paket ide kroz otkaz cijele narudžbe);
- paket ne nosi kupčevu naplatu dostave;
- ostatak ne gubi besplatnu dostavu (roba ostaje iznad 40 EUR).

U ostalim slučajevima kupac dobiva poruku da promjenu potvrđuje Barberland. To odgovara [pravilu](../operations/cancellations.md) da se kupcu ne dodaje nova naplata bez jasne potvrde.

Utrka s predajom rješava se kod dobavljača. Njegov zapis je jedini izvor fizičke istine. Predani nalog odbija otkaz, a otkazani nalog odbija predaju.

GLS sken ima prednost pred otkazom u tijeku:

- **Sken prije oslobađanja robe:** Hub prije svakog zahtjeva dobavljaču ponovno provjeri paket. GLS događaj i oslobađanje dijele zaključavanje posla u bazi, pa je sken jednoznačno prije zahtjeva dobavljaču ili nakon njegova završetka. Kad je sken već zabilježen, dobavljaču ne šalje otkaz. Podnalog ostaje aktivan, roba ostaje skinuta sa zalihe, kupcu se ne upisuje povrat, a otkaz prelazi u **sukob** za ručnu provjeru.
- **Sken nakon što je dobavljač oslobodio robu:** otkaz također prelazi u sukob. Uz njega se bilježi koji su podnalozi oslobođeni, da se zaliha i pošiljka provjere ručno.
- **Sken nakon dovršenog otkaza:** otkaz i Woo povrat ostaju kakvi jesu. Hub uz paket bilježi kasni sken i u **GLS simulaciji** prikazuje sukob za ručnu provjeru. Isto vrijedi kad MyGLS izvoz pokaže otkazani paket u dostavi.

Hubov A4 PDF uključuje samo aktivne pakete; poništene naljepnice izostavlja. Povrat otkazanog paketa nosi oznaku paketa u istom Woo upisu. Ako se obrada prekine nakon što je Woo spremio povrat, ponovni pokušaj pronađe taj povrat i samo dovrši evidenciju.

### Mjesečni obračun

**Barberland POC → Obračun** računa razdoblje iz potvrđenih doznaka pouzeća:

| Stavka | Izvor |
| --- | --- |
| Naplaćeno pouzeće i GLS odbitak | Evidentirana doznaka po paketu |
| Nabava po dobavljaču | Nabavna cijena stavki iz paketa |
| Standard dostave | Postavka spremljena na narudžbi (7 EUR po izlaznom paketu) |
| Standard prikupa | Samo za objedinjeni paket |
| Zajednički troškovi | Unos za razdoblje |
| Podjela | 50/50 nakon zajedničkih troškova; naknada Hogaru samo iz Janova dijela |

Paket ulazi u razdoblje datuma doznake. Dostavljen paket bez doznake i vraćen paket ostaju otvorene stavke i ne ulaze u rezultat. Zaključeno razdoblje sprema se sa SHA-256 sažetkom i više se ne mijenja. Svaka potvrđena doznaka i svaka korekcija ulaze u točno jedan zaključeni obračun: u prvi koji se zaključi za njihov mjesec ili bilo koji kasniji. Kasna doznaka za zaključeni mjesec i doznaka iz preskočenog ranijeg mjeseca zato prelaze u sljedeći zaključeni obračun, s oznakom izvornog mjeseca. Raniji mjesec ne može se zaključati nakon kasnijeg; njegove stavke već su prenesene. Odobrenje nabave, trošak povrata i povrat kupcu upisuju se kao korekcije u otvoreno razdoblje. Svaka korekcija pokazuje na izvorni paket (`BL-<Woo ID>/P<n>`). Odobrenje ne smije premašiti nabavu iz tog paketa.

Svaki dobavljač dobiva zaseban CSV sa svojim stavkama i saldom, bez kupaca, drugih partnera i Barberlandova rezultata. Pregled je upravljački. Nije račun, eRačun ni nalog za isplatu ([obračuni](../business/settlements.md)).

## Instalacija na izoliranu kopiju

`npm run build` (na Windowsu `py tools/build-plugins.py`) izrađuje u `artifacts/`:

- `barberland-hub-poc-1.0.0-rc.2.zip`
- `barberland-supplier-poc-1.0.0-rc.2.zip`

Supplier se instalira na svaku dobavljačevu kopiju, a Hub i Supplier na Barberlandovu. Oba zahtijevaju WooCommerce, `BARBERLAND_LOCAL_POC`, lokalno okruženje i adresu `127.0.0.1`. Na javnoj stranici odbijaju aktivaciju. Ključeve i adrese dobavljača postavlja `tools/prepare-peers.py`, a postupak u nastavku ih izrađuje automatski.

## Ponovljivo okruženje iz javnih distribucija

Privatni ZIP od 9.12. više nije potreban za provjere. `tools/prepare-public-source.py` preuzima WordPress 7.1.5 i WooCommerce 11.3.1 s wordpress.org i provjerava im SHA-256 sažetak. Zatim izrađuje lokalni izvor sa sintetičkim `wp-config.php`. Testni pokretač iz njega uzima samo jezgru, WooCommerce i temu Twenty Twenty-Five.

Sve provjere, izradu oba ZIP-a i izvještaj `reports/pilot-<verzija>.json` pokreće jedna naredba. Radna mapa dobiva javni izvor i jednokratne kopije:

```sh
python3 tools/run-pilot-checks.py /tmp/bl --php php --mariadb-base /usr
```

```powershell
py tools\run-pilot-checks.py C:\bl --php C:\bl\php\php.exe --mariadb-base C:\bl\mariadb
```

Pojedinačni koraci istog postupka, za Linux ili macOS uz PHP 8.1+ (mysqli, mbstring, dom) i MariaDB:

```sh
npm ci
npm test
npm run test:mygls
python3 tools/prepare-public-source.py /tmp/bl/src
python3 tools/test-local-mariadb.py /tmp/bl/src /tmp/bl/legacy \
  --split-suppliers --invoice-boundary --erp-guard --cod-remittance --pilot-rc
python3 tools/test-local-mariadb.py /tmp/bl/src /tmp/bl/hpos \
  --split-suppliers --invoice-boundary --erp-guard --cod-remittance --pilot-rc --hpos
python3 tools/test-catalog-bridge.py /tmp/bl/legacy --php php --mariadb-base /usr
```

Windows (PowerShell), uz službeni ZIP PHP-a 8.5 NTS x64 s windows.php.net i ZIP MariaDB-a 11.8 s mariadb.org. Oba se samo raspakiraju, bez instalacije. U `php.ini` uključi `curl, fileinfo, gd, intl, mbstring, exif, mysqli, openssl, pdo_sqlite, sqlite3, sodium, zip`.

```powershell
$env:BARBERLAND_NATIVE_PHP = 'C:\bl\php\php.exe'
npm test
npm run test:mygls
py tools\prepare-public-source.py C:\bl\src
py tools\test-local-mariadb.py C:\bl\src C:\bl\legacy --php C:\bl\php\php.exe --mariadb-base C:\bl\mariadb --split-suppliers --invoice-boundary --erp-guard --cod-remittance --pilot-rc
py tools\test-local-mariadb.py C:\bl\src C:\bl\hpos --php C:\bl\php\php.exe --mariadb-base C:\bl\mariadb --split-suppliers --invoice-boundary --erp-guard --cod-remittance --pilot-rc --hpos
py tools\test-catalog-bridge.py C:\bl\legacy --php C:\bl\php\php.exe --mariadb-base C:\bl\mariadb
```

Na Windowsu `php-wasm-cli` ne radi pa `npm test` koristi `BARBERLAND_NATIVE_PHP`. PHP-ov ugrađeni server ondje obrađuje jedan zahtjev odjednom. Zato pokretač na svakom lokalnom portu podiže četiri PHP procesa iza prosljeđivača na loopbacku. Tako test zadnjeg komada i dalje vidi dva istodobna procesa nad istom Woo zalihom.

`npm run peers` s istim pripremljenim kopijama otvara Hub i tri dobavljača za ručni pregled. Prijave su u `local-admin.json` odredišne mape kad se `test-local-mariadb.py` pokrene sa `--serve`.

## Što je stvarno izvedeno 11.12.2026.

Na Windowsu 11, s WordPressom 7.1.5, WooCommerceom 11.3.1, PHP-om 8.5.13 i MariaDB-om 11.8.10, sve na izoliranim kopijama:

| Provjera | Rezultat |
| --- | --- |
| Domenska jezgra (`npm test`) | 132 prošlo |
| MyGLS adapter s injektiranim primjerima | 33 prošlo, 0 zahtjeva prema MyGLS-u |
| Četiri Woo kopije, klasična pohrana narudžbi | 172 prošlo |
| Četiri Woo kopije, HPOS | 172 prošlo |
| Kataloški most 0.2.0 (uvoz, izmjena kod dobavljača, osvježavanje zalihe) | 22 (uvoz) + 11 (osvježavanje) prošlo |

Woo prolazi obuhvaćaju utrku za zadnji komad, ponavljanje i oporavak nakon prekida, otkaz cijele narudžbe, ERP zaštitu zalihe, granicu računa, simulirane naljepnice i statuse, doznake i cijeli novi tok kandidata. Taj tok ide ovim redom: kupnja kod dva dobavljača, naljepnica i ponovni ispis kod dobavljača, otkaz jednog paketa uz Woo povrat, predaja koja blokira otkaz, dostava, doznaka, mjesečni pregled, CSV dobavljača, zaključavanje i korekcija u sljedećem mjesecu. Kroz stvarne Woo kopije prolaze i obje strane utrke s predajom. Predani paket odbija otkaz. Otkazani nalog odbija kasnu predaju i paket ostaje poništen. Provjeren je i GLS sken koji stigne dok otkaz još čeka dobavljača. Test namjerno zadrži oslobađanje kod dobavljača, Hub zabilježi sken, a otkaz završava kao vidljiv sukob, bez povrata kupcu. Nijedan zahtjev nije otišao prema produkciji. Brojke i SHA-256 sažeci ZIP-ova su u [izvještaju](../../reports/pilot-1.0.0-rc.2.json), izrađenom iz commita `0bd455c`. ZIP-ovi se ne spremaju u repozitorij (`artifacts/` je u `.gitignore`). Izrađuju se iz commita s `npm run build`; ista izrada daje iste sažetke. Nacrt izdanja `v1.0.0-rc.1` na GitHubu sadrži ZIP-ove prethodnog kandidata.


### Popravci nakon neovisne provjere (rc.2)

Na commitu `646df66` reproducirana su četiri nalaza. Novi testovi pokrenuti nad tim kodom padaju na svakom od njih. Na kandidatu rc.2 prolaze.

| Nalaz | Popravak | Test |
| --- | --- | --- |
| Dvostruki Woo povrat nakon prekida | Povrat nosi oznaku paketa (`_bl_package_refund`) u istom Woo upisu; ponovni pokušaj ga pronalazi i dovršava evidenciju. | `classic-checkout.py`: prekid nakon Woo upisa povrata (`refund.armed`), zatim točno jedan povrat od 90 € s oznakom paketa, u obje pohrane. |
| GLS sken tijekom otkaza | Sken i oslobađanje dijele zaključavanje posla; nakon skena Hub ne šalje otkaz dobavljaču. Sken nakon dovršenog otkaza (i u MyGLS uvozu) bilježi se kao sukob. A4 PDF izostavlja poništene naljepnice. | `classic-checkout.py`: dobavljačev podnalog ostaje aktivan, Woo zaliha ostaje skinuta i nema povrata; obrnuti redoslijed prikazuje sukob u administraciji; PDF bez poništene reference. `domain.php`: oba redoslijeda i uvoz. |
| Gumb „Ispiši GLS naljepnicu” | Obrasci dobavljačeva bloka ispisuju se u podnožju administracije, a gumbi se vežu atributom `form`. | `classic-checkout.py`: prijava u Woo administraciju dobavljača i klik kroz HTML5 vlasništvo obrazaca. Ispis vraća PDF s `admin-post.php`, Woo sprema narudžbu, a „Predano GLS-u” bilježi predaju. |
| Doznaka izvan zaključenih obračuna | Doznaka i korekcija ulaze u prvi zaključeni obračun za svoj ili kasniji mjesec, točno jednom. | `domain.php`: prosinac zaključen prije studenoga, kasna doznaka za zaključeni prosinac, korekcija u preskočenom mjesecu, nepromijenjen raniji sažetak. `classic-checkout.py`: zaključavanje 2029-12 preuzima stariju doznaku. |

## Isključenje i povratak na 0.9.0

Prije svake promjene napravi kopiju baze **samo te instalacije**. Za stvarni Barberland vrijedi [MASTER RULE](../../AGENTS.md).

**Privremeno isključenje** (bez gubitka podataka):

1. Na Hubu isključi **Barberland Hub — lokalni POC**. Blagajna prestaje nuditi Barberlandovo pouzeće i red poslova staje.
2. Na dobavljaču isključi **Barberland Supplier — lokalni POC**. Postojeće Woo narudžbe ostaju u statusu Barberland POC ili Otkazano. Napomene o naljepnici i predaji ostaju u povijesti narudžbe.
3. Evidencija ostaje u tablicama `wp_barberland_poc_hub_v2` i `wp_barberland_poc_supplier_v3`. Ponovno uključenje nastavlja ondje gdje je stalo. Akcije grupe `barberland-poc` u **Alati → Planirane radnje** mogu ostati na čekanju.

**Povratak na 0.9.0:**

1. Prvo završi ili ručno riješi svaki otkaz paketa u tijeku. Na Hubu u stanju posla ne smije biti `package_cancellations` sa statusom `cancelling`.
2. Izradi ZIP-ove 0.9.0 iz zadnjeg commita te verzije: `git worktree add ../bl-0.9.0 1b57307`, zatim u toj mapi `npm run build`. Isključi i obriši oba dodatka 1.0.0-rc.2, pa instaliraj i uključi ZIP-ove 0.9.0.
3. Verzija 0.9.0 čita isti zapis i ignorira nova polja: naljepnice, predaje, otkaze paketa i obračune. Ne zna za blokadu predaje. Nakon povratka ne otkazuj narudžbe čiji je dobavljač već potvrdio predaju. Woo povrati za otkazane pakete ostaju zabilježeni na kupčevim narudžbama.
4. Zaključeni obračuni ostaju u zapisu. Vraćaju se ponovnom instalacijom 1.0.0-rc.2, bez ponovnog izračuna.

## Što ostaje vanjska provjera

- **GLS:** stvarna izrada adresnice preko Hogarova MyGLS računa i povrat Reference klijenta kroz SearchExport. Jan je 11.12. poslao Nishmanov paket s referencom. Rezultat se očekuje za oko tjedan dana. Dotad ostaju simulacija i kontrolirani CSV uvoz. Automatsko praćenje preko MyGLS API-ja je ugrađeno i testirano s lažnim MyGLS-om. Za stvarne statuse čeka API korisnika od Hogara ([detalji](../operations/gls-labels-tracking.md#kako-radi-na-hubu)). Oblik izvoza s mygls.hr provjeren je 11.12. na primjeru s izmišljenim podacima: uvoz ga čita bez izmjene ([detalji](../operations/gls-labels-tracking.md#stvarni-oblik-izvoza-s-myglshr)).
- **Doznaka i banka:** stvarni izvještaj doznake i veza zbirnog bankovnog priljeva s paketima (O12). Obračun već čeka potvrđenu doznaku po paketu. Format retka treba potvrditi na stvarnom uzorku.
- **Dobavljači i katalog:** stvarni profili partnera, odabir artikala i varijacija te HTTPS transport po partneru. Kataloški dodatak 0.2.0 već uvozi jednostavne proizvode i varijacije u skice i osvježava samo zalihu. Kandidat ga ne mijenja.
- **Ugovori i knjiženje:** povratni trošak, dan obračuna i dospijeće (O05, O10), račun dobavljača Hogaru i kupčev račun u Synesisu.
- **Produkcijska spremnost** potvrđuje se tek nakon provjera sa stvarnim odobrenim integracijama.
