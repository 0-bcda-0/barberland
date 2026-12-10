# Stanje odluka i redoslijed razvoja

> **MASTER RULE — 2026-12-09:** operativni rad dopušten je samo na Barberlandu. Ostale produkcijske stranice i zajedničke hosting postavke ne dirati. Raniji Echosline/Nishman POC koraci u ovom dokumentu nisu aktualna dozvola za izvođenje; vrijedi [AGENTS.md](../../AGENTS.md).

## Trenutačno stanje

Lokalna Woo izvedba od 0.5.0 obuhvaća klasičnu gostujuću blagajnu na dvjema Woo kopijama, paralelni test izvornog Woo fonda na MariaDB-u, WooCommerce Action Scheduler, oporavak tijekom Woo upisa, cijeli otkaz iz potvrde kupnje te simulaciju GLS paketa, naljepnica i praćenja. [Rezultat i pokretanje](../engineering/poc-release.md). U postojećem woo-sales-dashboardu pregledan je kod; korisnik je odabrao **zasad samo specifikaciju, bez izmjene tog repozitorija**.

Verzija 0.6.0 dodaje [odvojeni MyGLS sandbox pilot](../engineering/mygls-sandbox-pilot.md). Izvedba i provjere su lokalne. Prvi poziv testnom GLS-u slijedi s odobrenim testnim računom.

## Potvrđeno, više ne pitati kao otvorenu odluku

- Preprodaja bez vlastitog lagera, Hogar prodavatelj pod Barberlandom, vanjski partner prodaje Hogaru i priprema robu.
- Frisko koristi WooCommerce. Hogar koristi Synesis od Pupille za zalihe/račune/fiskalizaciju.
- Zoran vodi Hogar/Echosline, Jan Nishman, Ivan i Jan Barberland: zajednički troškovi pa 50/50. Zasebnu naknadu Hogaru zasad snosi samo Jan iz svog dijela. Nishmanov Standard Commission iznos ulazi u Barberlandovu robnu razliku (referentno 3S/7).
- Nishman/Echosline zasebni operativni dobavljači, uz isti Hogar/isto fizičko skladište; nema vanjskih računa sebi.
- Nishman nalog iz Barberlanda ima 0 dodatne Nishman provizije Janu.
- Kupčeva dostava 7 EUR ukupno; iznad 40 EUR robe snosi je Barberland. Fiksni standard izlaznog paketa 7; partner ne unosi stvarnu tarifu.
- Standardni Woo ekran narudžbe s dodatnim blokom, automatski PDF, A4 izbor početka 1–4.
- GLS može preuzimati s različitih adresa pod Hogarovim ugovorom i uplaćivati pouzeće Hogaru.
- GLS prikup prema korisniku pon–pet 11–15; priprema i cutoff po partneru.
- Hibrid: izravni dio prvi, objedinjeni ostatak kasnije.
- Samostalni cijeli/djelomični otkaz kad se roba može sigurno zaustaviti, automatski tracking i odvojena evidencija doznake.
- Najnoviji MASTER RULE ograničava operativni rad na Barberland. Raniji produkcijski dobavljački POC je odgođen; lokalni mock/sintetički testovi bez zahvata na drugim stranicama.

## Otvoreno za produkciju

