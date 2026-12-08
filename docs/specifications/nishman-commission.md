# Barberland izvor i Nishmanova provizija

## Potvrđeni zahtjev

Nishman i Echosline su obični operativni dobavljači Barberlanda, uz interni pravni odnos istog Hogara. Barberlandova narudžba obrađuje se kod Nishmana, ali **ne donosi dodatnu Nishman proviziju Janu**. Na Barberlandu Jan sudjeluje u podjeli 50/50 s Ivanom. Nije dovoljna oznaka korisničkog VIP računa.

## Pregled postojećeg repozitorija

Pregledan `0-bcda-0/woo-sales-dashboard` na main commitu `378e9261c00af642e09b3794ab9bebc2c998448a`.

- `WSD_Commission_Service`: Standard formula, VIP i Bundle 20 %, bez Barberland kategorije.
- `WSD_Dashboard_Service`: zajednički mjesečni prolaz; obrađuje processing/completed, proizvodnu vrijednost s porezom umanjenu za refund; isporuka nema proviziju.
- `WSD_Snapshot_Service`: povijesni VIP/Bundle snapshot i odvojeni Count-as-Standard override.
- `WSD_Report_Service`, admin i JS: VIP/Bundle kartice i detalji, nema Barberland Sales.
- Cache schema verzija 2; ranija produkcijska greška dokumentirana je pri promjeni oblika warm-cache odgovora.
- Postoje i forecast moduli: ne izgubiti njihove novije izmjene pri eventualnom budućem PR-u.

Opažanja izvornog koda nisu tvrdnja da je upravo taj commit instaliran na Nishmanu. Izmjena ovog dodatka odvojena je od pisanja Barberland dokumentacije.

## Predloženi ugovor metapodataka

Supplier prije prvog zaduženja/processing statusa postavlja `_barberland_origin = barberland`, `_barberland_hub_order_id` i `_barberland_supplier_order_id`; dodatno environment i potvrđeni izvor integracije. Podaci dolaze iz autentificiranog partnerova endpointa, ne iz proizvoljnog kupčeva checkout polja.

Kanonska oznaka izvora ostaje trajna/auditirana. Budući dashboard može čuvati vlastiti `_wsd_barberland_at_order_time` snapshot, ali ne smije snapshotirati false prije nego integracija postavi origin. Za označene integracijske naloge origin mora imati prednost i pri kasnijoj klasifikaciji, uz kontroliranu migraciju i targeted cache invalidation. Ne prepoznavati izvor po imenu kupca, e-mailu, ulozi VIP ili nazivu proizvoda.

## Prioritet i obračun

1. Potvrđeni Barberland izvor → bucket barberland, stopa 0.
2. Za sve ostale postojeći Count-as-Standard override ostaje iznad VIP/Bundle.
3. Zatim postojeći VIP → Bundle → Standard redoslijed.

Barberland bucket mora nadjačati i stari ručni override. U njegovu prikazu nema gumba „Count as Standard”, jer bi time izvorna prodaja ponovno dobila proviziju. Povijesne ostale narudžbe zadržavaju odobrene formule.

Dodati `barberlandSales`, `barberlandCommission = 0`, `specialSales.barberland` i dnevni Barberland iznos. Standard/VIP/Bundle zbrojevi ne uključuju taj promet; ukupni productSales može ga uključiti kao zasebnu kategoriju jasno označene lokalne prodaje. `Commission to Pay` ne raste. Shipping i refund pravila ostaju zajednička. Lokalni iznos dobavljačkog naloga može biti transferni, ne konačna maloprodaja Barberlanda; ne duplirati ukupan prihod Hogara.

## UI i izvještaji

Barberland Sales kartica i odvojeni detalji naloga poput VIP Sales, s vidljivom stopom 0 %. Mjesečni HTML/e-mail/print i grafovi koriste isto normalizirano polje; bez drugog skeniranja narudžbi. Oznaka „commissionable revenue” mora se preispitati ako productSales uključuje i nultu kategoriju.

## Provjere eventualne izmjene koda

Barberland + VIP, Barberland + Bundle, Barberland + force-standard → sve 0; djelomični refund umanjuje ispravan bucket; ordinary/VIP/Bundle regresije ostaju; shipping ne ulazi; warm-cache schema se povisi; stari snapshot ne maskira novo potvrđeni izvor; forecast ne dobiva dvostruki prihod ili staru komisiju; izvještaj prikazuje isti rezultat kao kartica.

Korisnik je izričito odabrao **zasad samo specifikaciju**. Ovim korakom nije promijenjen kod woo-sales-dashboarda, nije otvoren implementacijski PR i nije napravljen deploy. Buduća izmjena ide zasebnim zahtjevom/PR-om uz opisane regresijske provjere.

## POC na produkcijskom Nishmanu dok dashboard još nije izmijenjen

Aktualni dashboard ne prepoznaje predloženi Barberland bucket. Sama `_barberland_origin` oznaka još ne jamči nultu proviziju. Lažne testne naloge držati izvan processing/completed i redovnog obračuna; nultu klasifikaciju zasad dokazati projektiranim scenarijima/izoliranom računicom, ne tvrditi da radi na produkciji. Budući Supplier mora imati POC način koji ne pušta takve naloge kroz redovne automatizme.

Prava Nishman narudžba korištena za GLS referencu ostaje prava Nishman prodaja. Transportni prefiks nije razlog da joj se postavi Barberland izvor ili poništi Janova stvarna provizija.

## Dopuna: Standard formula kao Barberlandova zarada

Korisnik je odredio da vrijednost koja bi bila Standard Commission postaje robna razlika Barberlanda na Nishman stavkama. U referentnom kodu C=(S-S/1,4)+0,20×(S/1,4)=3S/7. S=100 daje oko 42,86, ne 30. Dashboardova osnovica stavki uključuje porez, isključuje dostavu i umanjuje refundacije; instaliranu verziju i poreznu osnovicu treba potvrditi.

Ovo **ne mijenja prioritet izvora i nultu lokalnu proviziju**: Nishmanov Commission to Pay ne dobiva C. Hub zasebno evidentira C, odbija zajedničke troškove i dijeli rezultat 50/50; eventualna naknada Hogaru ide samo iz Janove polovice. Ne primjenjivati formulu na transferni iznos lokalnog naloga. Predloženo je računati na stvarnoj Barberland prodajnoj vrijednosti i spremiti verzionirani snapshot; različitu referentnu cijenu treba potvrditi prije komercijalnog rada. Echoslineova formula nije time definirana. Kod dashboarda i dalje se ne mijenja ovim dokumentiranjem.
