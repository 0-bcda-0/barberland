# Lokalni transportni POC 0.2.0

Povijesna snimka transporta. Aktualna Woo zaliha i gostujuća klasična blagajna opisane su u [POC-u 0.3.0](poc-checkout.md).

Datum: 10. prosinca 2026., Europe/Zagreb. Vrijedi [MASTER RULE](../../AGENTS.md): dvije instalacije su lokalne kopije Barberlanda, ne Nishman/Echosline ili druge stranice na hostingu.

## Stvarno izvedeno

- Zasebne WordPress/Woo instalacije i SQLite baze: Hub na `127.0.0.1:9447`, Supplier na `127.0.0.1:9448`. Nisu multisite niti dijele istu bazu.
- Supplier radi s WooCommerceom bez aktivnog Hub dodatka. Ima vlastite slike i standardne Woo proizvode/naloge. Hub uključuje Supplier paket kao zajedničku prototipnu biblioteku; kod dobavljača Hub nije potreban.
- Tri sintetička dobavljačka identiteta/lokacije i pet artikala žive na jednoj dobavljačkoj kopiji. Time nisu dokazane tri zasebne udaljene trgovine ili stvarni partnerovi cjenici.
- Potpisani HTTP API, zasebna nasumična tajna za svaki servis, provjera vremena i trajni nonce. Servis ne treba WordPress administratorsku prijavu.
- Početni prijenos vlastitih PNG slika, opisa, SKU mapiranja i cijena u privatne Hub proizvode `REMOTE-*`. Kasniji sync mijenja zalihu i internu nabavnu cijenu, čuva lokalni opis, slike i prodajnu cijenu.
- Monotona revizija preslike; odbijanje starog ili konfliktnog istog snapshot-a. Trajni sync claim s izvornim snapshotom omogućuje nastavak prekinute projekcije prije novije revizije.
- Hub najprije trajno sprema posao, košaricu i plan. Radnik rezervira sve dijelove prije prvog commita. Dobavljač provjerava količinu i očekivanu nabavu, pa stvara svoj Woo radni nalog s direct/hold uputom i točnim COD-om.
- Nakon svih dobavljačkih potvrda nastaje Hub Woo kupčev nalog. Vanjski Woo ID nije lokalni parent ID; zapisuje se uz dobavljački identitet.
- Ista poslovna referenca i sadržaj vraćaju iste naloge. Ista referenca s drugom košaricom ili promijenjenom uputom ne stvara novu kupnju.
- Otkaz koordinira obje baze i vraća samo vlastitu rezerviranu količinu. Ako novi posao ne uspije rezervirati sve dijelove, radnik pokušava osloboditi već prihvaćene rezerve; ne stvara kupčev Woo nalog. Neuspjela kompenzacija ostaje interno `cancelling`, ne lažno završena.
- Administracija **Barberland POC → Veza s dobavljačem**: probna košarica, pregled broja paketa/COD-a/rokova prije potvrde, trajni red, poveznice na Woo naloge obiju instalacija i zahtjev cijelog otkaza. Hash ponude provjerava se ponovno unutar spremanja posla.

## Uloga lokalnog radnika

U ovom POC-u Node radnik obavlja server–server pozive preko stvarnog loopback HTTP-a. PHP.wasm ostaje bez vanjske mreže. Nije uvedena iznimka koja bi omogućila pozive prema produkcijskim webshopovima.

`watch` automatski uvozi stanje i obrađuje `queued`, `dispatching` i `cancelling` poslove. Nakon ciklusa čeka pet sekundi; to nije jamstvo osvježavanja svakih pet sekundi jer WordPress obrada traje dodatno. Ponovno pokretanje čita postojeći Hub dnevnik. `creating` je namjerno zaustavljeno stanje za kontroliran oporavak nakon pada između claim-a i Woo zapisa, bez automatskog stvaranja drugog naloga.

To nije produkcijski WordPress red poslova. Prije produkcije treba WP HTTP adapter/Action Scheduler, backoff, alarmi, zaključavanja i oporavak svih međustanja. Početak pakiranja/predaje još nema stvarni transportni protokol; dobavljački `bl-poc` nalog ne smije pokrenuti pravu pošiljku.

## Zaliha: važno ograničenje

