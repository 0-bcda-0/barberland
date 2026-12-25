# Dnevnik odluka i rasprave

## Odobreni staging za pripremu izdanja 1.0.0

Jan je za pripremu izdanja odobrio Barberland kao Hub, `staging.nishman.hr` kao testni Supplier i izolirane lokalne WooCommerce instalacije. Prije izmjena na stagingu treba dokazati zasebnu bazu, datoteke i konfiguraciju te potvrditi da su stvarne Synesis zalihe, GLS dostave, plaćanja i automatizirana e-pošta isključeni. Kopija i povrat ograničeni su na testiranu instalaciju. Javna prodaja i stvarne vanjske integracije traže Janovu izričitu završnu potvrdu. Produkcijski Nishman, Echosline i postavke zajedničkog hostinga i dalje su izvan opsega.

Nakon pregleda Jan je odredio da staging ostane što sličniji originalu. Postojeće integracije i ovlasti zadržavaju se. Barberlandovi testovi koriste sintetičke kupce i ne šalju poruke stvarnim kupcima. Jan smatra postojeći Synesis postupak prihvatljivim za staging i dopušta izradu i brisanje probne GLS naljepnice. To nije odobrenje stvarnog prikupa ili otvaranja javne prodaje. Jan je za staging odabrao ponovni klon kao postupak povrata i zatražio da se preskoči dodatna kopija.

> **MASTER RULE — 2026-12-09:** operativni rad dopušten je samo na Barberlandu. Ostale produkcijske stranice i zajedničke hosting postavke ne dirati. Raniji Echosline/Nishman POC koraci u ovom dokumentu nisu aktualna dozvola za izvođenje; vrijedi [AGENTS.md](../../AGENTS.md).

Datum: 2026-12-08. Sve stavke opisuju ovu raspravu; ne pretpostavljaju potpisane ugovore ili postojeći kod.

## Važeće korisnikove odluke

| ID | Odluka | Posljedica |
| --- | --- | --- |
| D01 | Barberland je WooCommerce trgovina proizvodima više partnera | Glavni dodatak upravlja ponudom i usmjeravanjem |
| D02 | Nishman i Barberland prodaju istu fizičku zalihu | Dobavljački izvor upravlja količinom, Barberland je prikaz; prodaja s obje strane mora smanjiti isti fond |
| D03 | Početni potpuni uvoz, poslije samo zalihe | Nema automatskog prepisivanja lokalnih slika/opisa/cijena; nabavni podaci smiju se tehnički ažurirati |
| D04 | Dva dodatka: središnji i zajednički dobavljački | Univerzalnost se odnosi na WooCommerce; drugi sustavi zahtijevaju adapter |
| D05 | Tri pravila dostave iz README-a | Odluka se računa na košarici, rok se pokazuje prije kupnje |
| D06 | Početni standard izlaznog paketa 7 EUR | Jedno polje postavke; buduće promjene ne mijenjaju povijest |
| D07 | Partner ne unosi stvarnu cijenu svakog paketa | Fiksni standard za komercijalni izračun; Hogar prati stvarne ukupne troškove |
| D08 | Selektivan katalog | Frisko u početku skuplji uređaji; izvan ZG samo održivi proizvodi za izravnu dostavu |
| D09 | Jeftiniji artikli naknadno s rastom količine | Proširenje ponude je upravljačka odluka, bez izmišljenog automatskog praga prometa |
| D10 | Nema kupnje neprodane robe unaprijed kao nužnog temelja modela | Cross-docking obrađuje već naručenu robu |
| D11 | Nema korisničkog „potrebna provjera” | Kupac dobiva kupivu ponudu i rok; interne tehničke iznimke nisu zabranjene |
| D12 | Početno samo pouzeće | Kartični gateway izvan MVP-a, podaci za naplatu ne ovise o gatewayu |
| D13 | Nema kupona ni sniženja | Ne implementirati promotivni sustav u MVP-u |
| D14 | Više paketa može imati više manjih iznosa pouzeća | Kupcu prikazati raspodjelu i ukupan iznos bez dvostrukog terećenja |
| D15 | Nepreuzeti paket vraća se na adresu pošiljatelja; Barberland snosi trošak | Potvrditi stvarni povrat, ne samo neuspjeli prvi pokušaj; razlikovati djelomičnu dostavu |
| D16 | Dostavljeno i novac primljen različiti su statusi | Odvojene logističke i financijske evidencije |
| D17 | Korekcije nakon mjesečne isplate ostaju povezane s izvornikom | Ne prepisivati zaključene obračune |
| D18 | Što manje operativnih obveza partnera | Ugovor, instalacija/povezivanje, priprema/predaja robe, pregled obračuna; automatske tehničke potvrde |
| D19 | Hogar vodi Nishman/Echosline, ima GLS ugovor i sklapa partnerske ugovore | Jedna navedena pravna osoba; Barberland odvojeno vodstvo i analitika |
| D20 | Razraditi Hogarov GLS prikup kod Friska i centralnu naplatu | Jan potvrdio prikup s različitih adresa i doznaku Hogaru. Konkretna Friskova adresa i API ostaju za pilot |
| D21 | Partneri koji plaćaju dostavu imaju prednost u raspodjeli kupčeve dostavne naknade | Ne stvarati naknadu partneru koji samo pakira, a GLS račun plaća Hogar |
| D22 | Sav kontekst i specifikacije pohraniti u 0-bcda-0/barberland | Sažetak za ljude i upute za AI; implementacija dodataka nije naručena ovim dokumentacijskim korakom |

