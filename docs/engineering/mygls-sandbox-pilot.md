# MyGLS sandbox i priprema Nishman pilota

Jan je 10.12.2026. potvrdio da GLS pod Hogarovim ugovorom može preuzimati pakete s različitih adresa i uplaćivati pouzeće Hogaru. To služi kao potvrda poslovnog toka. Konkretni API pristup, povratna adresa i mogućnost povezivanja doznake prema COD referenci provjeravaju se zasebno.

## Prvi test na postojećem MyGLS računu

Jan koristi postojeći Hogarov račun i trenutno nema sandbox račun. Odobrio je izradu jedne probne adresnice koju može povući u portalu. Za prvi prolaz koristi [MyGLS prijavu](https://mygls.hr/Account/Login) i Janovu odobrenu adresu primatelja. Jan može osobno uspostaviti prijavu u pregledniku. Vjerodajnice, adresu, broj ugovora i stvarni PDF zadrži izvan repozitorija.

1. Na odabranom Hogarovu klijentskom ID-u provjeri **Nova adresnica**. U trenutnom sučelju prije potvrde provjeri da radnja stvara adresnicu bez zasebnog zahtjeva za prikup i bez slanja kupcu. Kartica **Preuzimanje&prijevoz – Preuzimanje&povrat** služi za nalog prikupa. Ako su koraci na računu spojeni, stani na pregledu.
2. Koristi jednu adresnicu, jednu Janovu odobrenu adresu primatelja i jedinstvenu referencu `BLTEST-…`. Za početni test ispisa zadrži zadanu Hogarovu adresu pošiljatelja, prazno ili nulto pouzeće i isključene usluge obavijesti. Probni paket se ne predaje kuriru.
3. Provjeri A4 položaj i spremi izvorni PDF uz broj paketa. Za ponovno tiskanje istog broja koristi postojeći PDF. MyGLS portal vraća stavku u red s novim internim ID-jem kada se klikne **Ponoviti ispis**, a prema GLS uputama ispis iz tog reda daje novi broj paketa. Nakon provjere Jan može obrisati pojedinačne probne zapise na istom računu. Ako potvrda stvaranja izostane, prvo traži postojeću referencu.
4. Adresa izvan redovitog prikupa, pouzdan API pristup i izvještaj o stvarnoj doznaci zasebne su provjere. Za API prvo provjeri ovlasti i čitanje točno odabrane naljepnice. Sandbox CLI ostaje na testnoj domeni. [MyGLS upute, poglavlja 3 i 5](https://gls-group.com/HR/media/downloads/MyGLS_HR_kratke_upute.pdf)

### Rezultat spremanja adresnice 10.12.2026.

Na odobrenom produkcijskom MyGLS računu jedna je probna adresnica spremljena kroz **Nova adresnica → Spremi i završi**. Portal ju je prikazao u **Listi adresnica za ispis** s očekivanom referencom, količinom jedan i iznosom pouzeća 0,00 €. Zatim je odabrana A4 pozicija 4. Portal je prihvatio zahtjev i dodijelio prvi broj paketa. Detalji prikazuju status **Prije dostave** i događaj **Podaci poslani**. Tako se vidi razlika između slanja elektroničkih podataka i fizičkog preuzimanja. PDF pregled ostao je prazan, a izravno otvaranje dokumenta vratilo je HTTP 404. Sam položaj na generiranoj stranici nije potvrđen.

Klik **Ponoviti ispis** s originalne pošiljke vratio je istu referencu u listu za ispis pod novim internim ID-jem. Drugi redak ostavljen je neispisan. GLS vodič u poglavlju 5.7 navodi da ovaj portalni tijek dodjeljuje novi broj paketa. Za automatizaciju koja čuva identitet treba sačuvati originalni PDF ili provjeriti API ispis na postojećem ParcelId-u. [MyGLS upute, poglavlje 5.7](https://gls-group.com/HR/media/downloads/MyGLS_HR_kratke_upute.pdf#page=18)

Produkcijski GLS brojevi, adrese i PDF ostaju u privatnom portalu.

## Pripremljeni alternativni sandbox test

Za prvi poziv potrebni su **MyGLS testni API korisnik i pripadajući testni ClientNumber**. Tajne se učitavaju iz `BL_MYGLS_TEST_USER` i `BL_MYGLS_TEST_PASSWORD` u privatnom izvršnom okruženju. Broj je u `BL_MYGLS_TEST_CLIENT`. Unos osigurava vlasnik računa ili sustav za tajne. Za adresu i datum koristi sintetički testni slučaj koji GLS prepoznaje. Pravila vrijede za testni račun. Produkcijski GLS korisnik i broj mogu biti drugačiji.

Skript prihvaća samo `https://api.test.mygls.hr`. Poziv je izričit CLI korak. To ga drži odvojeno od Woo narudžbe, javne blagajne i najave fizičkog prikupa. Knjigovodstvo u sandboxu može provjeriti oblik reference. Prvi stvarni primjer GLS COD izvještaja treba za provjeru poveznice s bankovnom doznakom. Dovoljan je anonimizirani red s nazivima stupaca. [MyGLS referenca, osobito str. 8–10, 17–21, 27–28 i 31–32](https://api.mygls.hr/docs/MyGLS_API.pdf)

```sh
php tools/mygls-sandbox.php prepare "$PILOT_DIR" BLTEST-ABC123 "$PILOT_DIR/parcel.json"
php tools/mygls-sandbox.php status "$PILOT_DIR" BLTEST-ABC123
php tools/mygls-sandbox.php pdf "$PILOT_DIR" BLTEST-ABC123 4
php tools/mygls-sandbox.php pdf "$PILOT_DIR" BLTEST-ABC123 2
php tools/mygls-sandbox.php tracking "$PILOT_DIR" BLTEST-ABC123
php tools/mygls-sandbox.php withdraw "$PILOT_DIR" BLTEST-ABC123
```

Stvori novu privatnu mapu `PILOT_DIR` izvan repozitorija s dozvolama 0700. Prilagodi [primjer zahtjeva](../../examples/mygls-sandbox-parcel.json) s prepoznatljivim testnim adresama i odabranim radnim danom. Navedeni JSON i preuzeti PDF ostaju privatni. Preuzmi PDF na dva različita položaja i usporedi isti ParcelId i broj. Za drugu adresu prikupa koristi novu probnu referencu i isti testni ClientNumber. Nakon provjere povuci oba testna paketa. Ako testni tracking još nema događaja, u izvještaj zabilježi odgovor i stanje u portalu.

Priprema zapisuje referencu prije MyGLS poziva. Ponovljena priprema s istim sadržajem koristi postojeći ParcelId. Ako je odgovor nejasan, status ostaje `prepare_pending`. U tom slučaju traži istu referencu u testnom portalu ili potvrdu od GLS-a prije ponovne pripreme. Prazan rezultat pretrage tumači uz GLS-ovu potvrdu. Jedan paket vodi se u istoj privatnoj mapi kroz cijeli pokus. Potvrđeni `withdrawn` nastaje tek nakon što GLS vrati traženi ParcelId u popisu povučenih paketa. `withdrawal_pending` zadržava identitet za provjeru i sprječava daljnji ispis. Tracking prikazuje sirove događaje praćenja. Zaseban GLS COD izvještaj služi za uparivanje novca.

## Kada treba Nishman Woo produkcija

| Faza | Pristup i provjera |
| --- | --- |
| MyGLS sandbox | Samo MyGLS testni račun i izmišljeni paket. |
| Prvi Nishmanov uvid | Nakon lokalne reprodukcije rizika, paralelno s MyGLS testiranjem. Za izravni pristup treba Janovo zasebno odobrenje. Odabire se jedan običan, upravljani SKU. Trebaju njegovi Woo ID, stanje upravljanja zalihom, vrijeme posljednjeg Synesis upisa i čitanje dostupnosti oko sljedećeg upisa. Može početi snimkom zaslona ili izvozom koji dostavi Jan. |
| Prvi produkcijski test s Woo upisom | Zasebno odobrenje za odabrani SKU, planiran termin, odvojena testna narudžba, poznat postupak otkaza i provjera gdje se narudžba pojavljuje u izvještajima. Prije toga treba dokazati da Synesisov upis čuva aktivna zaduženja te da je podrijetlo **Barberland** pravilno izdvojeno od Nishmanove provizije. Za narudžbu koja će se i otpremiti prvo potvrdi MyGLS tok. |

Na zadnjem komadu vremenski razmak između Woo potvrde i sljedećeg Synesis izvoza važan je za prodaju. Woo rezervacija ima rok i koristi izvornu zalihu. Ako Synesis naknadno upiše staru apsolutnu količinu, može ponovno prikazati raspoloživ komad koji je Woo već prodao. Zabilježi oba izvora i trenutke upisa za isti SKU, uključujući djelovanje normalne Nishman kupnje i otkaza. Lokalni test `tools/test-local-mariadb.py --erp-replay` reproducira učinak takvog upisa na sintetičkom Woo artiklu. On služi kao provjera rizika, a način i raspored stvarnog Synesis upisa treba ustanoviti na odobrenom očitanju. [Pravilo pristupa](../../AGENTS.md) · [Katalog i zalihe](../specifications/catalog-inventory.md) · [Pravila provizije](../specifications/nishman-commission.md)

### Ručno pokrenut Synesis izvoz

Jan je potvrdio da je Synesis autoritet za fizičku zalihu i da Woo prihvaća njegovu poslanu količinu. Izvoz prema Nishmanu Jan pokreće ručno svakih nekoliko dana. Za potvrdu samog smjera prijenosa više nije potreban dodatni pokus na zalihi.

Jan je potvrdio tri koraka: u Synesisu učita Nishmanove Woo narudžbe, iz narudžbe napravi Račun G te sinkronizira novu Synesis količinu u Woo. Kod aktivnog upravljanja Woo količinom i standardnog statusa primjer je 8 na obje strane → Woo primi narudžbu i prikaže 7 → Račun G smanji skladišnu zalihu u Synesisu na 7 → sync postavi Woo na 7. Točan status koji na Nishmanu pokreće Woo umanjenje ovisi o njegovoj konfiguraciji. [Pupilla: WooCommerce i Synesis](https://www.pupilla.hr/pdf/eportal.pdf#page=9) · [Pupilla: Račun G](https://www.pupilla.hr/wp-content/themes/Synesis/details.php?id=InvoiceGF2) · [WooCommerce: upravljanje zalihom](https://github.com/woocommerce/woocommerce/blob/trunk/plugins/woocommerce/includes/wc-stock-functions.php)

Za Barberland ostaju dvije provjere. Prvo treba utvrditi koji zapis i status Synesis vidi u prozoru za učitavanje i koji kupčev zapis postaje jedan Račun G. Dobavljački podnalog s transfernim cijenama i djelomičnim iznosom ne koristi se kao kupčeva narudžba za račun. Zatim provjeri povezuje li Synesis račun s izvornim Woo brojem i je li uključena opcija koja pri spremanju računa postavlja Woo status na completed. Status fakturiranja i stvarna GLS otprema ostaju odvojeni događaji. Za pilot treba uskladiti knjižena razduženja prije izvoza te osigurati da otvorene rezervacije ostanu važeće nakon synca. Lokalni pokus potvrđuje rizik ako se prije Računa G pošalje starija količina.

## Opseg izdanja

MyGLS pilot je ručno pokrenut alat uz postojeći lokalni Woo POC. WordPress checkout i Action Scheduler i dalje vode lokalnu GLS simulaciju. Pravi PDF na partnerskom ekranu, automatski pickup, usporedba doznaka i razvoj produkcijskog Supplier adaptera sljedeći su koraci nakon provjera. [Lokalne provjere zahtjeva, odgovora i oporavka](../../reports/poc-0.6.0.json)
