# Katalog, cijene i zajednička zaliha

Lokalni POC 0.3.0 koristi Woo količinu i Woo rezervacije za oba kanala na dobavljačevoj kopiji. [Izvedba, provjere i preostali zahtjevi](../engineering/poc-checkout.md).

> **MASTER RULE — 2026-12-09:** operativni rad dopušten je samo na Barberlandu. Ostale produkcijske stranice i zajedničke hosting postavke ne dirati. Raniji Echosline/Nishman POC koraci u ovom dokumentu nisu aktualna dozvola za izvođenje; vrijedi [AGENTS.md](../../AGENTS.md).

## Identitet i odabir

Jedinstveno povezivanje: supplier_id + source_site_id + source_product_id + source_variation_id. SKU je provjerljiva poslovna šifra, ali sam nije dovoljan preko više dobavljača. Barkod/GTIN pomaže, ne spaja automatski dvije različite ponude istog artikla.

Svaka ponuda ima brand_id, legal_entity_id i fulfillment_location_id. Marka ne određuje automatski novi paket. Nishman i Echosline mogu biti isti Hogar/isto mjesto, ovisno o stvarnom skladištu koje treba provjeriti.

Naknadno potvrđeno: Nishman i Echosline fizički su isto skladište Hogara, ali **zasebni operativni dobavljači/profitni centri**, s različitim vodstvom. Supplier identitet ne spaja se samo zato što je OIB isti. Grupiranje u paket može se dijeliti samo ako je operativno dogovoreno i zajednička priprema stvarno izvediva. U POC-u smiju imati simulirane zasebne lokacije, bez dupliciranja pravne osobe ili poslovne količine.

Početna ideja „sve s Nishmana” odnosi se na uvoz kataloga; objava je i dalje kontrolirana. Za nove partnere selektivan asortiman. Odobravanje, skrivanje i eligibility nisu brisanje izvora niti lažno stock_status=outofstock zbog marže.

## Uvoz jednom, uređivanje odvojeno

| Podatak | Početni uvoz | Kasnije automatski |
| --- | --- | --- |
| Naziv i opisi | Da | Ne |
| Glavna slika/galerija | Da, lokalna kopija | Ne |
| Kategorije/atributi/varijacije | Da uz mapiranje | Strukturne promjene na pregled, ne tiho prepisivanje |
| Prodajna cijena | Da nakon provjere | Ne, vodi Barberland |
| Nabavna cijena/ugovorna formula | Iz ovlaštenog izvora | Da, za buduće kupnje, verzionirano |
| Količina i dostupnost | Da | Da |
| Novi artikl | U početnom izboru | Kandidat za uvoz, ne automatska objava |

CSV je moguć za početni prijenos; budući dodatak može koristiti API s istim identitetom. WooCommerceov uvoz može preuzeti dostupne slike na odredište; povezivanje izvornih ID-jeva i roditeljskih varijacija treba prilagoditi odredištu. [S07] Ponovljen uvoz ne smije duplicirati artikle/slike.

Dugoročno ne hotlinkati glavne slike na dobavljača kao jedinu kopiju. U HTML opisima provjeriti ugrađene slike, izvorne linkove, shortcodeove i builder sadržaj. SEO meta, alt tekstovi i custom dodatci nisu automatski zajamčeni standardnim uvozom. Bundle/custom vrste iz Nishmana zahtijevaju pregled kompatibilnosti.

## Nabavna cijena

Nema univerzalnog pravila 70 %. Partnerov javni Woo regular_price može biti njegova maloprodaja, ne cijena Hogaru. Mapirati ovlašteno B2B polje/cjenik ili ugovoreni izračun, s valutom, poreznim statusom i datumom primjene. U nedostatku provjerene nabavne vrijednosti artikl ne može dobiti pouzdanu automatsku odluku o isplativosti.

Spremiti snapshot cijene i pravila na kupčevoj i partnerovoj narudžbi. Promjena cjenika utječe na novu kupnju, ne stare obračune. Provjera pri završnoj potvrdi mora otkriti cijenu promijenjenu od trenutka otvaranja košarice.

## Izvor količine

Za svaki fizički fond jedan autoritativni izvor. WooCommerce partnera može biti taj izvor samo ako stvarno prati fizičko stanje. Ako ga hrani ERP, integrirati taj odnos bez dvije konkurentne rezervacije.

