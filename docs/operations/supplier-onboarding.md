# Suradnja i uključivanje partnera

> **MASTER RULE — 2026-12-09:** operativni rad dopušten je samo na Barberlandu. Ostale produkcijske stranice i zajedničke hosting postavke ne dirati. Raniji Echosline/Nishman POC koraci u ovom dokumentu nisu aktualna dozvola za izvođenje; vrijedi [AGENTS.md](../../AGENTS.md).

## Poslovna ponuda partneru

Barberland donosi dodatnu prodaju odabranog asortimana. Partner ne kupuje oglašavanje unaprijed, ne unosi dvostruko artikle i ne prepisuje poštarinu po paketu. U preferiranom modelu partner priprema robu, predaje je GLS-u ili Hogaru, te pregledava automatski pripremljeni mjesečni obračun.

Obveza fizičke pripreme i predaje robe ostaje: „instalacija dodatka i pregled isplate” nije doslovno sve. Tehničku konfiguraciju i podršku treba preuzeti Barberland/Hogar gdje god je moguće.

## Ugovorna osnova koju treba sastaviti

Ovo je popis točaka za sastavljanje ugovora, nije gotov pravno odobren ugovor.

| Tema | Potreban dogovor |
| --- | --- |
| Stranke | Točni registrirani podaci Hogara i partnera; ovlasti potpisnika |
| Model | Preprodaja kao preporuka; ne miješati s provizijskim modelom bez izričite odluke |
| Asortiman | Odobreni artikli, pravo prikaza slika/opisa/logotipa, distribucijska ograničenja |
| Nabava | Iznosi/osnovice PDV-a, cjenik ili formula, datum primjene, obavijest o promjeni |
| Zaliha | Izvor istine, sigurnosna količina ako je dogovorena, rezervacija, rok i prekid veze |
| Priprema | Cutoff, radni dani, pakiranje, oznake, predaja i evidentiranje iznimaka |
| GLS | Čiji ugovor, primatelj naplate, prikup, povratna adresa, ovlaštenja |
| Obračun | Nastanak obveze, dospijeće, datum isplate, izvještaj, odobrenja i neslaganja |
| Nepreuzimanje | Trošak Barberlanda; povrat robe/odobrenje nabave mora biti izričito dogovoreno |
| Pogreška/šteta | Krivi artikl, nedostatno pakiranje, transportna šteta, dokaz i odgovornost |
| Kupčev povrat i servis | Rokovi obrade, adrese, servisna dokumentacija, tko vraća novac kome |
| Podaci | Potrebni kupčevi podaci, ovlasti, uloge i svrhe obrade prema stvarnim odnosima |
| Prestanak suradnje | Povlačenje ponude, otvorene narudžbe, rezervacije, povrati i završni obračun |

## Koraci uključivanja

1. Dogovoriti cjenik i pilot-asortiman, prvo artikle održive za izravno slanje. Izvan ZG bez preuzimanja ne uključivati jeftine neodržive artikle.
2. Potvrditi pravnu osobu i lokaciju; ne kreirati tri partnera za tri brenda jednog skladišta.
3. Potpisati odnos i potvrditi Hogarovu GLS konfiguraciju.
4. Instalirati Supplier u podržan WordPress/WooCommerce. Potvrditi stvarni izvor zalihe (Woo ili drugi sustav).
5. Jednokratno sigurno povezati Hub i Supplier ograničenim ključem. Bez dijeljenja glavnih admin lozinki ili GLS vjerodajnica.
6. Odabrati izvozive artikle i pravilno mapirati nabavnu cijenu. Javna cijena partnera nije automatski nabavna cijena Barberlanda.
7. Uvesti probne artikle kao skice, provjeriti varijacije/slike/šifre pa odobriti objavu.
8. Proći rezervaciju, otkaz, pripremu, naljepnicu, povrat i izvještaj na testnim podacima.
9. Uz zasebnu poslovnu autorizaciju napraviti pilot stvarnog prikupa, naplate i doznake.
10. Pustiti odobreni asortiman. Širiti ga na jeftinije artikle tek nakon stvarnog iskustva s volumenom i rutom; bez izmišljenog automatskog praga.

## Minimalni partnerov ekran

Potvrđeno: osnovna obrada ostaje u **standardnom WooCommerce popisu i detalju narudžbe**, s filterom/oznakom Barberland. Slike, nazivi, SKU, varijacije i standardni Woo podaci ostaju; Barberland dodaje radnu uputu i GLS blok. Skupni pregled ture/obračuna može biti dodatak, ali nije novi obavezni order ekran.

- Danas za pripremu: njegovi SKU-ovi, naziv, varijanta, količina, rok i jasan način predaje.
- Velika poruka: ŠALJE GLS KUPCU ili PREUZIMA BARBERLAND; nikad obje neusklađene upute.
- Spremno za predaju; naljepnica/ispis kada postoji; prijava nedostatka ili problema.
- Otvorene rezervacije i povrati koji zahtijevaju fizičku provjeru.
- Mjesečni iznos za isplatu, stavke i mogućnost prijave neslaganja.
- Status veze; većinu tehničkih grešaka obrađuje Barberland.

Ne tražiti od partnera da obračunava maržu, čita cijelu kupčevu košaricu ili ručno kreira drugu GLS pošiljku. Nema njihove fakture krajnjem kupcu za istu prodaju ako je potvrđen model Hogarove preprodaje. Njihovi B2B računi Hogaru i dalje postoje kroz dogovoreni računovodstveni tok.

## Interni piloti prije vanjskog partnera

Frisko koristi WooCommerce prema korisnikovoj potvrdi. Prije kontakta s njim POC uključuje Echosline i Nishman kao uobičajene operativne dobavljače s odvojenim ekranima/izvještajima. Vodstva: Echosline Zoran, Nishman Jan, Barberland Ivan/Jan. Ista pravna osoba ne znači isti upravljački saldo. [POC plan](../engineering/poc-plan.md).

Partner dobiva automatski PDF i skupni A4 ispis od pozicije 1–4, bez popunjavanja GLS forme. Ponovni ispis nije nova pošiljka. Hogarov postojeći postupak je Janovo učitavanje Nishmanovih Woo narudžbi u Synesis, izrada Računa G i izvoz zalihe. Pri onboardingu drugih partnera njihove stvarne integracije treba zasebno pregledati; ne preslikavati Hogarov tok na sve.
