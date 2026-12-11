# Kupčevo otkazivanje i uklanjanje artikala

Potvrđen problem: COD kupci sada pišu Nishmanu da otkaže narudžbu pa stvaraju novu s jednim preostalim artiklom. Barberland treba samostalnu akciju za cijelu narudžbu i odabrane još nepredane stavke. Ne treba automatski mijenjati Nishmanov korisnički webshop ovim zahtjevom.

WooCommerce ima osnovnu Cancel akciju za određene statuse poput pending/failed; to nije dovoljan tok za COD narudžbu već u processing. [S11] Naša dozvola mora ovisiti o stvarnom stanju pripreme/paketa i koordinaciji, ne samo o tome je li narudžba plaćena.

## Predloženo sučelje

Na „Moje narudžbe” i detalju: Otkaži narudžbu; na detalju još neposlanih artikala: Ukloni artikl/smanji količinu. Gost dobiva sigurnu upravljačku poveznicu uz potvrdu identiteta prema odabranom postupku. Samo poznavanje order_id ili e-maila nije autorizacija.

Prije potvrde pokazati novi popis, ukupan iznos, dostavu, rok i COD podjelu. Ako uklanjanje spusti robu s iznad 40 EUR na 40 ili manje, predloženi novi plan može imati 7 EUR dostave; kupac mora to jasno potvrditi. Ne dodati naknadni iznos skriveno niti retroaktivno naplaćivati već predani paket.

## Pravila po stanju

| Stanje | Ponašanje |
| --- | --- |
| Još bez radnih naloga/naljepnica | Automatski otkaz/izmjena, oslobađanje rezervacije |
| Partner priprema, još nije predao | Koordinirano zaustavljanje upute, potvrda sigurnog otkaza; zaključati utrku s predajom |
| Naljepnica postoji, nije predano | Povlačenje postojeće naljepnice/prikupa gdje je potrebno; novi COD/plan tek nakon potvrđenog starog ishoda |
| Paket predan GLS-u | Nema lažnog trenutnog „otkazano”; ponuditi zahtjev za zaustavljanje/povrat kroz podržani postupak |
| Dio paketa predan/dostavljen | Samostalno mijenjati samo sigurno zaustavljive dijelove; očuvati naplaćene stavke |

Ovo nije povrat nakon preuzimanja niti zamjena za potrošačka prava; to je pogodnost promjene dok se isporuka može zaustaviti.

## Tehnički tijek

1. Ovlasti/token, server provjera aktualnog plan_version i stanja svakog pogođenog paketa.
2. Trajna cancellation/change operacija, jedinstveni request_id. Zaključati pogođene naloge da partner ne preda stari plan dok traje izmjena.
3. Partneri automatski potvrđuju da predaja nije zaključana. Ako je čovjek fizički predao paket, mora postojati pravovremena evidencija/ograničenje; API ne zna fizičku istinu bez tog događaja.
4. Potvrditi povlačenje naljepnice/prikupa ili dokazati da nije postojao. Timeout nije dokaz otkaza.
5. Tek tada osloboditi odgovarajuće rezervacije i zamijeniti uputu/iznose; postojeća naplata ili predani paket ne prepisuju se.
6. Automatski obavijestiti partnera i kupca, prikazati jasan konačni ishod. Ako vanjski sustav ne odgovara, prikazati „Zahtjev za otkaz poslan” umjesto neistinitog konačnog otkaza. To je operativna iznimka poslije kupnje, ne zabranjeni checkout „možda”.

Kod uklanjanja artikla ne treba ručno tražiti novu kupnju. Sigurnije je verzionirati postojeću narudžbu s auditom i novim nalogom/COD planom nego nevidljivo presložiti pošiljku koju partner već ima na stolu.

## Izvedba u kandidatu 1.0.0-rc.1

Kandidat provodi uži dio ovog pravila: samostalni otkaz cijelog paketa prije predaje, samo kad ne mijenja ostale pakete. Uklanjanje pojedinog artikla iz paketa i novi plan s naplatom dostave idu preko Barberlanda. Potvrda predaje kod dobavljača zaključava utrku. GLS sken prije oslobađanja robe zadržava dobavljačev podnalog i zalihu, a svaki sken tijekom ili nakon otkaza ostaje vidljiv kao sukob za ručnu provjeru. [Pravila i provjere](../engineering/pilot-candidate.md#otkaz-jednog-paketa-prije-predaje)

## Sigurnost i rizici

Kratkotrajni tokeni, rate limit, nonce za ulogiranog vlasnika i zaštita od CSRF-a; reproducirani zahtjev ne radi drugi otkaz. Poveznica iz e-maila ne smije biti javni GET koji odmah otkaže pri skeniranju linka: prvo pregled pa potvrđena mutacija. Dokumentirati tko smije odobriti iznimku. Ne prikazivati nove kupčeve obveze nakon već potvrđene dostave bez odgovarajućeg dogovora.
