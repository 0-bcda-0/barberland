# Scenariji prihvata buduće implementacije

> **MASTER RULE — 2026-12-09:** operativni rad dopušten je samo na Barberlandu. Ostale produkcijske stranice i zajedničke hosting postavke ne dirati. Raniji Echosline/Nishman POC koraci u ovom dokumentu nisu aktualna dozvola za izvođenje; vrijedi [AGENTS.md](../../AGENTS.md).

Ovo su zahtjevi provjere, **ne rezultati testiranja postojećeg dodatka**. Testove provesti nad stvarnom implementacijom i relevantnim WordPress/Woo verzijama. Iznosi su sintetički.

## Ponuda i checkout

| ID | Scenarij | Očekivanje |
| --- | --- | --- |
| A01 | Sve s jedne lokacije | Izravno, bez nepotrebne ture |
| A02 | Dva brenda, ista lokacija i dogovorena zajednička priprema jednog paketa | Jedan paket/standard, ne dva |
| A03 | Dva mjesta s dovoljnim doprinosom | Odvojeno izravno; točan broj paketa i rokovi |
| A04 | Nedovoljan doprinos, dostupno održivo objedinjavanje | Jedna završna pošiljka i dulji točno izračunat rok |
| A05 | Vanjski partner izvan rute | Nema prešutnog uključivanja u turu; izravno ili prethodno ograničena ponuda |
| A06 | Neizvediva kombinacija | Istinita prilagodba prije potvrde, ne lažna zaliha i ne korisničko čekanje ručne procjene |
| A07 | Promjena adrese, broja artikala ili cijene prije potvrde | Ponovni plan; potvrda bitno izmijenjenog iznosa/roka |
| A08 | Petak nakon cutoffa i blagdan | Kalendar se poštuje; ne slijepo +2 dana |
| A09 | Na pragu besplatne dostave | Točno odabrana granica/osnovica, bez različitog front/back ponašanja |
| A10 | Kupon/kartični gateway | Nije dio MVP korisničkog toka; spreman odvojeni payment model |

## Katalog i zalihe

| ID | Scenarij | Očekivanje |
| --- | --- | --- |
| A11 | Početni simple/variable uvoz | Ispravni roditelji, varijacije, lokalne slike i SKU |
| A12 | Ponovljeni uvoz | Bez novih duplikata proizvoda i istih slika |
| A13 | Dva partnera imaju isti SKU | Nema križnog ažuriranja |
| A14 | Lokalni Barberland opis/cijena izmijenjeni | Stock sync ih ne prepisuje |
| A15 | Nova izvorna nabavna cijena | Nova kupnja koristi novu verziju, stara narudžba zadržava snapshot |
| A16 | Nedostaje ovlaštena nabavna cijena | Nema nepouzdane automatske odluke/prodaje |
| A17 | Dvije trgovine istodobno kupuju zadnji komad | Jedan prihvat, drugi stvarno odbijen; zajednički fond ne ide u minus |
| A18 | Ista rezervacija commitana dvaput | Jedan nalog i jedno stock zaduženje |
| A19 | Stariji stock događaj stigne poslije novijeg | Ne vraća staru količinu |
| A20 | Istek privremene rezervacije | Roba oslobođena jednom, ali committed nalog ne istječe |
| A21 | Drugi partner odbije | Prethodne privremene rezervacije oslobođene; nema ranog dispeča |
| A22 | Bundle dijeli komponente s drugim proizvodom | Jedan stvarni fond, podrška potvrđena ili tip isključen iz pilota |
| A23 | ERP/Woo neslaganje | Jedan odabran autoritet, nema dvostruke količine |
| A24 | Izvor prestane slati dovoljno svježe podatke | Zaustavljena nova kupnja prema pravilu, istinita poruka i interni alarm |

## Narudžbe i komunikacija

