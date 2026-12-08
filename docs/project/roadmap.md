# Otvorena pitanja, rizici i redoslijed razvoja

## Što je sada napravljeno

Dokumentirani su zahtjevi, promjene kroz raspravu, dva dodatka, protokol, logistički i novčani tokovi. Nema implementacije, instalacije, premještanja kataloga, ugovora ili pilot-pošiljke. Pravna/GLS pretpostavka nije tehnička potvrda.

## Odluke prije zaključivanja specifikacije za produkciju

| ID | Pitanje | Vlasnik odluke | Zašto je važno |
| --- | --- | --- | --- |
| O01 | Konačno preprodaja ili drugi pravni odnos? | Korisnik/Hogar i pravni/računovodstveni savjetnik | Prodavatelj, računi, odgovornost i naplata |
| O02 | Barberland poslovna cjelina Hogara ili stvarno novo društvo? | Vlasništvo/vodstvo | Za sada je samo Hogar naveden kao ugovorna stranka |
| O03 | GLS potvrda centralnog modela | Hogar i GLS | Drugi prikup + Hogarov COD + povratna adresa |
| O04 | Potvrđeni nabavni cjenik i PDV osnovice | Hogar i svaki partner | 30 % nije ugovor za sve artikle |
| O05 | Je li 7 bruto ili neto i standard povrata? | Hogar/financije | Usporediva ekonomika i trošak nepreuzimanja |
| O06 | Minimalni doprinos nakon svih poznatih troškova | Vodstvo Barberlanda | Vrijednost nije odabrana |
| O07 | Radna kupčeva dostava 5 / besplatno iznad 40, točna granica i područja | Vodstvo | Jednoznačan checkout |
| O08 | Raspored/ruta, cutoff, priprema, handling trošak | Operativa i partneri | Nema automatskog obećanja „svaka dva dana” bez kalendara |
| O09 | Kombinacija izvan-ZG izravnog artikla i ZG artikala za objedinjavanje | Operativa/razvoj | Odabrati hibrid ili ograničenu ponudu prije checkouta |
| O10 | Trenutak nastanka nabave, dospijeće, obračunski dan i povrati | Ugovorne strane/knjigovodstvo | Ne poistovjetiti naplaćeno s dospjelom obvezom |
| O11 | Izvor količine i cijene kod Friska/Nishmana/Echoslinea | Partner i razvoj | Woo može biti samo prikaz ERP-a; bundle posebnosti |
| O12 | Dostupnost centralnog COD izvještaja/API-ja | GLS/Hogar/razvoj | Delivery tracking nije bankovni dokaz |
| O13 | Računi/eRačuni/fiskalni sustav i pristup brendovima | Hogar/knjigovodstvo | Bez dvostruke prodaje ili pravila „račun je izvještaj” |
| O14 | Koje WP/Woo/PHP verzije i checkout prvi pilot podržava | Razvoj | Testabilan opseg kompatibilnosti |
| O15 | Dobavljačeva naknada za pakiranje i konačni povrati | Komercijala | Nije dogovoreno i ne smije se izmisliti |

Ovo nisu nova pitanja za potvrdu prije samog zapisivanja dokumentacije. Dokumentacija je autorizirana; otvorene točke čuvaju se da ih razvoj ne pretvori u pretpostavljene ugovore.

## Rizici i odgovori

| Rizik | Dogovoreni ili predloženi odgovor |
| --- | --- |
| Previše paketa za malu maržu | Selektivan katalog, pravilo tri načina, standard 7, rast asortimana tek uz održivu logistiku |
| Slaba gustoća narudžbi za turu | Ne uključivati jeftin asortiman samo zbog širine kataloga; pratiti stvarne brojke |
| Brži/jeftiniji izravni partner | Za jednopartnerske prodaje izravna otprema; kod više partnera vrijednost zajedničke ponude nije zajamčena |
| Zastarjela zaliha | Autoritativni fond, atomska rezervacija, revizije, snapshot i svježina |
| Dio narudžbe nedostaje | Koordinacija prije dispeča, oslobađanje rezerve, istinita obrada iznimke |
| Nepreuzimanje | Trošak Barberlanda; ugovoriti odobrenje nabave i povratni trošak |
| Povrat nakon isplate | Korekcija uz original i rezerva likvidnosti |
| Partner nema vremena za dodatak | Jedan pripremni ekran, automatski prihvat, centralne naljepnice i obračun |
| Hogarovi brendovi se financijski miješaju | Business-unit reference, interni transferi, ovlasti i bankovno uparivanje |
| Prekid servera/dvostruki COD | Outbox/inbox, idempotency, oporavak vanjskog ishoda i alarm |
| Zajednički GLS račun dopušta prijeboj drugih dugova/odbitke | Potvrditi ugovor i odvojiti bruto naplatu, odbitke i kanal; pravna odvojenost nije postignuta internom oznakom |
| Dobavljač povuče suradnju | Zaustaviti novu prodaju, dovršiti postojeće obveze i završni obračun |

## Predložene faze

### Faza 0 — poslovna potvrda

Konačni pravni model, GLS konfiguracija, cjenik, rokovi i povrati. Partneri potpisuju svoje uvjete tek nakon pripreme konkretnih dokumenata; ovaj repo nije zamjena.

### Faza 1 — katalog i zajednička zaliha

Prototip obje strane, testni simple/variable uvoz, mapiranje nabave, čuvanje Barberlandovih opisa, provjera stvarnog fonda i rezervacije. Nishman kao prvi tehnički kandidat, bez pretpostavke da su njegovi custom bundleovi standardni proizvodi.

### Faza 2 — izravne COD pošiljke

Jedan vanjski partner s odabranim mašinicama, centralni Hogar GLS adapter, naljepnica, prikup, povratna adresa, točna naplata i doznaka. Računovodstvena provjera. Bez promocija/kartica.

### Faza 3 — više paketa

Planer doprinosa, više izravnih mjesta, podijeljeni COD, kupčeve obavijesti, djelomična isporuka i povrat. Odvojeno praćenje svake naplate.

### Faza 4 — ture i jeftiniji artikli

Priprema skupnih naloga i kalendara, primopredaja, pakiranje kod Hogara, mjerena ekonomika rute. Tek tada proširenje odobrenog jeftinijeg asortimana.

### Faza 5 — obračuni i otvrdnjavanje

Financijsku evidenciju uvesti od prve transakcije; ova faza dovršava mjesečni UI/izvoz, korekcije, audit, nadzor i proceduru isplate. Ne odgađati osnovni novčani model do kraja.

### Kasnije, samo po zahtjevu

Kartice uz isti model naplate, drugi dostavljači, drugi ERP sustavi, sekundarni model naplate partneru, složen hibrid/rutiranje, eventualna nova pravna osoba i automatizirano bankovno izvršavanje. Nema implicitnog proširenja ovlasti.

## Kako mjeriti pilot

Broj narudžbi i paketa po lokaciji, doprinos nakon standarda, stvarni agregirani GLS trošak i razlika prema standardu, vrijeme pripreme, ispunjenje obećanog roka, nepreuzimanja, povrati, obrtaj/ostatak robe nakon povrata, vrijeme operatera i dobavljača, kašnjenje doznaka i neslaganja obračuna. Tek stvarni podaci opravdavaju širenje ponude.