## Predloženo, nije konačno odabrano

- Preprodaja je naknadno potvrđena; više nije otvoreni izbor (D23).
- Barberland kao poslovna cjelina / profitni centar Hogara, uz buduću mogućnost novog društva.
- Centralni GLS model kao primarni, naplata dobavljaču kao mogući kasniji adapter, ne obavezni dio MVP-a.
- Detalji API-ja, HMAC, model redova, TTL rezervacije, raspored isplata, pravilo djeljivosti i zaokruživanja su inženjerski prijedlozi.
- Isplata partneru za isporučene i potvrđeno naplaćene stavke je predložena ugovorna politika; ne tvrditi da rok plaćanja računa smije automatski čekati naplatu.

## Raniji prijedlozi koji više nisu zadani

| Ranije | Trenutačno |
| --- | --- |
| Svaka mješovita košarica ide na objedinjavanje | Zasebno slanje kada ekonomika dopušta |
| Partner svaki put unosi stvarni trošak dostave | Fiksni standard 7 EUR; nema ručnog troška po paketu |
| Ručna potvrda svake dobavljačke narudžbe | Automatska provjera/rezervacija, ljudska obrada samo iznimaka |
| Kartice kao dio početnih scenarija | Samo arhitekturna priprema; MVP pouzeće |
| Kuponi/sniženja kao početni problem | Ne postoje u početnoj ponudi |
| Svaki partner preko vlastitog GLS-a prima kupčev novac | Preferira se Hogarov GLS i centralni priljev, uz potvrdu |
| Četvrta korisnička opcija „potrebna provjera” | Nije prihvaćena; uvjete ponude riješiti prije kupnje |

## Prijedlog koji nije usvojen kao ponašanje sustava

Korisnik je predložio da se za neisplativu već primljenu narudžbu kaže da artikla nema. Dokumentirani operativni prijedlog je istinita dostupnost i preventivna kontrola ponude/košarice. Ne implementirati lažnu poruku o zalihi. Otkaz nakon stvarne greške vodi se s pravim razlogom.

## Ilustracije, ne ugovorene konstante

30 % razlike, 70 % nabavne vrijednosti, mašinica 100 EUR, proizvod 17 EUR i preuzimanje svaka dva dana ilustracije su, ne ugovor svih dobavljača. Stara kupčeva dostava 5 EUR zamijenjena je potvrđenom vrijednošću 7 EUR; iznad 40 EUR robe dostavu snosi Barberland. Primjer 70/100 potvrđuje vrstu odnosa, ne stvarni Friskov cjenik.

## Naknadne korisnikove potvrde i dopune — 2026-12-08