| ID | Scenarij | Očekivanje |
| --- | --- | --- |
| A25 | Ponovljen HTTP nakon izgubljenog odgovora | Isti poslovni rezultat, bez drugog naloga |
| A26 | Partner ne odgovori tijekom commita | Oporavak stanja; već prihvaćena roba ne šalje se prerano |
| A27 | Partner u preuzimanju | Jasna HOLD uputa, nula COD za internu fazu, nema direktnog paketa |
| A28 | Direktni partner pod Hogarovim GLS-om | Njegova adresa prikupa; Hogar naplata i račun prijevoza; potvrđena povratna adresa |
| A29 | Postojeći partnerov e-mail/fiskalni dodatak | Nema druge maloprodajne fakture ili potvrde krajnjem kupcu |
| A30 | Pogrešan tenant/potpis ili izmijenjen COD | Zahtjev odbijen bez mutacije |
| A31 | Isti idempotency ključ, drukčije tijelo | Sukob i audit, bez tihe zamjene |
| A32 | Pregled partnera A | Nema podataka partnera B, ukupne marže ili glavnog GLS ključa |

## Paketi i pouzeće

| ID | Scenarij | Očekivanje |
| --- | --- | --- |
| A33 | Roba 100/50, dva paketa, besplatna dostava | COD 100 + 50 = 150; kupac unaprijed vidi raspodjelu |
| A34 | Roba 20/10 i kupčeva dostava 7 | Ukupan COD 37, ne dostava 7 na svakom paketu |
| A35 | Jedan artikl podijeljen u dva paketa | Količine i ukupna naplata očuvani do centa |
| A36 | Ponovni ispis naljepnice | Ista pošiljka, bez novog COD-a |
| A37 | GLS timeout nakon mogućeg kreiranja | Prvo dohvat/oporavak, nema slijepog dupliciranja |
| A38 | GLS delivered, nema doznake | Logistički dostavljeno; financijski čeka uplatu |
| A39 | Zbirna doznaka više Hogarovih kanala | Uparene reference, kontrolni zbroj; tuđi prihod ne dodaje se Barberlandu |
| A40 | Isti COD izvještaj uvezen dvaput | Jedna naplata |
| A41 | GLS odbitak od bruto naplate | Evidentirani bruto/odbitak/neto, ne pogrešno nenaplaćena razlika |
| A42 | Kupac ne preuzme ništa | Konačni povrat, trošak Barberlanda, primjereni storno/dokument; bez izmišljene isplate |
| A43 | Kupac preuzme samo jedan od dva paketa | Plaćeni dio ostaje; otkaz/povrat samo odgovarajućeg dijela |
| A44 | Povrat je najavljen, roba nije fizički stigla | Nema automatski prodajne zalihe |

## Obračun i pravni identitet

| ID | Scenarij | Očekivanje |
| --- | --- | --- |
| A45 | Centralno 100/70/7 | Vanjskom partneru 70, planski ostatak 23; bez 7 naknade partneru |
| A46 | Posebna ilustracija centralno 100/70 + kupčeva dostava 7 | Naplata 107, nabava 70, planski ostatak 30 |
| A47 | Partner naplati 100 i financira fiksnih 7 | Po ugovorenom sekundarnom modelu saldo -23 |
| A48 | Partner naplati 107 i financira fiksnih 7 | Saldo -30; kupčevih 7 nije dodatni poklon preko naknade 7 |
| A49 | Standard promijenjen na 8 | Povijest ostaje na 7, nova kupnja na 8 |
| A50 | GLS stvarno zaračuna 6 ili 8 uz standard 7 | Dobavljač ništa ne prepisuje, nema izmjene njegove nabave; razlika Hogarova analitika |
| A51 | Povrat poslije zaključenog obračuna | Nova korekcija vezana na izvor, stari obračun nepromijenjen |
| A52 | Generiran i odobren mjesečni izvještaj | Nije automatski označena bankovna isplata |
| A53 | Hogar/Nishman/Echosline isti subjekt | Interni transfer, nema B2B računa ili isplate sebi i dvostrukog prihoda |
| A54 | Novi pravni subjekt u budućnosti | Stare narudžbe zadržavaju starog prodavatelja/ugovor |
| A55 | Nepreuzeta objedinjena roba vraćena Hogaru | Vidljiv ostatak i daljnji povrat partneru, ne nestanak robe |
| A56 | Račun dospio, COD još nije doznačen | Obveza i politika isplate razdvojene; ugovor/knjigovodstvo definiraju postupak |

## Pilot koji tek treba izvesti

