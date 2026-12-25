# Barberland Hub — specifikacija

**Produkcijska specifikacija. Postoji [lokalni POC 0.2.0](../engineering/poc-transport.md), čiji opseg ne pokriva sve zahtjeve ispod.**

Status: produkcijski naziv i dizajn; lokalni podskup je implementiran. Instalira se na barberland.hr. U nastavku MUST znači zahtjev buduće izvedbe, ne tvrdnju da funkcija postoji.

## Moduli i odgovornosti

| Modul | Odgovornost |
| --- | --- |
| Partneri | Pravna osoba, izvorne stranice, lokacije, ključevi, ugovor i ovlaštenja |
| Katalog | Uvoz, odobravanje, mapiranje, nabavne cijene i uvjeti kupivosti |
| Zaliha | Prikaz, svježina, rezervacije i usklađivanje izvora |
| Planer isporuke | Pravilo tri načina, ekonomika, raspored i rok |
| Orkestracija narudžbe | Snapshot plana, koordinacija rezervacija i partnerovi nalozi |
| GLS adapter | Centralne naljepnice, prikupi, praćenje i reference |
| Pouzeće | Podjela naplate i uparivanje doznaka |
| Obračuni | Vanjske obveze, interni transferi, korekcije i izvještaji |
| Operativa | Ture, priprema, predaja, povrati i interni alarmi |

## Konfiguracija