| ID | Odluka | Posljedica |
| --- | --- | --- |
| D23 | Preprodaja bez vlastitog lagera potvrđena | Hogar je prodavatelj kupcu, vanjski partner prodaje Hogaru i priprema paket |
| D24 | Frisko koristi WooCommerce | Dobavljački dodatak odgovara njegovoj platformi, pristup/verzije još nisu provjereni |
| D25 | Hogar koristi Synesis (Pupilla) | Stvarni autoritet zaliha i fiskalizacije; ne duplicirati račune |
| D26 | Partner treba standardni Woo ekran narudžbe | Standardni list/detail, slike, naziv, SKU, varijacije i Barberland blok |
| D27 | Automatska izrada GLS naljepnice, partner preuzima PDF | Odvojiti jednu pošiljku od ponovnih ispisa; A4 početna pozicija 1–4 |
| D28 | POC prije kontakta s Friskom, Echosline kao testni dobavljač | Prvotni staging prijedlog zamijenjen korisnikovom odlukom o produkcijskim stranicama; vidi D40–D44 |
| D29 | Echosline webshop nema Synesis zalihu; Nishman/Echosline fizički isto skladište | POC ne dokazuje stvarni ERP stock; virtualne lokacije samo testna konfiguracija |
| D30 | Ivan i Jan dijele rezultat Barberlanda 50/50 | Dva pokazatelja udjela, stanje procijenjeno/potvrđeno/isplaćeno, osnovica još detaljno definirati |
| D31 | Nishman vodi Jan; Echosline i Hogar Zoran | Zasebni operativni dobavljači/profitni centri, isti pravni Hogar |
| D32 | Nishman prodaja iz Barberlanda ne donosi Janu Nishman proviziju | Izvor Barberland nadjačava VIP/Bundle/Standard; zasebni Barberland Sales prikaz |
| D33 | GLS prikup pon–pet 11:00–15:00 prema korisniku | Priprema/cutoff po partneru, ne obećati istodnevni prikup narudžbi u 14:59 |
| D34 | Dostava kupcu 7 EUR, besplatna za robu iznad 40 EUR | Naknada ukupno jednom; točno 40 u POC-u naplata 7 kao doslovna pretpostavka |
| D35 | Minimalni doprinos treba predložiti, zatim potvrditi | Prijedlog max(5 EUR, 8 % robe), nije potvrđena poslovna politika |
| D36 | Rok/ruta/cutoff ovise o partneru | Unos pri onboardingu, bez izmišljenog univerzalnog kalendara |
| D37 | Izravni dio ide prvi, objedinjeni ostatak kasnije | Hibrid je sada u opsegu; nezavisni rokovi/COD uz jedinstveni ukupni iznos |
| D38 | Kupac treba samostalno otkazivati, po mogućnosti ukloniti artikl | Sigurna akcija dok fizička predaja nije zaključana; novi plan/COD i obavijest partneru |
| D39 | Praćenje ne smije zahtijevati ručni GLS pregled | Centralni periodični dohvat statusa i parcel-level agregacija |

Zahtjev „možda ažurirati woo-sales-dashboard” razrađen je u zasebnoj integracijskoj specifikaciji. Korisnik je na izričit upit odabrao **zasad samo specifikaciju**, bez izmjene koda tog repozitorija. Stvarno izdavanje/deploy nije autoriziran ovim dokumentiranjem.

## Pojasnjenje produkcijskog POC-a — novija odluka

| ID | Potvrda korisnika | Posljedica |
| --- | --- | --- |
| D40 | Nishman i Echosline su produkcija; Barberland postojeći pre-production | Ne zahtijevati staging kao preduvjet; ograničeni POC način na stvarnim stranicama |
| D41 | Dopuštene privremene ±5 promjene izdašno dostupnog Echosline artikla | Allowlist, audit i usklađen povrat samo testne promjene, bez brisanja stvarne prodaje |
| D42 | Dopušteno kreirati pa povući stvarne GLS naljepnice | Live-label pokus odvojiti od stvarnog prikupa/naplate; povlačenje mora biti potvrđeno |
| D43 | Jan može na par postojećih pravih Nishman pošiljaka probati prefiks | Zadržati pravi COD, prodajni izvor i jednu aktivnu naljepnicu; test reference nije Barberland prodaja |
| D44 | Raniji opis navodio je samo slanje zalihe | Ispravljeno potvrdom od 10.12.2026. Synesis učitava Nishmanove Woo narudžbe i Jan iz njih radi Račun G. |
| D45 | Roba/Usluga → Slanje na web: Nishman Da, Echosline Ne; postojeća veza 1:1 | Ne širiti projekt na rješavanje više webshopova u Synesisu |

