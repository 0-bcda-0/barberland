# Barberland

Barberland je planirana WordPress/WooCommerce trgovina frizerskim i barber proizvodima više dobavljača. Ovaj repozitorij čuva poslovne dogovore i tehničku specifikaciju. **Dodaci još nisu implementirani, instalirani ni testirani na trgovinama.**

Ažurirano: **8. prosinca 2026.**, Europe/Zagreb.

## Pregled u dvije minute

- Hogar vodi Nishman i Echosline te ima GLS ugovor. Korisnik navodi da Hogar sklapa i ugovore s partnerima za Barberland.
- Barberland ima zasebno vodstvo i treba odvojen poslovni obračun. To samo po sebi ne stvara drugu pravnu osobu.
- Preporučeni, još pravno/računovodstveno nepotvrđeni model: **Hogar prodaje kupcu pod brendom Barberland; vanjski partner prodaje robu Hogaru i obavlja pripremu paketa.**
- Cilj logistike: GLS preko Hogarova ugovora preuzima paket kod partnera; sav novac od pouzeća dolazi Hogaru. **Ovu kombinaciju mora potvrditi GLS za konkretni ugovor.**
- Početno postoji samo pouzeće. Nema kupona ni sniženja. Kartice su buduće proširenje, ne dio prve verzije.
- Početno se odabiru proizvodi koji su održivi za izravno slanje; jeftiniji artikli dodaju se postupno s rastom prometa i mogućnosti preuzimanja.
- Uvoz proizvoda uključuje slike/opise. Poslije se automatski usklađuje zaliha i tehnički nabavni podaci, bez prepisivanja Barberlandovih opisa, slika i prodajnih cijena.
- Interni standard dostave je **7 EUR po izlaznom paketu**, promjenjiv u postavkama. Partner ne prepisuje stvarni trošak svakog paketa.
- Neuspjela dostava vraća paket na dogovorenu adresu pošiljatelja; troškove snosi Barberland. Kod djelomično preuzetih narudžbi već isporučeni dio ostaje evidentiran.
- Potrebna su dva dodatka: **Barberland Hub** na Barberlandu i **Barberland Supplier** kod WooCommerce partnera.

## Pravilo slanja

| Situacija | Način isporuke |
| --- | --- |
| Sve s jednog mjesta otpreme | Partner šalje izravno |
| Više mjesta, dovoljan ostatak nakon svih dostava | Svaki partner šalje svoj dio |
| Više mjesta, premalen ostatak za zasebne pakete | Objedinjeno preko Barberlanda, ako ruta i ekonomika to dopuštaju |

Rok i podjela pouzeća moraju biti prikazani **prije potvrde kupnje**. Nema korisničkog procesa „možda ćemo prodati / potrebna provjera”. Tehničke iznimke i dalje se moraju nadzirati interno. Neisplativost se ne prikazuje kao izmišljeni nedostatak zalihe.

## Gdje početi

| Želim saznati | Dokument |
| --- | --- |
| Što je dogovoreno i što se promijenilo | [Dnevnik odluka](docs/project/decisions.md) |
| Preprodaja, provizija i odnos Hogar–Barberland | [Poslovni i pravni model](docs/business/legal-model.md) |
| Kako odvojiti vodstvo i rezultat unutar Hogara | [Upravljanje Barberlandom](docs/business/hogar-governance.md) |
| Kako se računaju novac, dostava i isplate | [Financijski model](docs/business/settlements.md) |
| Što partner potpisuje i radi | [Suradnja s dobavljačima](docs/operations/supplier-onboarding.md) |
| Kako radi GLS i objedinjavanje | [Logistika](docs/operations/logistics.md) |
| Što vidi kupac | [Kupnja i obavijesti](docs/operations/customer-experience.md) |
| Kako se uvoze proizvodi i čuva zajednička zaliha | [Katalog i zalihe](docs/specifications/catalog-inventory.md) |
| Što radi glavni dodatak | [Barberland Hub](docs/specifications/hub-plugin.md) |
| Što radi partnerov dodatak | [Barberland Supplier](docs/specifications/supplier-plugin.md) |
| Kako dodaci komuniciraju | [API i protokol](docs/specifications/integration-protocol.md) |
| Podaci, stanja i tehnički rubovi | [Arhitektura](docs/engineering/architecture.md) |
| Kada se smatra da sustav radi | [Scenariji prihvata](docs/engineering/acceptance.md) |
| Što još treba potvrditi i kojim redom razvijati | [Otvorena pitanja i razvoj](docs/project/roadmap.md) |
| Izvori vanjskih činjenica | [Izvori](docs/project/sources.md) |

Za novi AI: pročitaj [AGENTS.md](AGENTS.md), zatim odluke, otvorena pitanja i relevantne specifikacije. Oznaka **predloženo** nije korisnikovo konačno odobrenje.

## Financijska ilustracija

Mašinica 100 EUR, dogovorena nabava 70 EUR, standard dostave 7 EUR: kupac uplati 100 EUR pouzećem Hogaru, Hogar duguje partneru 70 EUR, a Barberlandovom obračunu ostaje 23 EUR prije ostalih troškova. To nije neto dobit ni izračun PDV-a. Ako fizički paket pripremi Frisko, time se ne mijenja pravni prodavatelj ili primatelj naplate.

## Stanje projekta

Ovo je dokumentirana osnova za dogovor i razvoj, ne produkcijski dodatak ili konačni ugovor. Nisu kontaktirani GLS/dobavljači, nisu premješteni proizvodi, nisu poslane narudžbe i nisu napravljene isplate. Repozitorij je javan: bez vjerodajnica, osobnih podataka kupaca i stvarnih bankovnih podataka.