| ID | Pitanje | Vlasnik | Napomena |
| --- | --- | --- | --- |
| O03 | MyGLS API račun i ClientNumber, povratna adresa i ovlasti za odabranu lokaciju | Jan/Zoran/GLS | Prikup s različitih adresa i COD na Hogaru potvrđeni. Testirati točan račun i prikaz |
| O04 | Vanjski cjenik, Echosline transferi, potvrda Nishman referentne cijene/porezne osnovice | Komercijala/knjigovodstvo | Nishman pravilo Standard Commission potvrđeno; referentni kod pregledan, instalacija još nije |
| O05 | Porezna osnovica 7 i pravilo povratnog troška | Financije | Iznos standarda potvrđen, povrat nije automatski uključen |
| O06 | Predloženi minimum max(5 EUR, 8 % robe) | Ivan/Jan | Scenarijski prijedlog, još nije potvrđen |
| O07 | Točno 40 EUR i eventualna područja/iznimke | Vodstvo | POC pretpostavka: >40 besplatno, na 40 naplatiti 7 |
| O08 | Ruta/cutoff/priprema i stvarna obrada | Svaki partner | GLS prozor nije raspored svih partnera |
| O10 | Nabavna obveza, dospijeće, obračunski dan, odobrenja povrata | Ugovorne strane | Mjesečni izvještaj ne zamjenjuje račun |
| O11 | Kako postojeći Synesis → Nishman push utječe na Woo rezervacije | Zoran/razvoj | Nema novog ERP konektora; Nishman prvo read-only, prije stvarne prodaje očuvati nedovršena zaduženja |
| O12 | COD reference u izvještaju i bankovnoj doznaci | Zoran/GLS | Provjeriti stvarni izvoz, ne mijenjati naziv adrese kao zamjenu |
| O13 | Jedan kupčev račun iz Barberlandove narudžbe | Zoran/knjigovodstvo | Poznate Synesisove šifre su potvrđene. Pri prvom stvarnom računu povezati broj računa i izvornu narudžbu. |
| O14 | WP/Woo/PHP, HPOS, checkout i produkcijski pristupi/POC scope | Razvoj | Potrebno prije implementacije/deploya POC-a |
| O15 | Pakiranje/povrat i pripadajuće naknade | Komercijala | Nije dogovoreno i ne izmišljati |
| O16 | Pojedine kategorije troškova/poreza, rezerve, pravna isplata i iznos Janove naknade Hogaru | Ivan/Jan/Zoran | Zajednički troškovi prije 50/50 potvrđeni; Hogarova naknada samo Jan nakon podjele |

## POC prije komercijalnog kontakta

Aktualno se izvršava samo lokalni POC. Prvi prolaz kataloga, rezervacija, četiriju logističkih scenarija, Woo podnaloga i cijelog otkaza izveden je na sintetičkim podacima. [Plan P0–P7](../engineering/poc-plan.md) ostaje šira specifikacija; koraci prema produkcijskim dobavljačima su suspendirani. Lokalni potpisani transport i odvojene baze sada postoje. Lokalna zajednička Woo zaliha i klasična blagajna su uvedene. Test konkurencije za zadnji komad izveden je na lokalnim MariaDB kopijama. GLS simulacija i oporavak nakon spremljenih Woo naloga su implementirani. Za stvarni pilot ostaju produkcijski WP radnik, provjera MyGLS API-ja za taj račun i provjere stvarnog izvora zalihe, uključujući ERP ako ga dobavljač koristi.

Lokalni prolaz potvrđuje jednu kupčevu narudžbu, podnaloge, rezervacije, otkaz i simulaciju GLS-a. Sljedeći tehnički korak je priprema izdanja za kontroliranu probu na Barberlandu sa sintetičkim katalogom i simuliranim dobavljačem. Trenutačni dodaci se aktiviraju samo na lokalnim kopijama. Poslovna provjera računa i razduženja nastavlja se s prvom odobrenom stvarnom prodajom. [Granice POC izdanja](../engineering/poc-release.md) · [Pilot kupčeva računa i dobavljačkih naloga](../engineering/synesis-order-pilot.md)