Novi model POC-a zamjenjuje stariji prijedlog odvojenih testnih kopija. Produkcijska instalacija i stvarni pokusi još nisu provedeni ovim zapisivanjem. Korisnikova dopuštenja ne traže se ponovno; konkretne pristupe i termin treba imati za izvođenje.

## Precizirana podjela i pristupi

| ID | Potvrda korisnika | Posljedica |
| --- | --- | --- |
| D46 | Barberlandova zarada polazi od dogovorene razlike dobavljač–kupac | Vanjski cjenici nisu univerzalnih 70/100 |
| D47 | Na Nishman robi to je iznos Standard Commission | Referentni kod C=3S/7; ulaz Barberlanda, ne druga Nishman provizija Janu |
| D48 | Prvo zajednički troškovi, zatim Ivan/Jan 50/50 | Izričito potvrđeno na dodatni upit; ne dijeliti bruto robnu razliku |
| D49 | Eventualnu naknadu Hogaru/Zoranu zasad plaća Jan iz svojeg dijela | Zasebna stavka nakon podjele, bez terećenja Ivana; iznos još nije dogovoren |
| D50 | Prije ugovora prvo dokazati operativni model i ponudu partneru | Ugovor nužan prije stvarne vanjske prodaje, ne preduvjet internog razvoja |
| D51 | Jan može probati stvarni prikup s druge adrese | Test ne dokazuje automatski sav COD/povratni tok; ne naručivati bez točne odabrane adrese/paketa |
| D52 | Barberland, Nishman i Echosline na istom MyDataKnox paketu, cPanel | Provjeriti stvarne SSH ovlasti i document root; račun hostinga može obuhvaćati sve stranice |
| D53 | Korisnik želi omogućiti radni pristup Barberland WordPressu | Pripremiti SSH ključ + WP-CLI i admin pregled; pristup još nije uspostavljen; bez lozinki u javnom repozitoriju |

## Provjera pristupa — 2026-12-09

| ID | Opaženo / napravljeno | Posljedica |
| --- | --- | --- |
| D54 | Uspješna sigurna prijava u Barberlandovu WordPress administraciju | Administrativni pregled dostupan; sadržaj, postavke i dodaci nisu mijenjani |
| D55 | Pripremljen poseban SSH par za Barberland; korisnik vidi SSH Access | Uvoz/autorizacija javnog dijela i test veze slijede; postojeći pt_deploy se ne dira |

Pristup pregledniku je potvrđen u ovoj sesiji, ne zajamčen za svaku buduću. Tajne/privatni ključevi nisu dio repozitorija. SSH račun, port, stvarne ovlasti i mapa još zahtijevaju provjeru.

## MASTER RULE — najnovija uputa 2026-12-09

| ID | Izričita odluka | Posljedica |
| --- | --- | --- |
| D56 | NEMOJ DIRATI NISTA STA NIJE BARBERLAND; sve ostalo je produkcija | Samo Barberland instalacija/baza; bez drugih stranica i zajedničkih hosting promjena. Nova konkretna korisnikova uputa nužna za iznimku. Ovo nadjačava ranija operativna POC dopuštenja. |
| D57 | Korisnik je dostavio cPanel prikaz Barberlandova root direktorija | Prikaz je home-relative /barberland.hr; punu stvarnu putanju provjeriti prije host zahvata, bez čitanja drugih instalacija. |

SSH korisnik/račun nije identitet ciljnog webshopa. Ime računa i ovlasti ne znače dopuštenje za Echosline ili druge stranice. Korisnički naziv i privatni infrastrukturni detalji nisu prepisani u javnu dokumentaciju.

## Provjera spremnosti POC-a — 2026-12-09

