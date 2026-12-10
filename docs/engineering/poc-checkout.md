# Lokalna Woo zaliha i klasična blagajna

Za nastavak na MariaDB-u, oporavak i probne naljepnice vidi [POC 0.4.0](poc-mariadb-gls.md). Rezultati i ograničenja u ovom dokumentu odnose se na POC 0.3.0.

POC 0.3.0 radi na dvjema izdvojenim lokalnim kopijama Barberlanda. [Pravilo opsega](../../AGENTS.md) i dalje vrijedi za sve naredbe i provjere.

Dobavljač ima pet izmišljenih Woo artikala s uključenim upravljanjem zalihom i bez naručivanja izvan zalihe. Prodaja kroz njegovu klasičnu blagajnu i rezervacija s Barberlanda koriste iste Woo proizvode i Woo evidenciju rezervacija. Katalog šalje raspoloživu količinu nakon oduzimanja aktivnih rezervacija. Trajni dnevnik na dobavljaču čuva reference i stanje obrade. Količina artikla dolazi iz WooCommercea.

Rezervacija na dobavljaču stvara Woo nalog u statusu `pending` i drži stavke do pet minuta. Potvrda ponovno provjerava rezervaciju, smanjuje Woo zalihu i isti nalog pretvara u označeni radni nalog `bl-poc`. Otkaz koristi Woo oslobađanje rezervacije i standardni povrat količine iz stavki naloga. Hub preslikava dostupnost, a kupčev Woo nalog na Hubu ne smanjuje presliku.

Kupac na klasičnoj gostujućoj blagajni vidi rok i pouzeće za svaki paket. Hub pri predaji uspoređuje prikazani plan i ukupni iznos s Woo nalogom. Odvojeni lokalni radnik rezervira i potvrđuje stavke. Woo potvrda narudžbe prikazuje se nakon dobavljačevih potvrda. Ako cijela košarica ne može biti rezervirana, pokušaj se otkazuje, a kupac može vratiti se na blagajnu s košaricom. Stranica dostupnosti traži Woo ključ narudžbe i za registriranog kupca provjerava vlasništvo.

## Pokretanje

Iz privatnog WordPress paketa od 9. prosinca raspakirati mapu `site`. Aktualni kod iz ovog repozitorija priprema novi lokalni par. Potrebni su Node.js 22+ i Python 3.

```sh
npm ci
python3 tools/prepare-peers.py /putanja/do/kopije/site /putanja/do/novog-para
npm run peers -- /putanja/do/novog-para/local-peers.json
```

- Barberlandova probna trgovina [127.0.0.1:9447](http://127.0.0.1:9447/?bl_demo_shop=1)
- Dobavljačeva probna trgovina [127.0.0.1:9448](http://127.0.0.1:9448/?bl_demo_shop=1)

Za objedinjenu dostavu dodati vosak A i četku B. Pri uobičajenim postavkama probna blagajna prikazuje jedan paket, 41,00 € pouzećem i 4–5 radnih dana. Upiši izmišljene podatke i adresu u Hrvatskoj. Dobavljač u Woo administraciji vidi svoj radni nalog. Za otkaz testnog naloga koristi **Barberland POC → Veza s dobavljačem** na Hubu.

Demo radi samo preko loopbacka. Lokalni PHP i dalje blokira vanjski HTTP i mail, a oba servisa se gase s Ctrl+C. Odvojeni Node radnik obrađuje potpisane zahtjeve. Javne stranice demo trgovina dostupne su gostu, a administrativni pregled ima zasebnu lokalnu prijavu.

## Rezultat

Prošlo je 269 provjera. Dvadeset prolazi kroz obje stvarne gostujuće Woo blagajne, a 68 pokriva potpisani transport i četiri plana isporuke. Ostale provjere pokrivaju poslovnu jezgru i oba Woo spremišta narudžbi. Test potvrđuje da rezervacija Barberlanda štiti zadnji komad od kupnje kod dobavljača i da prodaja kod dobavljača sprečava obrnutu rezervaciju. [Izvještaj](../../reports/poc-0.3.0.json)

## Provjera i granice

`python3 tests/classic-checkout.py /putanja/do/novog-para/local-peers.json /privatna/mapa/izvjestaja` pokreće oba servisa i kroz obične Woo HTTP obrasce provjerava kupnju i rezervaciju zadnjeg komada u oba smjera. Pokrenuti na svježem paru jer test namjerno ostavlja jedan neovisni kupčev nalog na dobavljačevoj kopiji.

POC koristi klasičnu Woo blagajnu, jednostavne Woo artikle s upravljanom zalihom, jednu lokalnu dobavljačku instalaciju koja predstavlja tri skladišta i odvojene SQLite baze. Provjera prodaje zadnjeg komada koristi naizmjenične zahtjeve kroz lokalni runtime s jednim PHP radnikom po instalaciji. Produkcijska paralelnost na MariaDB-u zaslužuje zaseban test. Stanja `reserving` i `creating` nakon prekida Woo upisa traže kontroliranu provjeru prije nastavka. Lokalni test pokriva potpuno otkazivanje kroz koordinator. Produkcijski GLS, Checkout Blocks, stvarna ERP sinkronizacija, varijacije, djelomični povrati i slanje adresa dobavljačima ostaju zasebne faze.