Autoritativna količina u dobavljačkom POC-u je **odvojena sintetička evidencija**. Hub je preslikava u Woo stock svojih privatnih proizvoda. Dobavljački Woo proizvodi služe za stvarni Woo prikaz radnog naloga; njihova lokalna maloprodajna blagajna/ERP još ne koriste isti rezervacijski fond.

`fixture-adjust` predstavlja zasebnu dobavljačku prodaju u testnom fondu. Test njezina očuvanja nije dokaz da je riješen pravi Woo checkout ili Synesis overwrite. Prije stvarnog dobavljača mora se povezati njegov stvarni autoritet zalihe i dokazati zajedničko rezerviranje uz lokalne narudžbe. Nijedna Nishman/Echosline zaliha nije korištena.

## Pokretanje

Potreban je aktualni kod ovog repozitorija, Node.js 22+ i Python 3. Privatni WordPress ZIP od 9.12. ostaje snimka 0.1.0; njegov `site` služi kao izvor za novi lokalni par. Ne raspakiravati kod dodataka preko produkcijskog WordPressa.

```sh
npm ci
python3 tools/prepare-peers.py /putanja/do/privatne-kopije/site /putanja/do/novog-lokalnog-para
npm run peers -- /putanja/do/novog-lokalnog-para/local-peers.json
```

Odredišna mapa mora biti nova; alat odbija ne-lokalnu konfiguraciju i postojeće odredište. Izvor se ne mijenja. SQLite baze kopiraju se kroz backup API, tajne generiraju nasumično i konfiguracijske datoteke dobivaju dozvole 0600 gdje to OS podržava. `local-peers.json` i `wp-config.php` nikad ne stavljati u GitHub ili javnu dokumentaciju.

Pokretač ispisuje poveznice na Hub POC ekran i standardni Woo popis dobavljača. Pregled u lokalnom browseru može koristiti Playgroundovu automatsku prijavu novog POC administratora. API radnik je ne koristi: preskače početni razvojni redirect bez prijenosa WordPress administratorskih ovlasti i svaki zahtjev zasebno potpisuje. Gašenje svih procesa: Ctrl+C.

Za izričite razvojne operacije:

```sh
node tools/remote-worker.mjs /privatna/putanja/local-peers.json sync
node tools/remote-worker.mjs /privatna/putanja/local-peers.json submit primjer-0001 '{"POC-A-CLIPPER":1}'
node tools/remote-worker.mjs /privatna/putanja/local-peers.json resume primjer-0001
node tools/remote-worker.mjs /privatna/putanja/local-peers.json cancel primjer-0001
```

Primjer JSON navodnika je za POSIX shell; u PowerShellu prilagoditi navodnike. Za pregled demonstracije preporučen je administratorski obrazac uz automatski radnik.

## Provjere

```sh
npm test
python3 tools/build-plugins.py
node tests/remote-http.mjs /privatna/putanja/local-peers.json /privatna/mapa/izvjestaja
```

`python3 tests/peers-ui.py /privatna/putanja/local-peers.json /privatna/mapa/izvjestaja` dodatno provjerava zajednički pokretač, automatski radnik i stvarne administratorske POST obrasce.

HTTP test sam podiže oba servisa i gasi ih u `finally`; prije njega ugasiti `npm run peers` zbog istih portova. Koristi samo sintetičke artikle, stvara i otkazuje označene Woo naloge. `tests/remote-edit.php` je strogo lokalni helper za provjeru uređivanja preko Woo CRUD-a i prekida sync-a; nije REST endpoint.

Provedene rezultate čitati iz [izvještaja 0.2.0](../../reports/poc-0.2.0.json). Ranijih 195 provjera ostaje povijesni izvještaj 0.1.0, ne zbraja se dvaput s ponovljenim provjerama.

## Još nije izvedeno

Javna Woo blagajna (klasična ili Blocks), stvarna zajednička Woo/ERP zaliha, varijacije, više partnerovih domena, HTTPS/rotacija ključeva/tenant onboarding, automatski recovery nakon djelomičnog Woo upisa, djelomični otkazi/povrati, GLS naljepnice i tracking, računi i mjesečni obračuni. Nema fizičkog slanja, pravog pouzeća ili bankovnih isplata. Rokovi 1–3 / 4–5 radnih dana i poslovni minimumi ostaju probne pretpostavke.