| ID | Potvrda / opažanje | Posljedica |
| --- | --- | --- |
| D58 | Korisnik potvrđuje authorized novi SSH ključ | Import/autorizacija više se ne traže ponovno; prijava još nije dokazana |
| D59 | Dostavljena slika potvrđuje punu Barberland ciljnu mapu | Zadržati strogi MASTER RULE; ne koristiti glavni public_html ili druge instalacije |
| D60 | Read-only provjera Barberland Woo Statusa pokazuje WP 7.1.5 / Woo 11.3.1 / PHP 8.5.13 i klasični checkout | Poznata početna platforma; bez nadogradnji ili promjene HPOS-a |
| D61 | Test SSH dosega nije prošao DNS razrješavanje prije autentikacije | Nema SSH prijave/naredbi; lokalni razvoj moguć, instalacija/integracijski testovi još nisu provedeni |


## Izvedba lokalnog POC-a — 2026-12-09

| ID | Odluka / dokaz | Posljedica |
| --- | --- | --- |
| D62 | Korisnik traži WordPress kopiju i početak POC-a, uz samostalan rad gdje ne treba dodatna informacija | Izrađena izdvojena lokalna kopija samo Barberlanda; nema nove stranice na hostingu i nema zahvata na drugim instalacijama |
| D63 | Puna Barberland kopija od 9.12.2026. 19:20 ima WP 7.1.5 / Woo 11.3.1 | Stariji backup od 8.12. nije korišten za završnu potvrdu aktualne verzije |
| D64 | Hub/Supplier 0.1.0 izvedeni kao lokalni adapteri na sintetičkim artiklima | Admin obrazac, četiri plana, Woo podnalozi, COD, cijeli otkaz i novčana jezgra rade lokalno; ne tvrditi da rade udaljeni API, javna blagajna ili GLS |
| D65 | Provjere aktualne kopije izvedene nad klasičnim Woo spremištem i HPOS-om uz SQLite integraciju | Rezultati su u reports/poc-0.1.0.json; ovo nije test produkcijske MariaDB, udaljene konkurencije ili realnog novca |
| D66 | Kopija koristi novu lokalnu konfiguraciju/administratora i blokiran izlaz prema van | Privatni paket ne objavljivati u javnom repozitoriju; javno su samo vlastiti POC kod, probne slike, testovi i dokumentacija |


## Nastavak lokalnog POC-a — 2026-12-10

| ID | Odluka / izvedba | Posljedica |
| --- | --- | --- |
| D67 | Korisnik traži nastavak nakon plana odvajanja lokalnih instalacija | Dopušten razvoj i provjere ostaju isključivo lokalni; nema novih operativnih ovlasti na drugim webshopovima |
| D68 | Dvije kopije s odvojenim bazama i potpisanim API-jem | Supplier bez aktivnog Hub dodatka prima Woo naloge; Hub vodi svoj kupčev nalog i reference drugih instalacija |
| D69 | Node radnik zadržava mrežnu izolaciju PHP.wasm-a | Ovo je razvojni transport, ne gotov produkcijski WordPress scheduler; potpuni recovery ostaje zaseban zadatak |
| D70 | Dobavljačka zaliha 0.2.0 još je sintetički fond | Test očuvanja neovisne fixture-prodaje nije dokaz integracije stvarnog Woo checkouta ili Synesisa |
| D71 | Izvorni privatni ZIP ostaje 0.1.0 | Aktualni javni kod i alat pripreme izrađuju dvije nove lokalne kopije iz njegova site direktorija, bez mijenjanja izvora |


## Lokalna zaliha i blagajna — 2026-12-10

| ID | Odluka / dokaz | Posljedica |
| --- | --- | --- |
| D72 | Korisnik traži izvornu Woo zalihu i javnu blagajnu na lokalnim kopijama | Obje se provjeravaju uz gostujući checkout i izmišljene artikle |
| D73 | Isti Woo artikl i Woo hold služe dobavljačevom checkoutu i rezervaciji s Huba | Prodaja iz jednog kanala smanjuje količinu dostupnu drugom |
| D74 | Klasična blagajna i lokalno pouzeće su početni podržani put | Kupac potvrđuje pregled paketa i rokova, a Woo potvrdu dobiva nakon potvrde dobavljača |
| D75 | Svježi lokalni par iz prethodnog privatnog ZIP-a | Stare simulirane rezerve iz POC-a 0.2.0 ne prenose se u Woo zalihu |


## MariaDB i probne GLS pošiljke — 2026-12-10

