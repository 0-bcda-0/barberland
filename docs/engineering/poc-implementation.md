# Početni lokalni POC 0.1.0

**Povijesna snimka od 9.12.2026. Aktualna nadogradnja 0.2.0 je opisana u [lokalnom transportu](poc-transport.md).** Ograničenja ispod odnose se na prvi prolaz; ne koristiti ih kao tvrdnju da novi lokalni API ne postoji.

## Opseg

Ovo je prva izvedba na **izdvojenoj lokalnoj kopiji Barberlanda**, ne produkcijski Hub/Supplier sustav. Vrijedi [MASTER RULE](../../AGENTS.md). Aktivni Barberland služi samo kao izvor njegove sigurnosne kopije; Nishman, Echosline i ostale stranice ne koriste se za testiranje.

Izvorni kod dvaju dodataka je u [plugins](../../plugins). Datoteke WordPress kopije, baza, originalne sigurnosne kopije, licencirana tema i prijavni podaci **nisu u javnom repozitoriju**.

## Što radi

- Supplier POC s tri izmišljena dobavljača i pet artikala; početno 100 komada svakoga u zasebnoj simuliranoj evidenciji.
- Hub uvozi vlastite privatne Woo proizvode s opisima, SKU-ovima i lokalnim testnim slikama. Ne prepisuje postojeće artikle; pri sudaru SKU-a bez POC oznake zaustavlja se.
- Administratorski obrazac kreira stvarni označeni Woo kupčev nalog i interne dobavljačke podnaloge. Standardni Woo detalj ima redove/slike/SKU i dodatni blok za uputu i pouzeće.
- Planiranje: jedan izvor, više izravnih paketa, objedinjavanje i hibrid s odvojenim probnim rokovima po paketu.
- Iznosi su u centima; jedna kupčeva naknada, ukupni COD mora odgovarati Woo ukupnom iznosu. Nabavni iznos podnaloga nije kupčev COD.
- Fiksni trošak paketa počinje sa 7 €, roba iznad 40 € ima besplatnu dostavu; na točno 40 € POC naplaćuje dostavu.
- Probni prag max(5 €, 8 % robe) i trošak ture 2 € prikazani su kao pretpostavke. Postavke se spremaju na planu, bez prepisivanja povijesti.
- Rezervacije, istek, deduplikacija, trajni claim prije Woo stvaranja i otkaz s povratom samo vlastite količine. Evidencija koristi jednu lokalnu tablicu i compare-and-swap reviziju.
- Podjela rezultata nakon zajedničkih troškova je 50/50. Janova još nedogovorena naknada Hogaru nije izmišljena niti tereti Ivana; čista novčana jezgra podržava osobnu korekciju.

## Izolacija

Dodaci odbijaju rad bez `BARBERLAND_LOCAL_POC=true`, WordPress okruženja `local` i localhost/127.0.0.1 URL-a. Pokretač dodatno provjerava konfiguraciju kopije i veže TCP listener isključivo na 127.0.0.1. MU dodatak blokira WordPress vanjske HTTP pozive i mail; PHP pokretač dodatno isključuje mail i sirove mrežne/procesne funkcije. Browser CSP ograničava vanjske skripte, slike, forme i veze aplikacijskih zahtjeva. WP cron i automatske nadogradnje kopije su isključeni.

U kopiji se zamjenjuje konfiguracija baze, uklanjaju izvorni korisnički računi, prepisuju vlastiti URL-ovi uz očuvanje serijalizacije i uklanjaju kopirane integracijske tajne. Lokalni testni administrator nema produkcijske vjerodajnice. Izvorni proizvodi ne postaju testna zaliha.

## Pokretanje i provjere

Za kod: `npm ci`, zatim `npm test`. PHP testovi rade kroz službeni WordPress PHP.wasm alat, bez sistemske instalacije PHP-a. `npm run build` izrađuje samo dva POC ZIP-a u `artifacts`.

Za pripremljenu privatnu kopiju: `npm run local -- /putanja/do/site`. U isporučenom paketu koji sadrži `site` dovoljni su `npm ci` i `npm run local`. Otvoriti prikazani lokalni URL; Playground automatska lokalna prijava koristi samo novog testnog administratora. To nije javno objavljen staging URL.

`tests/domain.php` provjerava poslovnu jezgru. `tests/woocommerce.php` radi isključivo na pripremljenoj kopiji i stvara/otkazuje testne Woo naloge; nikad ga ne izvršavati na aktivnoj trgovini. Parametar `BARBERLAND_POC_TEST_OUTPUT` može usmjeriti privatne izvještaje izvan repozitorija. Provjere HTTP obrasca uključuju prijavu, nonce, ponovljeni POST i stvarni Woo detalj dobavljačkog naloga.

## Ograničenja

- Lokalna baza koristi WordPress SQLite integraciju; ovo nije potvrda kompatibilnosti s produkcijskom MariaDB ili istodobnim prometom više udaljenih trgovina.
- Supplier je lokalni adapter, bez REST/HMAC transporta, webhookova i povezivanja na stvarne dobavljače.
- Artiklima se ne može kupovati kroz javnu blagajnu. Prvi prolaz je administratorski; checkout i njegove korisničke obavijesti tek treba povezati.
- Podržani su jednostavni probni proizvodi i cijeli otkaz; varijacije, djelomični otkaz/povrat i stvarni workflow predaje još nisu gotovi.
- Nema GLS naljepnica, stvarnog slanja, računa, bankovnih doznaka, konačnih mjesečnih obračuna ili automatskih isplata. Rokovi i iznosi su probni, bez poreznog obračuna.
- Stanje `creating` nakon pada čuva rezervaciju radi sigurnog oporavka; ne obećava se automatski završetak nakon pada između više Woo zapisa. Potpun outbox/recovery worker je sljedeća faza.

Aktualni izvor je puna kopija 9.12.2026. 19:20: WP 7.1.5 / Woo 11.3.1 / PHP 8.5.13. Provedeni rezultati su u [razvojnom izvještaju](../../reports/poc-0.1.0.json). Stariji backup od 8.12. nije temelj završne potvrde.

HTTP provjeru pokreće `python3 tests/http-smoke.py /putanja/do/site --output /privatna/mapa/izvjestaja`; sama podiže lokalni server i gasi ga na kraju. Pokretač je također provjeren kroz stvarni HTTP zahtjev i automatsku lokalnu prijavu. Ne pokretati dva servera istodobno na portu 9447. Node.js 22+ i Python 3 koriste se za pripremu i provjere.