Kontrolirana administratorska proba na Barberlandu dovršena je u izdanju 0.1.1. Hosting koristi barem jednu netransakcijsku tablicu pa je jedan probni ciklus narudžbe, simulacije dobavljača i otkaza izveden u odvojenoj evidenciji. Potvrđeno je pet privatnih artikala. [Postupak i nalaz](../engineering/site-pilot.md#rezultat-na-barberlandu--10-prosinca-2026)

Izdanje 0.1.2 potom je na Barberlandu spremilo kupčev Woo nalog i dva lokalna probna podnaloga uz postojeću MyISAM pohranu. Woo status otkaza potvrđen je na sva tri zapisa, a probna zaliha vraćena. [Izravan Woo upis](../engineering/site-pilot.md#izravan-woo-upis-u-izdanju-012)

Prvi stvarni dobavljački spoj planiran je s Echoslineom. Najprije se isprobava prijenos dvaju ili triju artikala u Barberlandove skice, potom probni podnalog i otkaz u odobrenoj Echosline okolini. [Redoslijed i kriteriji prolaza](../engineering/poc-plan.md#sljedeći-integracijski-pilot--echosline-i-barberland)

## Redoslijed izrade

1. Zaključiti testne capabilityje i adapter granice, okruženja te sintetičke podatke.
2. Katalog/mapiranje i standardni Woo radni nalog; source-channel oznake i sandbox izolacija od početka.
3. Pouzdani transport, rezervacije/kompenzacije i cjenovni snapshot; financijska evidencija od prve testne transakcije.
4. GLS adapter: usporedba službenog dodatka s tankim API adapterom; centralne vjerodajnice, automatska izrada, postojeći PDF/reprint, pozadinski statusi.
5. Multi-direct, consolidation i potvrđeni hybrid, rokovi i raspodjela COD-a, sigurni otkazi.
6. Obračuni dobavljača/profitnih centara, 50/50 kartice, korekcije i uparivanje naplate.
7. Samo specifikacija Nishman dashboarda sada; kasnija izričita implementacija s testovima, cache migracijom i zasebnim PR-om.
8. Provjerena demonstracija pa dogovor s Friskom/GLS-om i stvarni pilot, uz zasebno autoriziranu produkcijsku isporuku.

## Rizici koje zadržavamo vidljivima

Slab volumen za rutu, besplatni prag koji smanjuje doprinos, nepreuzimanje i roba vraćena Hogaru, isti stock izložen u više webshopova, kašnjenje ERP-a, dvostruka fiskalizacija, dupli GLS broj na retry, promjena nakon printa/predaje, doznaka bez reference i dvostruka Janova provizija. Odgovori su dokumentirani u pripadajućim specifikacijama, ne smatraju se riješenima bez provjere implementacije.

## Mjerenje pilota

Broj paketa/lokacija, doprinos po standardu, povrati i nepreuzimanja, stvarni agregirani GLS trošak, vrijeme pripreme i rada operatera, točnost obećanog datuma, gustoća ture, razlika procjene/potvrđenog rezultata, neslaganja doznaka/obračuna i vrijeme partnerovih radnji. Tek stvarni podaci opravdavaju promjenu praga ili širenje jeftinog kataloga.

## Kasnije

Kartice, promocije, bankovno automatsko izvršavanje isplata, drugi dostavljači/ERP-i, naplata partneru preko njegova ugovora, optimizacija ruta i eventualno novo društvo. Trenutačni zahtjev za planom ne uključuje automatski izradu/deploy tih funkcija.

## Precizirani postojeći tok i prvi zadatak

Synesis učitava Nishmanove Woo narudžbe na Janov zahtjev. Jan iz narudžbe radi Račun G i zatim izvozi Synesisovu količinu u Woo. U polju Slanje na web Nishman ima Da, a Echosline Ne. Postojeću 1:1 vezu i rješavanje više webshopova ne mijenjamo. Aktualni prvi implementacijski zadatak je lokalni/Barberland prolaz sa sintetičkim katalogom i mock dobavljačem → označen Barberland testni nalog → simulirana rezerva i otkaz. Raniji Echosline prolaz ne izvodi se bez nove konkretne upute; druge produkcijske stranice ostaju izvan opsega.

[Priprema za stvarnu prodaju](../business/launch-readiness.md) razdvaja interne pokuse od ugovora/uvjeta za kupce. Izrada/instalacija koda nije provedena samim ažuriranjem dokumentacije.

## Potvrđeno povezivanje — 9. prosinca 2026.

Barberland WordPress login uspješno je provjeren u pregledniku. O14 je djelomično riješen: admin pregled radi, zaseban SSH ključ pripremljen; čekaju uvoz/autorizacija javnog ključa i potvrda SSH korisnika/porta/mape te stvarni test veze i WP-CLI-ja. Hub/Supplier ostaju neimplementirani, ništa nije instalirano niti je POC započet ovom prijavom.

## Spremnost razvoja — 2026-12-09

Za lokalnu izradu prvog POC-a raspoloživi su model, specifikacije, Barberland admin pristup i read-only tehnička inventura (WP 7.1.5 / Woo 11.3.1 / PHP 8.5.13 / klasični checkout). Korisnik potvrđuje autoriziran SSH ključ i dostavlja potvrdu pune ciljne mape. SSH doseg iz okruženja nije provjeren uspješnom vezom: DNS razrješavanje kandidata hosta nije uspjelo prije autentikacije. Ne miješati tu prepreku s nedostatkom specifikacije ili nevaljanim ključem. Kod dodataka još nije izrađen/instaliran; pripremna inventura nije izvršeni POC.