| ID | Odluka / dokaz | Posljedica |
| --- | --- | --- |
| D76 | Korisnik traži nastavak lokalnih provjera | Dvije nove izolirane baze koriste MariaDB i izvorni PHP |
| D77 | Dva PHP procesa istodobno ulaze u istu Woo rezervaciju | Provjerava se da samo jedan kanal dobije zadnji komad, uz sačuvanu stvarnu Woo količinu |
| D78 | Prekid nakon potpunog Woo upisa simulira izgubljen odgovor | Radnik povezuje već spremljen nalog i nastavlja s istom poslovnom referencom |
| D79 | Probni GLS paketi i A4 PDF iz zaključanog plana | Lokalni broj, provjera ukupnog pouzeća, ponovni ispis i zasebno praćenje po paketu |

## Lokalni kandidat za pilot — 2026-12-10

- Korisnik traži da se lokalna izvedba, pakiranje i testiranje dovrše u kontinuitetu. Stvarne trgovine ostaju izvan opsega.
- Verzija 0.5.0 koristi WooCommerce Action Scheduler na lokalnom paru s MariaDB-om. Stanje reda i dobavljački Woo ID-ovi vidljivi su na Hubu. Lokalna klasična blagajna prihvaća cijeli otkaz s potvrde narudžbe do predaje paketa.
- Za stvarni pilot trebaju odobrenje pilot-okruženja, konkretan partner i potvrda GLS-a pod Hogarovim ugovorom. [Granice i pokretanje](../engineering/poc-release.md)

## Hogarov GLS prikup i doznaka — 2026-12-10

- Jan potvrđuje da GLS može preuzimati pakete s različitih adresa pod Hogarovim ugovorom i uplaćivati pouzeće Hogaru.
- MyGLS API pristup, konkretna povratna adresa i vidljivost reference u COD izvještaju ostaju provjere pilota.
- Jan će dobiti zahtjev za zasebno odobrenje prije prvog zahvata na Nishman produkciji. Nakon lokalne reprodukcije rizika može se paralelno provjeriti testni GLS API i očitati jedan produkcijski Nishman SKU, uz Janovo zasebno odobrenje za izravan pristup. [Pilot](../engineering/mygls-sandbox-pilot.md)

## Prvi MyGLS portal test i ručni Synesis izvoz — 2026-12-10

- Jan nema testni MyGLS račun. Odobrio je jednu probnu adresnicu na postojećem Hogarovu računu i može je obrisati nakon provjere. Za ispis i zasebne provjere koristi se [plan pilota](../engineering/mygls-sandbox-pilot.md).
- Jan ručno pokreće Synesis izvoz prema Nishmanu svakih nekoliko dana. Odabran je jedan SKU sa stanjem usklađenim između WooCommercea i Synesisa. Dok traje očitanje, vrijedi postojeće pravilo pristupa Nishman produkciji.

## MyGLS ponovni ispis i autoritet zaliha — 2026-12-10

