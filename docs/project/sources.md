# Provjereni primarni izvori

> **MASTER RULE — 2026-12-09:** operativni rad dopušten je samo na Barberlandu. Ostale produkcijske stranice i zajedničke hosting postavke ne dirati. Raniji Echosline/Nishman POC koraci u ovom dokumentu nisu aktualna dozvola za izvođenje; vrijedi [AGENTS.md](../../AGENTS.md).

Provjereno 2026-12-08. Izvori potvrđuju opće mogućnosti/pravila, ne Hogarov pojedinačni ugovor. Dokumenti projekta predstavljaju vlastiti dizajn i ilustracije; ne preuzimaju tekstove izvora. Bez vanjske potvrde ne koristiti nacrt kao konačno pravno/porezno mišljenje.

| ID | Izvor | Za što se koristi | Ograničenje |
| --- | --- | --- | --- |
| S01 | [Zakon o obveznim odnosima, NN 35/2005](https://narodne-novine.nn.hr/clanci/sluzbeni/full/2005_03_35_707.html) | Razlika komisije, zastupanja i posredovanja; čl. 785, 835, 837 | Izvorni tekst uz naknadne izmjene, nije pročišćeni cijeli važeći tekst |
| S01a | [Ministarstvo: popis ZOO i izmjena](https://mpudt.gov.hr/pristup-informacijama-6341/zakoni-i-ostali-propisi/zakoni-i-propisi-6354/gradjansko-trgovacko-i-upravno-pravo/gradjansko-pravo/zakon-o-obveznim-odnosima/6623?impaired=0) | Identifikacija novijih izmjena, uključujući 69/26 | Za konkretni ugovor provjeriti važeće odredbe i datume primjene |
| S02 | [Porezna uprava: eRačun](https://porezna.gov.hr/fiskalizacija/bezgotovinski-racuni/eracun) | Faze B2B eRačuna i status obveznika | Ne određuje automatski računovodstveni tretman konkretnog poslovnog modela |
| S02a | [Zakon o fiskalizaciji, NN 89/2025](https://narodne-novine.nn.hr/clanci/sluzbeni/full/2025_06_89_1233.html) | Razlika prodajnih i B2B računa, okvir fiskalizacije | Obračun isplate nije zamjena za zakonski dokument |
| S03 | [Your Europe: consumer guarantees](https://europa.eu/youreurope/business/selling-in-eu/consumer-contracts-guarantees/consumer-guarantees/index_en.htm) | Odgovornost prodavatelja prema potrošaču | B2C opći EU pregled; ugovor partnera i hrvatska provedba zasebno |
| S04 | [GLS Hrvatska: prilagođene usluge](https://gls-group.com/HR/hr/poslovni-korisnici/proizvodi-usluge/prilagodene-obavijesti/) | Pouzeće i prikup s određene adrese | Ne potvrđuje kombinaciju usluga/naknada na Hogarovu ugovoru; dio stranice sadrži starije informacije |
| S05 | [MyGLS kratke upute](https://gls-group.com/HR/media/downloads/MyGLS_HR_kratke_upute.pdf) | Poglavlje 3.5: druga adresa prikupa; upravljanje adresnicama | Stariji korisnički vodič, nije komercijalna potvrda ili aktualna API specifikacija |
| S06 | [MyGLS API dokumentacija](https://api.mygls.hr/docs/MyGLS_API.pdf) | Postojanje službenog integracijskog API-ja i transportnog modela | Pregledani dokument ima oznaku 25.12.11; pristup i dopuštene kombinacije treba potvrditi |
| S07 | [WooCommerce CSV importer/exporter](https://woocommerce.com/document/product-csv-importer-exporter/) | Početni prijenos proizvoda i dostupnih slika | Custom bundle/meta/SEO i konkretne instalacije zahtijevaju pregled |
| S08 | [WooCommerce HPOS recipe book](https://developer.woocommerce.com/docs/features/orders/high-performance-order-storage/recipe-book/) | Javni Woo CRUD/API pristup pri razvoju dodataka | Nije dokaz kompatibilnosti još nepostojećeg koda |
| S09 | [GLS Shipping for WooCommerce](https://wordpress.org/plugins/gls-shipping-for-woocommerce/) i [službeni paket](https://downloads.wordpress.org/plugin/gls-shipping-for-woocommerce.latest-stable.zip) | Pregledana verzija 1.5.8: ispis, pickup filter i status akcija | Detalji koda nisu stabilan extension API; nije izvršen zahtjev na stvarnom GLS računu |
| S10 | [Pupilla: povezivanje Synesisa i WooCommercea](https://www.pupilla.hr/povezivanje-na-woocommerce-web-shop/) | Proizvođač opisuje prijenos artikala/zalihe i narudžbi/računa | Opći opis ne potvrđuje konkretno Hogarovo povezivanje, atomsku rezervaciju ili višekanalno razduženje |
| S11 | [WooCommerce: My Account](https://woocommerce.com/document/the-my-account-page/) | Osnovna kupčeva akcija otkaza za određene statuse | Ne rješava naš processing COD, hibrid ili koordinirano povlačenje naljepnica |
| S12 | [woo-sales-dashboard](https://github.com/0-bcda-0/woo-sales-dashboard/tree/378e9261c00af642e09b3794ab9bebc2c998448a) | Pregledani stvarni kod komisije, snapshotova, izvještaja i cachea | Ovo je referentni Git commit, ne dokaz instalirane verzije; zasad samo specifikacija izmjene |
| S13 | [Your Europe: prodaja na daljinu](https://europa.eu/youreurope/business/selling-in-eu/selling-goods-services/ecommerce-distance-selling/index_en.htm) | Opće predugovorne informacije prema potrošačima | Nije provjera konkretnih registracija ili uvjeta Hogara |
| S14 | [AZOP: voditelj, izvršitelj i zajednički voditelji](https://azop.hr/ugovor-izmedu-voditelja-obrade-i-izvrsitelja-obrade/) | Uloge prema stvarnim okolnostima i pravno uređenje obrade u ime voditelja | Ne kvalificira automatski svaki logistički odnos jednako |
| S15 | [WordPress Application Passwords](https://developer.wordpress.org/advanced-administration/security/application-passwords/) | API vjerodajnica, izrada i zaseban opoziv | Nije wp-admin login; ovlasti povezane s korisnikom |
| S16 | [WordPress REST autentikacija](https://developer.wordpress.org/rest-api/using-the-rest-api/authentication/) i [WP-CLI instalacija dodataka](https://developer.wordpress.org/cli/commands/plugin/install/) | Podržani pristupi i operacije | Ne dokazuje dostupnost mreže, shell-a ili funkcija konkretnog hostinga |
| S17 | [cPanel SSH Access](https://docs.cpanel.net/cpanel/security/ssh-access/) | Uvoz/autorizacija ključa i moguće ograničenje shell-a | Provider određuje dostupnost; ključ sam nije izolacija mape |
| S18 | [Pupilla: ePortal, povezivanje s WooCommerceom](https://www.pupilla.hr/pdf/eportal.pdf#page=9) i [Račun G](https://www.pupilla.hr/wp-content/themes/Synesis/details.php?id=InvoiceGF2) | Preuzimanje narudžbi, opcionalni completed, prijenos količine i knjiženje izlaza robe | Potvrditi stvarne postavke trgovine i tip dokumenta. |
| S19 | [WooCommerce: wc-stock-functions.php](https://github.com/woocommerce/woocommerce/blob/trunk/plugins/woocommerce/includes/wc-stock-functions.php) | Standardni statusi koji pokreću umanjenje i zaštita od ponovljenog umanjenja | Konkretni dodatci i konfiguracija Nishmana mogu utjecati na trenutak knjiženja. |

## Tvrdnje koje još nisu potvrđene izvana

- Hogarov customer number može na Friskovoj lokaciji koristiti baš potrebnu kombinaciju prikupa, COD-a i isplate Hogaru.
- GLS omogućuje zaseban Barberland podračun/korisnički broj uz konkretni Hogarov ugovor.
- Povrat se može postaviti na partnerovu adresu uz centralnog nalogodavatelja upravo prema željenom toku.
- Postoji odgovarajući COD izvještaj/API s referencama i pristupima na Hogarovu računu.
- Frisko pristaje na ilustrativnih 70 %, predložene rokove plaćanja i povrate.
- Hogarov točan registrirani identitet, statusi i identitet stvarnog GLS ugovornog broja; nije potvrđeno zasebno društvo Barberland.

## Činjenice koje je naknadno potvrdio korisnik

Preprodaja bez vlastitog lagera je odabrana; Frisko koristi WooCommerce; Hogar koristi Synesis; Echosline webshop nema Synesis zalihu; oba Hogarova dobavljača fizički su isto skladište; Ivan/Jan vode Barberland 50/50; Jan vodi Nishman, Zoran Echosline/Hogar; prikup GLS-a pon–pet 11–15. To su korisničke potvrde, ne rezultat našeg pristupa produkciji.

Novije pojašnjenje: oba dobavljačka webshopa su produkcijska, Barberland pre-production; Jan učitava Nishmanove Woo narudžbe u Synesis, iz njih radi Račun G i pokreće izvoz ažurirane količine. Slanje na web za Nishman Da, za Echosline Ne; postojeća veza 1:1, promjena te arhitekture izvan opsega. Korisnik dopušta male privremene Echosline stock delte, stvarne GLS naljepnice/povlačenje i vlastite probe prefiksa na pravim Nishman pošiljkama. Te činjenice nadjačavaju ranije pretpostavke o stagingu i automatskom ERP toku.

Ove stavke ne označavati potvrđenima na temelju toga što tehnički izgledaju izvedivo.

Najnovija potvrda raspodjele: zajednički troškovi prije 50/50, eventualna Hogarova naknada samo iz Janova dijela. Na Nishman robi Standard Commission iznos je ulaz Barberlanda, bez dodatne Nishman isplate. Pregledani S12 kod računa C=3S/7 (oko 42,86 %), bez dostave. To nije tvrdnja o instaliranoj verziji ili poreznoj marži. Korisnik potvrđuje MyDataKnox/cPanel i zajednički hosting paket triju stranica; SSH dostupnost/pristupi još nisu provjereni.