Jedan dobavljač, jedna izravna COD pošiljka pod Hogarovim ugovorom, točan prikup/povrat i iznos, potvrđena bankovna doznaka, ispravni računi i probni mjesečni izvještaj. Zatim više paketa i zajednička tura. Stvarni pilot zahtijeva dogovor s uključenim stranama i poslovnu autorizaciju; nije dio provjere ovih dokumenata.

## Dodatni scenariji iz naknadnih potvrda

| ID | Scenarij | Očekivanje |
| --- | --- | --- |
| A57 | Standardni Woo partnerov detalj | Slike, naziv, SKU, varijacije i standardni podaci ostaju; Barberland/GLS blok ne traži drugu aplikaciju |
| A58 | Woo iznos radnog naloga je nabava 70, kupčev dio 100 | Naljepnica ima COD 100, ne 70 |
| A59 | Automatska izrada PDF-a | Nema prepisivanja forme; naljepnica i prikup imaju odvojeno stanje |
| A60 | Šest A4 naljepnica od pozicije 1 | Dva lista, drugi slobodan na 3/4; sedma počinje na 3 |
| A61 | Reprint ili otkazan fizički ispis | Isti parcel number; download nije potvrda potrošenog papira ili predaje |
| A62 | Dva operatera istog pisača | Nema skrivenog dijeljenja nepouzdanog fizičkog paper-state; eksplicitna pozicija/potvrda |
| A63 | Pozadinsko GLS praćenje | Statički događaji dolaze bez klikanja; API error ima backoff i nadzor |
| A64 | Hibrid direct + kasnija tura | Izravni dio ne čeka; odvojeni rokovi i COD; ukupan iznos očuvan |
| A65 | Roba 39,99 / 40,00 / 40,01 | POC kupčeva dostava 7 / 7 / 0, pretpostavka točno 40 vidljiva |
| A66 | Roba 34 + dostava 7 = COD 41 | Nema pogrešnog oslobađanja dostave jer je roba ispod praga |
| A67 | GLS prozor 11–15, narudžba 14:59 | Partnerova priprema/cutoff odlučuje, bez jamstva istodnevnog prikupa |
| A68 | Gost ili drugi korisnik pogađa order ID | Nema autorizacije za otkaz na temelju samog broja ili e-maila |
| A69 | Link skener otvori e-mail poveznicu | Sam GET ne otkazuje narudžbu |
| A70 | Uklanjanje artikla prije predaje | Novi pregled ukupnog iznosa, dostave/COD-a i roka; samo jedna konačna izmjena |
| A71 | Utrka otkaza i partnerove predaje | Sigurno zaključavanje/ishod; ne lažno potvrđen otkaz predanog paketa |
| A72 | Otkaz nakon printa | Povučena ili sigurno evidentirana stara naljepnica, nema dva aktivna COD plana |
| A73 | Echosline produkcijski POC bez ERP veze | Samo odobreni artikli/male delte; obična prodaja ostaje aktivna; bez testne fakture |
| A74 | POC događaj izvan allowlista ili live_label želi fizički prikup | Odbijen prekoračeni scope; dopuštena label proba nije neograničeni live_shipment |
| A75 | Nishman nalog iz Barberlanda s VIP/Bundle/override | Nulta Nishman komisija; zaseban Barberland Sales prikaz |
| A76 | Kasno/ponovljeno origin označavanje | Nema pogrešnog povijesnog false snapshota ili stare cache komisije |
| A77 | Ivan/Jan osnovica 23 | Informativno 11,50 / 11,50; procjena nije automatski odobrena isplata |
| A78 | Centni ostatak ili kasni refund | Determinističko poravnanje i korekcija, bez trajnog favoriziranja jedne osobe |
| A79 | Isti Hogar, dva dobavljačka profitna centra | Odvojena operativna salda, bez računa sebi i dvostruke maloprodaje |
| A80 | Synesis stock push nakon Woo rezervacije | Otkriven mogući overwrite; nema izmišljene ERP potvrde, prije stvarne prodaje potvrđen postupak očuvanja zaduženja |
| A81 | Izbornik GLS klijenta drukčiji od imena adrese | Blokirana pretpostavka ugovornog vlasnika; naziv adrese ne odlučuje primatelja naplate |

