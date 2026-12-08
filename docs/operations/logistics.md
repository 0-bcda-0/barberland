# Logistika, izbor isporuke i GLS

## Polazni uvjeti

Primarni smjer je Hogarov GLS ugovor s prikupom kod vanjskog partnera i naplatom na Hogarov račun. Službene MyGLS upute opisuju prikup s druge adrese; službena API dokumentacija postoji. To ne potvrđuje cijenu, kombinaciju usluga ili ovlasti Hogarova ugovora. Vidi S04–S06 u [izvorima](../project/sources.md).

## Izravni tok

1. Barberland izračuna kupivost, doprinos, datum i raspodjelu paketa/naplate.
2. Partnerov dodatak automatski provjeri i rezervira njegove stavke. Ne tražiti redovnu ručnu potvrdu.
3. Kada svi dijelovi budu prihvaćeni, Hub pošalje obvezujuću radnu uputu. Prije toga nema neovisnog odlaska jednog partnera dok drugi nije osiguran.
4. Partner pripremi robu, klikne spremno i dobije/potvrdi naljepnicu. „Spremno” se može integrirati s njegovim postojećim pakiranjem; nije financijsko knjiženje.
5. Hub preko centralnog GLS adaptera kreira naljepnicu i traži prikup. Redoslijed kreiranja naljepnice/prikupa prilagoditi potvrđenom GLS toku.
6. GLS preuzme kod partnera i dostavi kupcu. Svaki paket ima svoj COD, referencu i povratnu adresu.
7. Hub dobije logistički status; financijsko zatvaranje čeka zasebnu potvrdu doznake.

Dobavljač ne dobiva glavne Hogarove GLS vjerodajnice. Centralni sustav šalje samo njegovu naljepnicu i nužne podatke.

## Objedinjeni tok

1. Svi potrebni partneri moraju imati stvarno dostupnu dogovorenu rutu ili dopremu. Izvan ZG ne pretpostaviti besplatnu dopremu.
2. Partner prima uputu PRIPREMITI ZA PREUZIMANJE, popis stavki po kupcu i skupni popis po turi. Nema pouzeća prema Hogaru za internu fazu preuzimanja.
3. Partner pripremi sve prihvaćene stavke za konkretnu turu; oznake ne moraju otkrivati nepotrebne kupčeve kontakte.
4. Hogar na preuzimanju provjeri količinu/stanje i označi primopredaju. Zaliha nije ponovno smanjena ako je već zadužena rezervacijom/nalogom.
5. Kod Hogara roba se spaja po kupčevoj narudžbi; ne čeka se neodređeno da se skupi dovoljno prometa.
6. Hogar šalje paket kupcu s jednim pouzećem; vodi trošak rute/pakiranja i završnog paketa.

Dva dana je zamišljena učestalost, ne odabrani kalendar. Odrediti dane, cutoff, pripremu i blagdane prije automatskog obećavanja datuma.

## Odluka na košarici

| Uvjet | Ishod |
| --- | --- |
| Jedno stvarno mjesto otpreme | Izravno, za artikle koji su odobreni za ponudu |
| Više mjesta i procijenjeni doprinos odvojenog slanja >= konfiguriran minimum | Odvojeno izravno |
| Više mjesta, doprinos nedovoljan, a objedinjavanje dostupno i održivo | Objedinjeno |
| Ni jedna ugovorena opcija ne odgovara | Ne nuditi neizvedivu kombinaciju kao kupivu; prikazati istinit razlog/opcije prije potvrde |

„Održivo” se ne računa samo iz cijene artikla: dodati kupčev prihod dostave, nabavu, broj paketa, standard 7, trošak preuzimanja i poznate naknade. Nijedan minimalni doprinos nije još odabran.

Mješoviti hibrid (jedan partner direktno, drugi kroz Hogar) nije obvezan MVP. Predloženi prvi model koristi cjelokupnu izravnu podjelu ili dostupno objedinjavanje. Ako izvan-ZG partner ne može u objedinjavanje, njegov dio mora biti samostalno održiv za izravno slanje; ne slati ga tiho na nedostupnu turu. Točnu kombinacijsku politiku odabrati u backlogu.

## Izračun očekivanog roka

Izravno: zadnji trenutak pripreme svih stavki paketa + sljedeći mogući GLS prikup + raspon tranzita. Objedinjeno: najsporija priprema svih partnera + prvi raspoloživi termin zajedničke ture nakon pripreme + obrada kod Hogara + sljedeći GLS prikup + tranzit.

Koristiti Europe/Zagreb, radne dane, cutoff i praznike. Petak poslije cutoffa nije isto što i ponedjeljak ujutro. Rok 4–5 dana iz razgovora nije jamstvo za svaki datum. Pokazati raspon datuma i sačuvati kupcu obećani raspon u narudžbi.

Ne obećavati brz rok pa ga nakon plaćanja samostalno produžiti radi ekonomike. Ako se nakon potvrde pojavi stvarni kvar, javiti kupcu i obraditi iznimku.

## Adrese i povrati

Za svaki paket pohraniti origin_address i return_address odvojeno od legal_sender. Kod izravne isporuke očekivana povratna adresa je partnerova; kod zajedničkog paketa Hogarova. GLS mora potvrditi kako se to izražava pod centralnim ugovorom. Ne oslanjati se na pretpostavku da prikup automatski određuje povrat.

Prvi neuspjeli pokušaj nije konačno nepreuzimanje. Tek konačni povrat/cancel tijek pokreće korekcije, a fizički primitak i stanje robe odobravaju ponovno puštanje u prodaju. Sve troškove običnog nepreuzimanja snosi Barberland; regres kod krivnje partnera zaseban je ugovorni slučaj.

## Što GLS mora potvrditi prije pilot-pošiljke

- Je li Hogarov customer/client broj dopušten za redovni prikup na partnerovim adresama, uključujući Frisko.
- Kako se kombiniraju druga adresa prikupa, COD i isplata na Hogarov ugovoreni račun.
- Može li se promet Barberlanda označiti odvojenim korisničkim brojem, podračunom ili referencama uz isti Hogar; to nije obećana opcija.
- Točna polja/adrese prikupa i povrata te naziv vidljiv kupcu.
- Način autorizacije prikupa, API operacije, dostupnost naljepnice i otkazivanja naljepnice/prikupa.
- Ako API timeouta nakon kreiranja pošiljke, kako je pouzdano pronaći bez nove naljepnice/naplate.
- Statusi, izvještaj COD doznaka, reference, odbici, zbirne uplate i izvještaji više Hogarovih kanala.
- Tarife, masa, COD naknada, područja, povrat, sadržaj paketa i eventualna ograničenja za tekućine/aerosole iz stvarnog kataloga.
- Kome GLS ispostavlja račun i kako se prate zahtjevi za štetu.

Nije autorizirano kontaktiranje GLS-a ovim dokumentiranjem. Popis je za Hogarov dogovor s njihovim predstavnikom.