Jan u Synesisu ručno učitava Nishmanove Woo narudžbe sa statusom `processing` i iz njih radi Račun G. Spremanje računa razdužuje fizičko stanje Glavnog skladišta (Veleprodaja). Kada složi narudžbu, ručno joj u Woo postavlja `completed`. Količinu iz Synesisa u Woo šalje naknadnim ručnim syncem. Automatska promjena statusa i automatski izvoz zalihe pri izradi računa su isključeni. Polje Roba/Usluga → Slanje na web za Nishman je Da, a Echosline Ne. Dodavanje Echoslinea u Synesis web vezu zaseban je projekt. [Potvrđeni postupak](../engineering/synesis-order-pilot.md#potvrđeni-nishmanov-postupak) · [S10, S18]

Woo sa standardnim upravljanjem zalihom razdužuje web količinu kada nalog uđe u odgovarajući status. Ako Woo smanji 100 na 95, sync od 95 nakon Računa G ponovno postavlja 95. Izvoz 100 prije računa može vratiti već prodane komade u web ponudu. Lokalne provjere pokrivaju tu utrku. Za Barberland treba potvrditi stvarni zapis koji Synesis učitava, povezivanje s Računom G i prepoznavanje kojim je izvozom zaduženje obuhvaćeno. Ručni Woo `completed` označava završenu obradu, dok dostavu i doznaku pouzeća potvrđuju zasebni događaji. [S10, S18, S19]

Lokalna zaštita 0.8.0 tretira apsolutnu Woo REST prijavu za odabrani artikl kao očitanje. Jednako stanje potvrđuje se bez promjene Woo količine, a različito stanje pauzira prodaju te traži usklađivanje. Potvrda usklađivanja uz referencu svježeg izvještaja mora odgovarati trenutačnoj Woo količini. [Provedba i preduvjeti ePortala](../engineering/verification-0.8.0.md#zaštita-erp-zalihe)

Barberland čuva prikaz raspoložive količine, ali ne upravlja drugom neovisnom zalihom istih komada. Izvorna prodaja na Nishmanu/Frisku, Barberlandova narudžba, ručna promjena i fizički povrat moraju završiti u istoj evidenciji.

Ako su ista fizička količina ili bundle komponente izložene preko više izvornih zapisa, mapirati stock_pool_id. Dva reda za isti fond ne stvaraju dva seta komada.

## Rezervacija i zaduženje

Predloženi tijek: preview bez blokiranja robe → pri predaji košarice kratka rezervacija svih partnera → commit svih prihvaćenih rezervacija u radne naloge → predaja paketa.

- Odvojiti sellable, reserved i committed kroz jedinstveni adapter. Ne oduzimati vlastitu rezervaciju od količine koju je Woo već smanjio za isti nalog.
- Za posljednji komad lokalna partnerova prodaja i API rezervacija moraju dijeliti atomsku provjeru/zaključavanje. Samo GET pa naknadni PUT količine nije dovoljno.
- Woo zadržavanje zalihe, draft/processing status i custom rezervacija moraju biti integrirani jednim vlasnikom zaduženja. Ovaj dokument ne bira konkretan SQL mehanizam bez prototipa.
- Rezervacija ima token, rok, verziju cijene/količine i jedinstvenu referencu stavke. Retry vraća isti rezultat.
- Ako bilo koji partner odbije, oslobađaju se prethodno potvrđene privremene rezervacije. To nije jedna distribuirana baza; potreban je kompenzacijski tijek i oporavak nakon pada Huba.
- Nakon commit faze TTL ne smije sam vratiti zalihu aktivne narudžbe. Naknadni otkaz koristi jasan release/return tijek.
- Kod povrata roba postaje prodajna tek nakon fizičkog primitka i provjere; ne samim statusom cancelled.

## Slanje promjena

Supplier šalje događaje promjene sa stock_pool_id, source_revision, quantity/availability i observed_at. Hub odbacuje starije revizije, deduplicira event_id i čuva potvrđeni trenutak svježine. Periodična potpuna provjera nadoknađuje izgubljene događaje. Obrada se radi u pozadini, bez dugog blokiranja administracije.

Kod prekida veze ne koristiti beskonačno staru zalihu. Prag svježine i sigurnosna količina trebaju poslovnu konfiguraciju. Ako se svježina ne može potvrditi, onemogućiti novu kupnju pogođene ponude uz istinitu poruku o nemogućnosti potvrde dostupnosti, bez korisničkog procesa ručne provjere cijele narudžbe.

## Ukinuti proizvod

Brisanje/isključenje izvornog proizvoda zaustavlja nove narudžbe na Barberlandu. Ne brisati povijesne stavke, slike korištene u narudžbi ni financijske dokumente. Promjena tipa/varijacije ide na pregled mapiranja. Ponovno povezivanje ne smije pogrešno spojiti artikl s recikliranim SKU-om.

## Kontrolirani POC na stvarnoj Echosline količini

Odabrati nekoliko dovoljno dostupnih artikala. Zabilježiti product/variation, početno stanje, verziju/vrijeme, POC nalog i testnu deltu. Pokušaj 100 → 95 → povrat 5 dopušten je korisnikovom uputom. Ako se u međuvremenu stvarno proda 1 pa je stanje 94, poništenje naše -5 treba dati 99, ne slijepo vratiti početnih 100. Ako je vanjski proces prepisao količinu ili se ne može pouzdano odvojiti promjena, obustaviti automatski rollback i uskladiti stanje; ne dodavati 5 naslijepo. Ne mijenjati cijeli katalog ili paliti/ugasiti Slanje na web za stvarne artikle radi testa.

## Nishman cjenovno pravilo

Korisnik definira Standard Commission iznos kao Barberlandovu robnu razliku Nishman robe. Referentni kod daje C=3S/7; predložena interna transferna vrijednost je S-C, bez vanjske fakture Hogar–Hogar. S i verziju pravila spremiti na Barberland stavci; prije stvarne prodaje potvrditi referentnu cijenu i poreznu osnovicu. Ne računati formulu na već sniženoj lokalnoj transfernoj vrijednosti. Echoslineova interna cijena nije naslijeđena iz ove odluke. Detalji u [podjeli](../business/management-shares.md).