- MyGLS pilot dodijelio je broj originalnom paketu nakon zahtjeva za A4 ispis od pozicije 4. Pregled PDF-a bio je prazan, a izravni prikaz vratio je 404. Status je **Prije dostave**, uz događaj **Podaci poslani**.
- Portal je opcijom **Ponoviti ispis** dodao novi red s istom referencom i drugim internim ID-jem. Novi red ostavljen je neispisan. GLS dokumentira dodjelu novog broja paketa pri takvom ispisu. Automatizacija za isti broj treba koristiti originalni PDF ili provjereni API dohvat postojeće adresnice. [Pilot](../engineering/mygls-sandbox-pilot.md#rezultat-spremanja-adresnice-10122026)
- Jan je potvrdio da Woo preuzima Synesis količinu. Preostala provjera odnosi se na knjiženje Woo prodaje u Synesisu i trenutak kad izvoz obuhvaća to zaduženje.

## Točan Nishmanov Synesis tok i A4 dijalog — 2026-12-10

- Jan u Synesisu učitava postojeće Woo narudžbe s nishman.hr i radi Račun G. Račun razdužuje skladište. Naknadni sync prenosi Synesisovu konačnu količinu u Woo. Time je ispravljena ranija pretpostavka da Synesis ne uvozi narudžbe.
- Za Barberland provjeriti koji kupčev Woo zapis Synesis može učitati, jednom ga povezati s računom i odvojiti opcionalni Woo completed iz Synesisa od GLS isporuke. Dobavljački podnalog ima operativnu svrhu.
- Jan potvrđuje da MyGLS pri tiskanju jedne ili više adresnica traži početni slobodni A4 kvadrant 1–4. Sačuvati identitet svake pošiljke i izvorni PDF pri ponovnom tiskanju.

## ePortal postavke i ručno dovršavanje narudžbe — 2026-12-10

- Jan u ePortalu učitava Nishmanove narudžbe po datumu i statusu `processing`. Za svaku izradi Račun G. Kada složi narudžbu, ručno joj u WooCommerceu postavi `completed`. Količine šalje u naknadnoj ručnoj sinkronizaciji.
- ePortal ima odabrano Glavno skladište (Veleprodaja) i grupu za dostavu `17 - Usluga`. Uključeno je slanje samo stanja zaliha. Isključeni su automatska promjena Woo statusa i automatsko ažuriranje web-zalihe pri izradi računa.
- Za Barberland provjeriti filtar statusa i šifre robe prije prvog uvoza kupčeva zapisa. U pilotu evidentirati vezu s brojem Računa G prije ručnog zatvaranja obrade. GLS događaji i doznaka pouzeća imaju zasebne zapise. [Provjera računa i podnaloga](../engineering/synesis-order-pilot.md)

## ePortal filtar za Barberland — 2026-12-10

- Jan je prikazom izbornika Status potvrdio da njegova instalacija ePortala nudi `on-hold`. Lokalni Hub već koristi taj status za potvrđenu kupčevu narudžbu. Prvi pokušaj uvoza koristi postojeći status u odvojenoj vezi za test s Barberlandom.
- Sljedeća provjera u Synesisu je učitavanje jedne probne kupčeve narudžbe i pregled nacrta Računa G. Treba potvrditi povezivanje probnih šifri robe, dostavu od 7 EUR i ukupni iznos od 41 EUR. [Plan pregleda](../engineering/synesis-order-pilot.md#provjera-synesisa-prije-prve-stvarne-narudžbe)

## Produkcijski Synesis, pregled bez spremanja — 2026-12-10

- Jan nema testnu tvrtku ni kopiju Synesisove baze. Odobrio je učitavanje narudžbi, izradu probnog klijenta ako je potreban i pripremu Računa G u produkcijskom Synesisu bez spremanja. U ovoj provjeri nema knjiženja ni provjere stvarnog razduženja.
- Status `on-hold` ostaje ulaz za probni zapis. Za prvi uvoz treba pripremiti Woo HTTPS adresu dostupnu Synesisu i probnu narudžbu. Postupak pregleda i točke provjere su u [planu pilota](../engineering/synesis-order-pilot.md#provjera-synesisa-prije-prve-stvarne-narudžbe).

## Ručni nacrt kao prvi Barberland prolaz — 2026-12-10

- Hogar izdaje račun kupcu iz originalne Barberland narudžbe. Predloženi prvi prolaz je ručna priprema nacrta u Hogarovu Synesisu, uz postojeću ePortal konfiguraciju. Postupak završava bez spremanja Računa G.
- Zasebni Woo uvoz kroz ePortal ispituje automatizaciju prijepisa. Sinkronizacija zalihe i dobavljački podnalozi imaju vlastiti postupak. [Plan pilota](../engineering/synesis-order-pilot.md#prvi-prolaz-s-ručnim-nacrtom)

## Poznate Synesisove šifre i nastavak Woo pilota — 2026-12-10

- Jan potvrđuje da postojeći Synesis već obrađuje Nishmanovu i Echoslineovu robu. Plan više ne traži ručni probni Račun G radi provjere postojećih šifri. Automatski prijepis Barberland narudžbe ostaje opcionalna zasebna provjera.
- Sljedeći tehnički korak je priprema izdanja za kontroliranu probu na Barberlandu sa sintetičkim katalogom i simuliranim dobavljačem. Lokalni POC ima zaštitu koja ograničava aktivaciju na lokalne kopije. [Roadmap](roadmap.md#poc-prije-komercijalnog-kontakta)

## Prvi stvarni pilot veze s Echoslineom — 2026-12-10

- Jan traži da se u plan stavi prvi prijenos nekoliko Echosline proizvoda i provjera komunikacije dobavljačkog dodatka. Redoslijed je katalog u skice, potom zasebno odobren test probnog podnaloga i otkaza. Priprema paketa i lokalne provjere ostaju u trenutnom opsegu. [Kriteriji prolaza](../engineering/poc-plan.md#sljedeći-integracijski-pilot--echosline-i-barberland).

## Odvojene simulacije i priprema dodataka — 2026-12-10

- Agent radi na lokalnim kopijama i na Barberlandu prije javne prodaje. Jan osobno uvodi spremne dodatke na produkcijski Echosline i Nishman. Spremnost čitajućeg kataloga i spremnost za stvarne narudžbe imaju zasebne kriterije.
- Na lokalnim kopijama podnalog ima identitet dobavljača i lokalni Woo ID. Izravni dobavljač dobiva samo dostavni kontakt. Partneru koji priprema preuzimanje dovoljni su stavke, referenca i uputa, uz nula eura pouzeća.
- Nakon uvoza skica korisnik može osvježavati samo podatke o izvornoj zalihi. Taj postupak čuva Barberlandovu cijenu, opise i slike. [Izvedba i provjere](../engineering/verification-0.7.0.md)

## Neslaganje zalihe i doznaka — 2026-12-10

- Lokalni ERP test odbija različitu apsolutnu Woo REST količinu za odabrani artikl. Dok se fizički i Woo podaci ne usklade, testni dobavljač i Barberland ne mogu prihvatiti nove kupnje tog artikla. Ovo pravilo treba provjeriti prema stvarnom načinu Synesis upisa prije korištenja na Nishmanu.
- Probna doznaka može obuhvatiti više paketa i evidenciju odbitaka. Jedna bankovna referenca i jedan paket evidentiraju se jednom. Kupčev prikaz dostave prikazuje status paketa bez podataka za uparivanje doznake. [Provedba i primjer CSV-a](../engineering/verification-0.8.0.md)

## MyGLS SearchExport i oznaka kanala — 2026-12-10

- Jan je dostavio izmijenjeni MyGLS SearchExport. Sadrži broj i status paketa, podatke o isporuci, iznos i valutu pouzeća, obje reference i ime pošiljatelja. Ne sadrži identitet bankovne doznake.
- Jan je 11.12. odabrao **Referencu klijenta** kao jedinu oznaku Barberlanda u GLS izvozu. Hub zadaje zasebnu vrijednost po paketu, poput `BL-2045-1`. Ime pošiljatelja i referenca pouzeća se zanemaruju pri identifikaciji. Povezivanje dostave i uparivanje doznake zasebni su koraci. [Upute](../operations/gls-labels-tracking.md#pregled-mygls-searchexport-csv-a)

## Kandidat za pilot 1.0.0-rc.1 — 2026-12-11

- Korisnik je potvrdio cilj: dva dodatka, Hub za Barberland i Supplier za dobavljača. Hub dijeli narudžbu na podnaloge po dobavljaču. Dobavljač preuzima podnalog u svoj WooCommerce i odande ispisuje gotovu GLS naljepnicu. Njegov posao je pogledati nalog, zapakirati, zalijepiti naljepnicu i potvrditi predaju. Dobavljač izdaje račun Hogaru, a Hogar kupcu.
- Adresnicu i dalje izrađuje samo Hub, s Hogarovim GLS pristupom. Dobavljač dobiva gotov PDF za A4 pozicije 1–4 i nema GLS vjerodajnice. Potvrda predaje kod dobavljača je fizička istina: nakon nje Hub ne može otkazati taj dio, a otkazani nalog ne može se predati.
- Kupac može samostalno otkazati jedan paket prije predaje kad to ne mijenja ostale pakete: ne nosi naplatu dostave, ostatak zadržava besplatnu dostavu i nije zadnji paket. Ostale promjene potvrđuje Barberland.
- Mjesečni pregled računa samo doznačene pakete po datumu doznake. Zaključeni mjesec ne mijenja se; kasnije promjene su korekcije s vezom na izvorni paket. [Kandidat i provjere](../engineering/pilot-candidate.md)
