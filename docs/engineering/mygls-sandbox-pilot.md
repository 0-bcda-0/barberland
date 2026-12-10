# MyGLS sandbox i priprema Nishman pilota

Jan je 10.12.2026. potvrdio da GLS pod Hogarovim ugovorom može preuzimati pakete s različitih adresa i uplaćivati pouzeće Hogaru. To služi kao potvrda poslovnog toka. Konkretni API pristup, povratna adresa i mogućnost povezivanja doznake prema COD referenci provjeravaju se zasebno.

## Prvi test na postojećem MyGLS računu

Jan koristi postojeći Hogarov račun i trenutno nema sandbox račun. Odobrio je izradu jedne probne adresnice koju može povući u portalu. Za prvi prolaz koristi [MyGLS prijavu](https://mygls.hr/Account/Login) i Janovu odobrenu adresu primatelja. Jan može osobno uspostaviti prijavu u pregledniku. Vjerodajnice, adresu, broj ugovora i stvarni PDF zadrži izvan repozitorija.

1. Na odabranom Hogarovu klijentskom ID-u provjeri **Nova adresnica**. U trenutnom sučelju prije potvrde provjeri da radnja stvara adresnicu bez zasebnog zahtjeva za prikup i bez slanja kupcu. Kartica **Preuzimanje&prijevoz – Preuzimanje&povrat** služi za nalog prikupa. Ako su koraci na računu spojeni, stani na pregledu.
2. Koristi jednu adresnicu, jednu Janovu odobrenu adresu primatelja i jedinstvenu referencu `BLTEST-…`. Za početni test ispisa zadrži zadanu Hogarovu adresu pošiljatelja, prazno ili nulto pouzeće i isključene usluge obavijesti. Probni paket se ne predaje kuriru.
3. Provjeri A4 položaje i ponovni ispis **iste** adresnice, s istim brojem paketa. Zabilježi što je dostupno za pretraživanje i ponovni ispis u **Informacijama o paketu**. Nakon provjere Jan može obrisati probnu adresnicu i potvrditi uklanjanje na istom računu. Ako potvrda stvaranja izostane, prvo traži postojeću referencu.
4. Adresa izvan redovitog prikupa, pouzdan API pristup i izvještaj o stvarnoj doznaci zasebne su provjere. Za API prvo provjeri ovlasti i čitanje točno odabrane naljepnice. Sandbox CLI ostaje na testnoj domeni. [MyGLS upute, poglavlja 3 i 5](https://gls-group.com/HR/media/downloads/MyGLS_HR_kratke_upute.pdf)

### Rezultat spremanja adresnice 10.12.2026.

Na odobrenom produkcijskom MyGLS računu jedna je probna adresnica spremljena kroz **Nova adresnica → Spremi i završi**. Portal ju je prikazao u **Listi adresnica za ispis** s očekivanom referencom, količinom jedan i iznosom pouzeća 0,00 €. Faza je obuhvatila spremanje adresnice. Ispis, fizički prikup, otprema, doznaka i povlačenje zasebne su faze. Sljedeća provjera koristi isti redak za A4 položaj i ponovni ispis. Produkcijski GLS brojevi, adrese i PDF ostaju u privatnom portalu.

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

Jan pokreće izvoz zaliha ručno, svakih nekoliko dana. Za početnu provjeru odabran je jedan Nishmanov SKU i prijavljeno usklađeno stanje na obje strane. Na sljedećem redovnom izvozu dovoljno je zabilježiti **Synesis prije → Woo prije → Woo poslije**, uz vrijeme izvoza i oznaku je li u međuvremenu bilo Woo prodaje. Ako su stanja jednaka prije izvoza, taj prolaz potvrđuje početno stanje, a pokus o prepisivanju ostaje otvoren. Prodaja izvan Nishmanova webshopa koja je evidentirana u Synesisu daje drugi slučaj: primjerice 7 → 8 → 7 potvrđuje da Woo preuzima nižu Synesis količinu. Za provjeru može li sinkronizacija vratiti već prodani komad treba utvrditi i kada webshop prodaja ulazi u Synesis, odnosno analizirati zapis u kojem je Woo prije izvoza imao nižu količinu od Synesisa.

Primjer rizika je da oba sustava počnu s 8, Woo prodajom padne na 7, a Synesis još prikazuje 8. Ako izvoz upiše stari broj, ponovno se vidi 8. Ručno smanjenje Synesis količine pokazalo bi smjer prijenosa. Za dokaz ponašanja uz stvarnu prodaju prikupi redovne zapise ili provjeri kod izvoza. Stari upis namjerno reproduciramo u lokalnom paru. Zaliha produkcije mijenja se redovnim procesom poslovanja.

## Opseg izdanja

MyGLS pilot je ručno pokrenut alat uz postojeći lokalni Woo POC. WordPress checkout i Action Scheduler i dalje vode lokalnu GLS simulaciju. Pravi PDF na partnerskom ekranu, automatski pickup, usporedba doznaka i razvoj produkcijskog Supplier adaptera sljedeći su koraci nakon provjera. [Lokalne provjere zahtjeva, odgovora i oporavka](../../reports/poc-0.6.0.json)
