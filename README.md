# Barberland

> **MASTER RULE — 2026-12-09:** operativni rad dopušten je samo na Barberlandu. Ostale produkcijske stranice i zajedničke hosting postavke ne dirati. Raniji Echosline/Nishman POC koraci u ovom dokumentu nisu aktualna dozvola za izvođenje; vrijedi [AGENTS.md](AGENTS.md).

Barberland je planirana WordPress/WooCommerce trgovina frizerskim i barber proizvodima više dobavljača. Repozitorij čuva poslovne dogovore, specifikaciju i **lokalni POC 0.9.0**. Hub i Supplier testiraju se na izoliranim WooCommerce kopijama. Poseban dodatak za vezu kataloga priprema Woo skice i očitava zalihu.

Ažurirano: **11. prosinca 2026.**, Europe/Zagreb.

## 1.0.0-rc.5 — potvrđena HTTPS veza i čitanje staging kataloga

Hub na Barberlandu provjerio je potpisanu vezu i očitao odobreni katalog na Nishman stagingu. Provjera je prošla s praznim odabirom. [Nalazi s hostinga i otvoreni uvjeti za produkciju](reports/hosted-staging-1.0.0-rc.5.json)

## 1.0.0-rc.4 — lokalni tok i provjera HTTPS veze

Hub i Supplier dobili su kontroliranu provjeru potpisanog HTTPS zahtjeva između Barberlanda i Nishman staginga. Lokalni radnik ima rotaciju ključeva, odvojene kodove sukoba rezervacija i podršku za veće odabrane Woo košarice. [Opseg i postavke](docs/engineering/access-and-deployment.md#potpisana-provjera-https-veze) · [Lokalne provjere i sažeci ZIP-ova](reports/pilot-1.0.0-rc.4-local.json)

## 1.0.0-rc.3 — radni kandidat, samo lokalno

[Promjene, lokalno testiranje i otvoreni produkcijski gateovi](docs/engineering/rc3-status.md). Ne instalirati na produkciju.

## 1.0.0-rc.2 — kandidat za ograničeni pilot

Hub dijeli narudžbu na podnaloge po dobavljaču i centralno izrađuje GLS naljepnicu. Dobavljač je u svom WooCommerceu ispisuje na A4 (pozicije 1–4) i potvrđuje predaju. Kupac može prije predaje otkazati pojedini paket. Hub iz potvrđenih doznaka izrađuje mjesečni obračun: obvezu po dobavljaču, podjelu 50/50 nakon zajedničkih troškova i korekcije s vezom na izvorni paket. Testno okruženje sada se gradi iz javnog WordPressa i WooCommercea, na Linuxu, macOS-u i Windowsu.

[Kandidat, pokretanje, isključenje i povratak](docs/engineering/pilot-candidate.md) · [Izvještaj](reports/pilot-1.0.0-rc.2.json)

## 0.9.0 — referenca klijenta i uvoz GLS statusa

Potvrdom Woo narudžbe Hub priprema pakete i dodjeljuje im trajne reference klijenta. Uvoz MyGLS SearchExport CSV-a povezuje GLS brojeve s tim paketima i ažurira dostavu po paketu. Evidencija doznake zasebno prihvaća GLS broj već povezanog paketa. [Format i postupak](docs/operations/gls-labels-tracking.md#pregled-mygls-searchexport-csv-a)

[Provjere i ponovno pokretanje 0.9.0](docs/engineering/verification-0.9.0.md)

## 0.8.0 — ERP zaliha i doznake po paketu

Lokalni dobavljač može prepoznati neusklađenu Woo REST prijavu zalihe i privremeno zatvoriti prodaju samo pogođenog artikla. Hub prikazuje dostavu po paketu i sprema probnu doznaku zasebno od statusa dostave.

[Pokretanje, korištenje i granice izdanja](docs/engineering/verification-0.8.0.md)

## 0.7.0 — tri neovisna dobavljačeva WooCommercea

Lokalni Barberland šalje podnalog svakom dobavljaču na njegovu instalaciju kroz potpisani zahtjev. Izravni nalog uključuje dostavnu adresu i kontakt, a nalog za preuzimanje prikazuje nula eura pouzeća. Veza kataloga 0.2.0 dodaje ručno i periodično očitavanje izvorne Woo zalihe koje čuva Barberlandove cijene i sadržaj.

[Pokretanje, provjere i preduvjeti prodaje](docs/engineering/verification-0.7.0.md)

## 0.6.0 — priprema MyGLS testnog pilota

Jan je potvrdio da GLS može preuzimati s različitih adresa pod Hogarovim ugovorom i doznačavati pouzeće Hogaru. MyGLS pilot priprema jedan probni paket, A4 ispisuje postojeći paket, očitava tracking i provjerava povlačenje. Automatizirani testovi koriste simulirane API odgovore. Prva provjera sa stvarnim MyGLS računom predviđena je kroz portal i uključuje jednu probnu adresnicu. Sandbox CLI ostaje dostupan za testni račun.

[MyGLS test i redoslijed odobravanja Nishman pilota](docs/engineering/mygls-sandbox-pilot.md)

## 0.5.0 — Woo red poslova i otkaz s potvrde narudžbe

Na lokalnom paru s MariaDB-om WooCommerce Action Scheduler preuzima narudžbe i obnavlja katalog. Barberland evidentira fazu i Woo ID svakog dobavljačkog naloga. Kupac može zatražiti cijeli otkaz na potvrdi ili stranici provjere narudžbe prije predaje paketa.

[Pokretanje, provjere i kriteriji za stvarni pilot](docs/engineering/poc-release.md)

## Povijest: POC 0.4.0 — MariaDB i probne GLS pošiljke

Lokalni test pokreće dvije Woo trgovine na različitim MariaDB bazama. Test zadnjeg komada istodobno dovodi kupca dobavljača i Barberlandovu rezervaciju do iste Woo zalihe. Radnik oporavlja potvrđene Woo upise kad se odgovor izgubi. Hub ima ekran **GLS simulacija** za probne pakete, A4 PDF i pojedinačno praćenje.

[Pokretanje, opseg i ograničenja](docs/engineering/poc-mariadb-gls.md)

## Povijest: POC 0.3.0 — Woo zaliha i klasična blagajna

Dobavljačeva lokalna Woo blagajna i Barberlandove rezervacije dijele izvornu Woo količinu i Woo evidenciju rezervacija. Na klasičnoj gostujućoj blagajni Barberland prikazuje pakete, rokove i pojedinačna pouzeća. Kupčev Woo nalog dobiva potvrdu nakon dobavljačevih potvrda. Cijeli test se izvodi na dvjema lokalnim kopijama.

[Pokretanje, provjere i granice lokalne blagajne](docs/engineering/poc-checkout.md)

## Povijest: POC 0.2.0 — dvije lokalne instalacije

Hub i Supplier sada komuniciraju potpisanim HTTP zahtjevima između dvije odvojene WordPress/SQLite kopije. Supplier radi bez Hub dodatka; u svojem WooCommerceu prima označene radne naloge, upute za slanje/preuzimanje i COD. Hub preslikava proizvode/slike/opise, kasnije čuva urednički sadržaj i prodajne cijene, a usklađuje testnu zalihu i nabavu. Lokalni radnik vodi trajni red, ponovne pokušaje i cijeli otkaz.

**Prošlo je 260 provjera** poslovne jezgre, obaju Woo spremišta, potpisanog HTTP-a i automatskog rada kroz administraciju. Novi ekran **Barberland POC → Veza s dobavljačem** daje plan i rokove prije potvrde testne kupnje te poveznice na Woo naloge obje kopije. [Pokretanje, izvedba i granice](docs/engineering/poc-transport.md), [izvještaj 0.2.0](reports/poc-0.2.0.json).

**Ovo još nije javna Woo blagajna ni zajednička stvarna Woo/ERP zaliha.** Supplierova količina je odvojeni sintetički fond. Node radnik je razvojni adapter; produkcijski WP red poslova, GLS i udaljeni partneri slijede. Nijedna aktivna trgovina nije korištena za ove pokuse.

Privatni ZIP kopije od 9.12. ostaje verzija 0.1.0. Za novi par uzima se njegov `site` i aktualni kod iz ovog repozitorija, prema uputama iznad.

## Povijest: početni POC 0.1.0

Izrađena je lokalna WordPress kopija iz pune Barberlandove sigurnosne kopije od **9. prosinca 2026. u 19:20** (WP 7.1.5 / Woo 11.3.1). Kopija ima odvojenu SQLite bazu i novog lokalnog administratora. Mail, vanjski WordPress HTTP, cron i automatske nadogradnje su blokirani. Nije objavljena kao online staging i ne sadrži produkcijsku konfiguraciju za povezivanje.

U [lokalnoj izvedbi](docs/engineering/poc-implementation.md) može se kroz administratorski obrazac napraviti označena Woo narudžba s jednim, više izravnih, objedinjenim ili hibridnim paketima. Prikazuju se dobavljački Woo podnalozi s uputom za slanje/preuzimanje, raspodjela pouzeća, procjena udjela 50/50 i otkaz s povratom simulirane zalihe. Koriste se tri izmišljena dobavljača i pet privatnih artikala s vlastitim probnim slikama.

Kod je u [plugins](plugins), provjere u [tests](tests), rezultati u [izvještaju](reports/poc-0.1.0.json). Za poslovnu jezgru: `npm ci` pa `npm test`; `npm run build` izrađuje ZIP-ove dodataka. Privatna kopija s temom, izvornim slikama i bazom isporučuje se zasebno, nikada kroz javni GitHub.

Prvi prolaz je administratorski: javna blagajna, udaljeni Supplier API, pravi GLS i konačni mjesečni obračuni slijede. Cijeli produkcijski sustav još nije dovršen.

## Pregled u dvije minute

- Hogar vodi Nishman i Echosline te ima GLS ugovor. Korisnik navodi da Hogar sklapa i ugovore s partnerima za Barberland.
- Barberland vode **Ivan i Jan**: najprije se odbijaju zajednički troškovi, zatim rezultat dijele **50 % / 50 %**. Eventualnu naknadu Hogaru/Zoranu zasad plaća samo Jan iz svojeg dijela. Na Nishman robi Barberlandova robna razlika odgovara referentnom **Standard Commission** izračunu (u pregledanom kodu 3/7 vrijednosti robe); nema dodatne Nishmanove isplate Janu. Echoslineova transferna cijena dogovara se zasebno. Kanali su operativno odvojeni, uz istu pravnu osobu Hogar.
- **Potvrđeni projektni model: preprodaja bez vlastitog lagera. Hogar prodaje kupcu pod brendom Barberland; vanjski partner prodaje robu Hogaru i obavlja pripremu paketa.** Primjer računa: Frisko → Hogar 70 EUR; Hogar → kupac 100 EUR. Konkretni ugovori/cjenici još slijede.
- Cilj logistike: GLS preko Hogarova ugovora preuzima paket kod partnera; sav novac od pouzeća dolazi Hogaru. **Ovu kombinaciju mora potvrditi GLS za konkretni ugovor.**
- Početno postoji samo pouzeće. Nema kupona ni sniženja. Kartice su buduće proširenje, ne dio prve verzije.
- Početno se odabiru proizvodi koji su održivi za izravno slanje; jeftiniji artikli dodaju se postupno s rastom prometa i mogućnosti preuzimanja.
- Uvoz proizvoda uključuje slike/opise. Poslije se automatski usklađuje zaliha i tehnički nabavni podaci, bez prepisivanja Barberlandovih opisa, slika i prodajnih cijena.
- Interni standard dostave je **7 EUR po izlaznom paketu**, promjenjiv u postavkama. Partner ne prepisuje stvarni trošak svakog paketa.
- Kupac plaća **7 EUR ukupne dostave**; kada je vrijednost robe **iznad 40 EUR**, Barberland pokriva dostavu. Za POC doslovno: na točno 40 EUR naplaćuje se 7; konačni granični slučaj treba potvrditi.
- Frisko koristi WooCommerce. **Jan u Synesisu učitava Nishmanove Woo narudžbe, iz njih radi Račun G i zatim izvozi ažuriranu zalihu u Woo.** Polje Roba/Usluga → Slanje na web ima vrijednost Da za Nishman i Ne za Echosline. Zadržava se postojeća veza s nishman.hr.
- Nishman i Echosline uključuju se kao uobičajeni dobavljači u operativi, ali bez vanjske fakture Hogar → Hogar. Nishmanova narudžba iz Barberlanda ima **0 Nishmanove provizije Janu**, dok Jan zadržava svoju polovicu Barberlandova dogovorenog rezultata.
- Partner radi u standardnom WooCommerce pregledu i detalju narudžbe, uz slike, SKU i postojeća polja, s dodanim Barberland/GLS blokom.
- **Aktualni operativni opseg: samo Barberland.** Raniji plan POC-a na Echosline/Nishman produkciji suspendiran je novom korisnikovom uputom. Dobavljačke tokove zasad razvijati/provjeravati lokalno i na Barberlandu sa sintetičkim podacima, bez promjena drugih stranica.
- Neuspjela dostava vraća paket na dogovorenu adresu pošiljatelja; troškove snosi Barberland. Kod djelomično preuzetih narudžbi već isporučeni dio ostaje evidentiran.
- Potrebna su dva dodatka: **Barberland Hub** na Barberlandu i **Barberland Supplier** kod WooCommerce partnera.

## Pravilo slanja

| Situacija | Način isporuke |
| --- | --- |
| Sve s jednog mjesta otpreme | Partner šalje izravno |
| Više mjesta, dovoljan ostatak nakon svih dostava | Svaki partner šalje svoj dio |
| Više mjesta, premalen ostatak za zasebne pakete | Objedinjeno preko Barberlanda, ako ruta i ekonomika to dopuštaju |
| Dio se može poslati odmah, drugi se mora objediniti | **Hibrid:** dostupni izravni dio ide prvi, ostatak kroz sljedeću turu; vlastiti rok i COD svakog paketa |

Rok i podjela pouzeća moraju biti prikazani **prije potvrde kupnje**. Nema korisničkog procesa „možda ćemo prodati / potrebna provjera”. Tehničke iznimke i dalje se moraju nadzirati interno. Neisplativost se ne prikazuje kao izmišljeni nedostatak zalihe.

## Gdje početi

| Želim saznati | Dokument |
| --- | --- |
| Što je dogovoreno i što se promijenilo | [Dnevnik odluka](docs/project/decisions.md) |
| Preprodaja, provizija i odnos Hogar–Barberland | [Poslovni i pravni model](docs/business/legal-model.md) |
| Kako odvojiti vodstvo i rezultat unutar Hogara | [Upravljanje Barberlandom](docs/business/hogar-governance.md) |
| Kako podijeliti rezultat Ivanu i Janu | [Podjela 50/50](docs/business/management-shares.md) |
| Kako se računaju novac, dostava i isplate | [Financijski model](docs/business/settlements.md) |
| Koji minimalni doprinos predlažemo za POC | [Projekcije isplativosti](docs/business/contribution-proposal.md) |
| Što partner potpisuje i radi | [Suradnja s dobavljačima](docs/operations/supplier-onboarding.md) |
| Kako radi GLS i objedinjavanje | [Logistika](docs/operations/logistics.md) |
| Automatske naljepnice, A4 pozicije i praćenje | [GLS istraživanje i dizajn](docs/operations/gls-labels-tracking.md) |
| Što vidi kupac | [Kupnja i obavijesti](docs/operations/customer-experience.md) |
| Kako kupac otkazuje ili uklanja artikl | [Otkazivanje](docs/operations/cancellations.md) |
| Kako se uvoze proizvodi i čuva zajednička zaliha | [Katalog i zalihe](docs/specifications/catalog-inventory.md) |
| Što radi glavni dodatak | [Barberland Hub](docs/specifications/hub-plugin.md) |
| Što radi partnerov dodatak | [Barberland Supplier](docs/specifications/supplier-plugin.md) |
| Kako dodaci komuniciraju | [API i protokol](docs/specifications/integration-protocol.md) |
| Podaci, stanja i tehnički rubovi | [Arhitektura](docs/engineering/architecture.md) |
| Kada se smatra da sustav radi | [Scenariji prihvata](docs/engineering/acceptance.md) |
| Kako testirati prije Friska | [Plan POC-a](docs/engineering/poc-plan.md) |
| Kako povezati WordPress i hosting | [Pristupi i objava](docs/engineering/access-and-deployment.md) |
| Što dogovoriti prije POC-a i prije stvarne prodaje | [Priprema za prodaju](docs/business/launch-readiness.md) |
| Nishmanov dashboard i sprječavanje dvostruke provizije | [Integracija provizija](docs/specifications/nishman-commission.md) |
| Što još treba potvrditi i kojim redom razvijati | [Otvorena pitanja i razvoj](docs/project/roadmap.md) |
| Izvori vanjskih činjenica | [Izvori](docs/project/sources.md) |

Za novi AI: pročitaj [AGENTS.md](AGENTS.md), zatim odluke, otvorena pitanja i relevantne specifikacije. Oznaka **predloženo** nije korisnikovo konačno odobrenje.

## Financijska ilustracija

Mašinica 100 EUR, dogovorena nabava 70 EUR, standard dostave 7 EUR: kupac uplati 100 EUR pouzećem Hogaru, Hogar duguje partneru 70 EUR, a Barberlandovom obračunu ostaje 23 EUR prije ostalih troškova. To nije neto dobit ni izračun PDV-a. Ako fizički paket pripremi Frisko, time se ne mijenja pravni prodavatelj ili primatelj naplate.

## Stanje projekta

Ovo je dokumentirana osnova za dogovor i razvoj, ne produkcijski dodatak ili konačni ugovor. Nisu kontaktirani GLS/dobavljači, nisu premješteni proizvodi, nisu poslane narudžbe i nisu napravljene isplate. Repozitorij je javan: bez vjerodajnica, osobnih podataka kupaca i stvarnih bankovnih podataka.

## Potvrda radnog pristupa — 9. prosinca 2026.

U pregledniku je uspješno provjerena prijava u Barberlandovu WordPress administraciju. Time nisu instalirani dodaci niti izmijenjeni sadržaj ili postavke trgovine. Zaseban Barberland SSH ključ korisnik je već uvezao i autorizirao. Uspješna SSH veza još nije potvrđena zbog DNS ograničenja okruženja; uvoz se ne traži ponovno. Izrada lokalne kopije izvršena je kroz postojeći Barberlandov WordPress backup alat. Privatni ključevi i prijavne tajne ne pohranjuju se u ovom repozitoriju.