Ovo je šira produkcijska matrica prihvata, ne popis potpuno provedenih testova. Lokalni POC 0.1.0 provjerava podskup: četiri logistička plana, COD, centne iznose, rezervacije/ponovne zahtjeve, delta otkaz, Woo podnaloge, 50/50 i izolaciju. [Izvedba](poc-implementation.md) i [izvještaj](../../reports/poc-0.1.0.json) navode provedene provjere. GLS, udaljeni API, javni checkout, parcijalni povrati i konačni obračuni ostaju nedokazani.

## Produkcijski POC i ručni računi — novija pojašnjenja

| ID | Scenarij | Očekivanje |
| --- | --- | --- |
| A82 | Aktivacija Supplier dodatka na live webshopu | Izvan dopuštenih artikala/naloga nema promjene redovnog checkouta, zalihe, e-maila ili provizije |
| A83 | Echosline 100, test -5, stvarna prodaja -1, poništenje testa | Ako je delta pouzdana, konačno 99, ne slijepi povrat na 100 |
| A84 | Vanjski overwrite između testnog minusa i poništenja | Nema slijepog +5; traži se usklađivanje stvarnog stanja |
| A85 | POC nalog na Nishmanu dok dashboard nije izmijenjen | Ne ulazi u processing/completed redovni obračun; origin meta sam ne rješava proviziju |
| A86 | Prava Nishman prodaja s GLS probnim prefiksom | Stvarna prodaja/komisija ostaju Nishman; mijenja se samo transportna referenca |
| A87 | Povlačenje stvarne probne GLS naljepnice | Potvrđeno u GLS-u i sačuvan audit; brisanje PDF-a nije dovoljno |
| A88 | Novi lokalni POC nalog | Probni dobavljački nalog ostaje u izoliranom okruženju. U odobrenom produkcijskom pilotu provjeriti da postojeći Synesis uvoz nudi točan kupčev zapis te da jedan račun pokriva jednu kupnju. |
| A89 | Javno dostupan Barberland pre-production | POC kupnja ograničena na operatere, bez oslanjanja na nepoznatu domenu |

## Dodatne provjere raspodjele

| ID | Scenarij | Očekivanje |
| --- | --- | --- |
| A90 | Nishman roba S=100 prema referentnoj Standard formuli | Barberlandova robna razlika 42,86; lokalna Nishman dodatna provizija 0 |
| A91 | Prethodni primjer uz zajednički izlazni standard 7 i bez drugih troškova | Osnovica 35,86; Ivan 17,93 i Jan 17,93 |
| A92 | Zasebna ilustrativna naknada Hogaru 5 iz Janove polovice | Ivan ostaje 17,93, Jan 12,93 i naknada 5; nema ponovnog zajedničkog odbitka |
| A93 | Janova naknada premašuje njegov dio | Nepokriveni saldo vidljiv; ne terećuje Ivana niti lažno prikazuje novac za isplatu |
| A94 | Echosline bez dogovorenog cjenika | Nema automatskog preuzimanja Nishmanove Standard formule |


## Provedeni lokalni transportni podskup 0.2.0

[Izvještaj](../../reports/poc-0.2.0.json) bilježi 260 provjera: 41 poslovne jezgre, 70 klasičnog Woo spremišta, 70 HPOS-a, 68 potpisanog HTTP-a između dviju baza i 11 administratorskog toka s automatskim radnikom. Zadnji tok uključuje stvarni POST pregleda/potvrde, standardni dobavljački Woo ekran sa slikom/SKU-om/uputom, cijeli otkaz i odbijanje neispravnog nonce-a. To je administratorski POC, ne potvrda javnog Woo checkouta.

Izgubljen odgovor commita, nastavak radnika poslije rezervacije, nastavak prekinutog sync snapshot-a, očuvanje uredničkih polja, odbijanje stare revizije, kompenzacija djelomične rezervacije i očuvanje neovisne fixture-prodaje jesu provjereni. Stvarni Woo/ERP stock pool, fizička predaja, parcijalni povrat, GLS, doznake i mjesečni obračun nisu ovime dokazani.
