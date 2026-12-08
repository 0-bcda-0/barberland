# Scenariji prihvata buduće implementacije

Ovo su zahtjevi provjere, **ne rezultati testiranja postojećeg dodatka**. Testove provesti nad stvarnom implementacijom i relevantnim WordPress/Woo verzijama. Iznosi su sintetički.

## Ponuda i checkout

| ID | Scenarij | Očekivanje |
| --- | --- | --- |
| A01 | Sve s jedne lokacije | Izravno, bez nepotrebne ture |
| A02 | Dva brenda, ista lokacija i stvarno jedan paket | Jedan paket/standard, ne dva |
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
| A34 | Roba 20/10 i kupčeva dostava 5 | Ukupan COD 35, ne dostava 5 na svakom paketu |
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
| A46 | Centralno 100/70 + kupčeva dostava 5 | Naplata 105, nabava 70, planski ostatak 28 |
| A47 | Partner naplati 100 i financira fiksnih 7 | Po ugovorenom sekundarnom modelu saldo -23 |
| A48 | Partner naplati 105 i financira fiksnih 7 | Saldo -28; kupčevih 5 nije dodatni poklon preko naknade 7 |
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
