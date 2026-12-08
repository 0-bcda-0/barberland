# POC prije kontakta s Friskom

Status: plan, ne implementiran ili proveden test. Cilj je dokazati iskustvo dobavljača, razmjenu naloga/zalihe, naljepnice, praćenje, otkazivanje i nultu Nishman proviziju bez ovisnosti o Friskovu pristupu.

## Okruženja i uloge

| Strana | Uloga |
| --- | --- |
| Barberland testna kopija | Hub, kupac, planer, financije i dva management udjela |
| Echosline testna kopija | Prvi Supplier, simulacija vanjskog partnera/lokacije |
| Nishman testna kopija | Drugi Supplier, origin marker i provjera Commission to Pay |
| GLS mock, zatim službeni testni račun ako postoji pristup | PDF/statusi/greške bez produkcijskog prikupa/naplate |
| Synesis testni ili ugovoreni izolirani put | Provjera jednog stock/accounting vlasnika, bez stvarne fiskalizacije u prvoj fazi |

Echosline nema povezanu webshop zalihu pa je pogodan za simulirano stanje, ali poslovni webshop nije automatski bezopasan „dummy”. Ne mijenjati njegov javni katalog/zalihe testovima. Koristiti staging ili zaseban eksplicitni sandbox tenant i skup proizvoda; testni događaji ne smiju doći u poslovne narudžbe, stvarni e-mail, Synesis ili produkcijski GLS.

Echosline/Nishman stvarno dijele Hogarovo skladište. POC smije koristiti virtualne warehouse ID-jeve da izvede direct, consolidation i hybrid, ali to nije druga pravna osoba ili stvarna druga zaliha. Produkcija vraća stvarno mapiranje fizičkih fondova. Odvojeni management ne znači dva seta istih komada.

## P0 — priprema i sigurni rubovi

Potvrditi verzije WP/Woo/PHP, HPOS, checkout, postojeće stock/račun/dostava dodatke i Synesis tok. Seed 8–12 sintetičkih artikala: simple/variation, jedan jeftin, jedan skuplji, jedan zadnji komad, jedan isti SKU na dvije strane. Nabavne cijene su označeni POC cjenik, ne ponuda Friska.

Dry-run flag zabranjuje live GLS API, stvarnu fiskalizaciju i naplatu te šalje e-mail samo u testni inbox. Na svim ekranima vidljiva TEST oznaka. Izolirani ključevi i namespace. Pripremiti reset samo testnih podataka i backup/rollback.

## P1 — katalog i UI jednog partnera

Instalirati budući Supplier na Echosline test i Hub na Barberland test. Uvoziti slike/opise kao skice, odobriti odabrane proizvode, promijeniti opis lokalno, poslati novu zalihu i dokazati da se tekst ne prepisuje. Jedna testna narudžba automatski se pojavi u standardnom Woo list/detailu partnera sa slikom, SKU, varijantom, količinom, adresom i jasnom radnom uputom. Ne graditi posebnu paralelnu aplikaciju za osnovnu obradu.

## P2 — zaliha, rezervacija i iznimke

Simulirani stock adapter čuva ograničene količine. Dva istodobna zahtjeva za zadnji komad: samo jedan uspije. Ponovljeni commit ne skida dva puta; istekao token oslobađa samo svoje komade; partnerov prekid ne šalje robu prije potvrde. To dokazuje protokol, ne budući Synesis/Woo konflikt: produkcijsko povezivanje autoritativnog stocka je zaseban gate.

## P3 — naljepnice i ispis

Najprije mock PDF i transportne greške. Zatim uz testni GLS pristup usporediti službeni Woo dodatak i tanki Hub API adapter. Napraviti šest sintetičkih pošiljaka na početnoj poziciji 1: dva A4 lista, drugi slobodan na 3 i 4. Sedmi ispis na 3. Reprint na drugoj poziciji čuva isti broj, timeout ne stvara duplikat. Stvarni pisač/papir testirati bez skeniranja paketa u produkcijski promet.

Razdvojiti izradu naljepnice od naručivanja stvarnog prikupa. Bez testnog GLS pristupa POC ostaje mock: to se u demonstraciji jasno navodi.

## P4 — dva partnera, hibrid i rokovi

Dodati Nishman Supplier u testu. Scenariji: samo Echosline; samo Nishman; oba s profitabilnim izravnim paketima; zajednička tura; jedan izravni dio + kasniji zajednički ostatak. Kupac vidi 7 ukupne dostave ili besplatno kad roba prelazi 40, broj paketa, zasebne COD iznose i datume. Testirati 39,99 / 40,00 / 40,01 te vikend i prikup pon–pet 11–15.

POC raspored ruta je jasno sintetički, unosi se npr. za dva radna dana tjedno. Ne pretvoriti ga u trajni dogovor sa stvarnim dobavljačem.

## P5 — otkazivanje i praćenje

Kupac uklanja jedan od dva artikla bez nove narudžbe, uz novi pregled dostave/COD-a. Otkaz prije i poslije izrade naljepnice; utrka s partnerovom predajom; dio predan, dio još kod partnera. Tracker automatski obradi partial delivered, povrat i zakašnjeli događaj. Nema ručnog otvaranja GLS stranice za svaku pošiljku. Mock dostavljeno ne znači stvarna doznaka.

## P6 — financije i provizije

Centralna naplata 100 / transfer ili nabava 70 / standard 7 → ilustrativno 23 za Barberland; Ivan 11,50 i Jan 11,50 prije ostalih troškova. Prikazati procjenu i potvrđeno raspoloživo odvojeno. Nishmanova ista izvorna prodaja u Barberland Sales ima 0 komisije, čak i uz VIP/bundle/manual override.

Povrat nakon zaključene isplate daje novu korekciju. Interni Nishman/Echosline saldo postoji, ali nema računa Hogar → Hogar i druge vanjske maloprodaje. Synesis import se prvo simulira i provjerava bez fiskalizacije; tek zaseban test smije dokazati produkcijsku kompatibilnost.

## P7 — demonstracija za Frisko

Pripremiti prikaz toka: nova narudžba → standardni Woo ekran sa slikama → gotov PDF → gumb/oznaka spremno → automatski statusi → mjesečni obračun. Pokazati koliko je radnji potrebno i koje ostaju čovjeku (fizičko pakiranje/predaja). Ne prikazivati simulirani GLS/Synesis kao već provjerenu produkciju.

Izlazni kriteriji: bez duplih narudžbi/naplata/računa; pravilne zalihe; točni COD zbrojevi; jasan hibridni rok; siguran reprint; djelomični otkaz/povrat; nulta Nishman komisija; 50/50 prikaz; uparivanje doznake; oporavak od timeouta; provjerene ovlasti i odsutnost live učinka. Tek nakon toga kontakt/pilot kod Friska prema poslovnom dogovoru.

## Što nije dokazano prije stvarnog pilota

Friskov stvarni cjenik, njegova točna stock konfiguracija, njegovi rokovi i operativni prihvat; Hogarova kombinacija GLS prikupa/naplate/povrata; reference na stvarnoj doznaci; Synesis automatika i dokumenti u stvarnom Hogaru. Sve ostaje označeno kao vanjska potvrda, ne razlog da se blokira razvoj mock POC-a.