Za provjeru HTTPS veze Barberland je Hub, a Nishman staging testni Supplier nakon potvrde izolacije. [Opseg i prethodne provjere](../project/decisions.md#odobreni-staging-za-pripremu-izdanja-100)

- legal_entity: Hogarovi potvrđeni registrirani podaci; business_unit BARBERLAND; currency EUR; timezone Europe/Zagreb.
- outbound_shipping_standard: početno 700 centi; eksplicitna porezna osnovica; verzija i datum primjene.
- minimum_contribution: predložen POC prag max(500 centi, 8 % robe), čeka potvrdu; vidi [projekciju](../business/contribution-proposal.md).
- customer_shipping_policy: potvrđeno 700 centi ukupno, besplatno kada roba prelazi 4000; na točno 4000 POC doslovno naplaćuje 700 uz označenu pretpostavku. Dostava ne ulazi u robni prag.
- pickup_schedule: GLS pon–pet 11:00–15:00 prema korisniku; priprema/cutoff i ture zasebno po partneru. Dolazak narudžbe unutar prozora ne jamči istodnevni prikup.
- pickup_cost_standard, handling_cost_standard i return_cost_policy: odabrati prije izračuna stvarne održivosti objedinjavanja.
- supplier: direct_enabled, consolidation_enabled, lokacije i rokovi, cjenik, izvor zalihe, internal_same_entity, profit_center_id, settlement_terms. Nishman/Echosline zasebni operativni supplier_id-jevi unatoč istom Hogaru.
- gls_account: čuva se samo centralno i ne šalje Supplieru. Nikad u git ili obični izvoz postavki.
- feature_flags: COD uključen; kartični gateway i promocije izvan MVP-a; supplier_collects adapter isključen dok nije ugovoren.

## Planiranje na checkoutu

1. Provjeri postoje li odobrene ponude, važeće nabavne vrijednosti i dovoljno svježa dostupnost.
2. Grupiraj po stvarnom mjestu otpreme i izvedivoj konfiguraciji paketa, ne slijepo po brendu.
3. Izračunaj ukupni prihod, nabavu i standardni doprinos opcija na istoj osnovici.
4. Primijeni jedno mjesto → direct; više mjesta uz dovoljno doprinosa → multi_direct; inače dostupna/održiva consolidation.
   Za mješovitu izvedivost podrži potvrđeni hybrid: izravni dio ide prvi, ostatak kroz turu, uz cijenu svih paketa i vlastite datume. Ne čeka se nepotrebno da stigne najsporiji dio nakon što su rezervacije svih dijelova potvrđene.
5. Ako za kombinaciju nema izvedivog plana, ponudi istinitu korekciju košarice prije potvrde. Ne prihvati kupnju kao „možda”.
6. Izračunaj datume, jednu ukupnu kupčevu dostavu, broj paketa i COD raspodjelu.
7. Sačuvaj plan_version/hash ponude. Pri završnoj potvrdi ponovno provjeri uvjete; bitna promjena zahtijeva osvježenu kupčevu potvrdu, bez tihe promjene ukupnog iznosa/roka.

Klasični checkout i Checkout Blocks ne smiju imati različitu poslovnu logiku. Odabir početno podržanog checkouta i verzija mora se zabilježiti u pilotu. Blokiranje kupnje valja provesti serverski, ne samo JS porukom.

## Orkestracija

Kupčeva Woo narudžba je jedina primarna prodajna narudžba. Radni partnerovi nalozi i rezervacije nisu nova maloprodaja kupcu. Nakon potvrđenih rezervacija svih partnera šalje se commit svakome; ako se dogodi djelomični commit, blokira se dispeč i obnavlja koordinacija. Predloženi protokol mora imati lease/durable odluku, kako pogubljen zahtjev ne bi proizveo nevidljivu rezervaciju.

Narudžba sadrži snapshot prodajnih i nabavnih cijena, partnera/lokacija, pravnog modela, isporuke, standarda 7, obećanih datuma, COD iznosa i evidencije izvornog prihvata. Kasnija izmjena postavki ne smije prepisati taj snapshot.

## GLS i minimalni partnerov rad

Nakon potvrđenog plana Hub automatski priprema pošiljku/naljepnicu za izravni dio; partneru PDF postaje dostupan u standardnom Woo detalju. Zakazivanje prikupa može čekati spremnost i potvrđeni termin. PDF/ispis, naljepnica i fizički prikup odvojena su stanja. A4 pozicija 1–4/skupni ispis ne stvaraju nove pakete. Usporedba službenog GLS dodatka i centralnog adaptera dio je [GLS POC-a](../operations/gls-labels-tracking.md).

Svaki potvrđeni paket dobiva trajnu GLS referencu klijenta `BL-<Woo ID>-<redni broj>` do 20 znakova. Supervisor može povezati GLS broj i uvesti statuse iz SearchExport datoteke bez otvaranja svakog paketa u GLS-u. Uvoz koristi točnu referencu postojećeg paketa i uspoređuje planirane cente. Detalji su u [CSV postupku](../operations/gls-labels-tracking.md#pregled-mygls-searchexport-csv-a).

Kod timeouta prije ponovnog kreiranja provjeriti postojeću pošiljku prema referenci; ako GLS nema podršku pouzdanom pronalasku, označiti internu transportnu iznimku umjesto automatskog stvaranja još jednog COD-a. Ispis već postojeće naljepnice nije novo slanje.

Za zajedničku turu Hub generira skupni popis po partneru i popis pakiranja po kupcu. Preuzimanje i završno slanje imaju odvojene reference.

## Financije i prikazi

Odvojeni statusi naloga, paketa, naplate i obračuna. GLS status delivered ne zatvara bankovnu naplatu. Omogućiti centralni uvoz/adapter izvještaja COD doznaka; ako API nije dostupan, kontrolirani centralni CSV uvoz je prihvatljiv prijedlog, bez dobavljačeva ručnog rada.

Logistički statusi dohvaćaju se automatskim centralnim pozadinskim poslom, početno predložen interval 30 minuta uz limite/backoff. Ne postoji obveza čovjeka da otvara GLS tracking svakog paketa. Stanje cijele narudžbe agregira se iz svih aktivnih paketa, uključujući hybrid.

Mjesečni obračun iz [financijskog modela](../business/settlements.md) prikazuje obvezu i predloženu isplatu, ne automatski nalog banci. Isti Hogarovi brendovi prikazuju interne rezultate, ne vanjska plaćanja. Pristup managementu Barberlanda ograničen je na njegov kanal.

Dodati management-share modul za Ivana/Jana 50/50: procijenjeno, odobreno raspoloživo i isplaćeno odvojeno; osnovica se prikazuje. Nishman provizija za ovu prodaju je 0, odvojeno od Janova udjela Barberlanda. Synesis već može učitati Nishmanovu Woo narudžbu na Janov zahtjev i iz nje nastaje Račun G. Za Barberland treba potvrditi kupčev zapis koji Synesis preuzima te osigurati da dobavljački nalog s internim iznosima ne stvara drugi račun kupcu.

## Kupčeve izmjene

Predvidjeti cijeli i djelomični otkaz do sigurne fizičke predaje, za vlasnika/gosta s autorizacijom. Revidirati rezervacije, naloge, naljepnice, COD i ukupnu dostavu uz jasnu novu kupčevu potvrdu. Detalji [otkazivanja](../operations/cancellations.md). Već poslani/plaćeni dio ne prepisuje se.

## Administracija

Stranice: pregled zdravlja veza; partneri; kandidati kataloga; kupčeve narudžbe s podnalozima; paketi i GLS; ture; pouzeća/doznake; obračuni; povrati; audit i red neuspjelih poslova.

Važne akcije: sigurno ponovno poslati događaj; povući snapshot; obnoviti vezu; prijaviti stvarni manjak; promijeniti još neposlani plan uz audit i po potrebi novu kupčevu suglasnost; odobriti obračun; evidentirati uplatu; dodati korekciju. Nema gumba koji prepiše potvrđenu naplatu bez traga.

## Izvan prve izvedbe

Kartice, promocije, bankovno automatsko izvršavanje isplata, vlastita fiskalizacija, puni ERP konektori, podrška za svaki custom bundle i složena optimizacija ruta nisu implicitni MVP. Arhitektura ostavlja sučelja za proširenje.

## Precizirana zarada, podjela i osobna korekcija

Za Nishman predvidjeti verzionirano `margin_rule=wsd_standard_reference`: referentno C=(S-S/1,4)+0,20×S/1,4=3S/7. S je odabrana prodajna osnovica robe bez dostave; predloženo stvarna Barberland vrijednost, ne transferni lokalni nalog. Potvrditi poreznu osnovicu/instaliranu formulu. Za Echosline zasebno cjenovno pravilo. Pravilo izračuna ne pretvara lokalni Nishman Barberland bucket iz 0 u Standard proviziju.

Management prikaz mora odvojiti robnu razliku, prihod dostave, zajedničke troškove, osnovicu za podjelu, Ivanovih/Janovih 50 %, Janovu zasebnu naknadu Hogaru i njegov preostali saldo. Naknada sadrži razdoblje, iznos, korisnika `jan`, primatelja/osnovu, odobrenje i status; nije automatska bankovna isplata ili vanjski račun Hogara samome sebi. Naknada ne ulazi ponovno u zajedničke troškove. Ako nema definiranog iznosa, prikazati da nije dogovoren, ne izmišljati naknadu.
