# Barberland Supplier — specifikacija

**Produkcijska specifikacija. Postoji [lokalni POC 0.2.0](../engineering/poc-transport.md), čiji opseg ne pokriva sve zahtjeve ispod.**

> **MASTER RULE — 2026-12-09:** operativni rad dopušten je samo na Barberlandu. Ostale produkcijske stranice i zajedničke hosting postavke ne dirati. Raniji Echosline/Nishman POC koraci u ovom dokumentu nisu aktualna dozvola za izvođenje; vrijedi [AGENTS.md](../../AGENTS.md).

Status: predloženi naziv/dizajn. Isti dodatak kod svakog podržanog WooCommerce partnera. Ne zasebni fork za Frisko/Nishman. Dobavljač s drugim sustavom treba adapter, ne tvrdnju da je WordPress dodatak univerzalan za bilo koji sustav.

## Jednokratno postavljanje

`staging.nishman.hr` predviđen je za test Supplier dodatka s Barberlandom nakon provjere izolacije. [Opseg i prethodne provjere](../project/decisions.md#odobreni-staging-za-pripremu-izdanja-100)

Povezati Hub URL i tenant/supplier identitet sigurnim jednokratnim postupkom. Dodijeliti lokaciju, odobreni asortiman, izvor nabavne cijene i izvor zalihe. Health provjera potvrđuje verziju protokola, sat, HTTPS, komunikaciju u oba smjera i red poslova.

Nema bankovnog API ključa ni centralnog GLS ključa kod partnera. Dobavljač ne mora koristiti Hogarov MyGLS portal ni vidjeti druge kanale.

## Katalog i zalihe

Ovlašteni Hub dobiva samo odobrenu ponudu s mapiranjem jednostavnih i varijabilnih artikala. Ne izlagati cijeli privatni B2B cjenik javnom endpointu. Slike/opisi moraju imati ugovoreno pravo uporabe.

Pratiti promjene zalihe iz svih stvarnih kanala. Slati događaj s revizijom; ponavljati do potvrde. Usklađivanje zalihe ne smije mijenjati prodajne tekstove/cijene na Barberlandu. Pružiti snapshot/paginaciju i oporavak nakon prekida veze.

## Rezervacije bez redovne ručne potvrde

Zahtjev s referencom košarice/narudžbe automatski provjerava: identitet proizvoda, raspoloživu količinu, verziju cjenika, lokaciju i mogućnost pripreme. Ako su uvjeti zadovoljeni, vraća rezervaciju; inače strukturirani stvarni razlog, ne izmišljenu nestašicu radi marže.

Mora štititi isti stock_pool kao partnerov lokalni checkout. Detaljni uvjeti su u [katalogu i zalihama](catalog-inventory.md). Commit ne skida ponovno količinu. Release je idempotentan. Privremene rezervacije imaju rok; committed radni nalog ne smije automatski isteći kao nepredana košarica.

## Radni nalog u WooCommerceu

Potvrđeni smjer: označeni WooCommerce nalog u **standardnom WooCommerce popisu i detalju narudžbe**, s external_hub_order_id, supplier_order_id, warehouse i fulfillment_instruction. Svaka kombinacija tenant + izvorni nalog ima jedinstveni zapis. Osnovna obrada ne zahtijeva zaseban custom ekran.

Kupac na B2B dokumentu je Hogar u modelu preprodaje; krajnji kupac je primatelj dostave samo kada je to potrebno. Interni nalog se ne smije slučajno fiskalizirati kao druga maloprodaja ili poslati kupcu partnerov e-mail.

Ne oslanjati se na samo suppress_email zastavicu: stvarno provjeriti aktivne e-mail, fakturiranje, stock i ERP dodatke kod partnera. Radni nalog mora jasno biti razlučen od njegovih vlastitih maloprodajnih narudžbi.

## Dvije radne upute

| Uputa | Dobavljač vidi/radi |
| --- | --- |
| DIRECT_TO_CUSTOMER | Njegovi artikli, količine, rok pripreme; adresa i nužni kontakt; njegova naljepnica s točnim COD-om; pakira i predaje GLS-u |
| HOLD_FOR_BARBERLAND_PICKUP | Njegovi artikli, količine, tura/termin; priprema odvojeno za Hogar; ne šalje kupcu i ne kreira svoje pouzeće |

U centralnom modelu novac je uvijek za Hogar, ne partnera, bez obzira na fizičku predaju. Poziv „spremno” pokreće transportni adapter na Hubu ili šalje signal njegovu operateru u pilotu.

## Sučelje

Koristiti postojeći Woo order list/detail uz filter/oznaku „Barberland”. Zadržati slike/thumbnailove proizvoda, naziv, SKU, varijantu, količinu, standardne podatke, bilješke i nužnu dostavnu adresu. Dodati jedan jasan Barberland blok: način predaje, izvorni broj, rok, kupčev COD ovog paketa, status i PDF gumb. Ako Woo redovi prikazuju nabavnu/transfernu vrijednost, izričito odvojiti taj iznos od maloprodajnog COD-a; ne generirati naljepnicu iz pogrešnog order_total.

Primarni gumbi: spremno, preuzmi postojeći PDF, odabir A4 početne pozicije 1–4/skupni ispis, prijavi problem, potvrdi predaju ili fizički povrat. Bez prepisivanja GLS forme, ručnog troška pošiljke ili izračuna isplate. Skupni pregled za ture/obračun može biti dodatna stranica; to ne zamjenjuje standardnu obradu narudžbe. Detalji [ispisa](../operations/gls-labels-tracking.md).

Hogarovi kanali Nishman/Echosline imaju isti standardni radni postupak, ali posebne oznake izvora/pravnog odnosa. Nishman nalog iz Barberlanda dobiva `_barberland_origin = barberland` prije prvog relevantnog statusa; time buduća dashboard integracija proviziju usmjerava na 0. Jan u Synesisu učitava Nishmanove Woo narudžbe i ručno izdaje Račun G. Prije pilota provjeri može li Synesis jednoznačno prepoznati kupčev zapis spreman za izdavanje računa. Operativni dobavljački nalog i njegov transferni iznos ostaju odvojeni od kupčeva računa. POC smije ograničeno mijenjati odabranu Echosline Woo količinu i prikazati jasno označene naloge, uz očuvanje redovne prodaje i njezine statistike.

Mjesečni obračun je potpisana/ovjerena projekcija s Huba za njegov supplier_id: razdoblje, prihvaćene stavke, odobrenja, saldo i status isplate. Partner može prijaviti neslaganje; ne smije uređivati Hubove zaključene financijske stavke.

U kandidatu 1.0.0-rc.1 Barberland blok na Woo narudžbi ima korake pakiranja, gumb **Ispiši GLS naljepnicu** s A4 pozicijom 1–4 i gumb **Predano GLS-u** ili **Predano Barberlandu**. Prijava problema i povrata još nije izvedena. [Kandidat](../engineering/pilot-candidate.md#dobavljač-ispisuje-naljepnicu-i-potvrđuje-predaju)

## Iznimke i povrati

Automatski prihvat nije dokaz da čovjek fizički ima artikl. Ako otkrije manjak pri pakiranju, partner prijavljuje točan nedostatak; Hub odlučuje o kupčevoj obradi i zaustavlja slanje gdje još može. Stvarna greška mora biti vidljiva, bez druge ručne potvrde za svaku urednu narudžbu.

Kod povratnog paketa partner potvrđuje primitak i stanje. Odobrenje nabave i povrat količine nisu automatski isti događaj. Oštećenu ili otvorenu robu ne vraćati kao uredno prodajnu samo zato što je logistika returned.

## Sigurnost i održavanje

Capability provjere, provjera potpisa svakog server zahtjeva, ograničenja polja i količina, bez javnih nabavnih cijena. Ključevi po partneru i okruženju. Događaji s kupčevim podacima imaju ograničen pristup i redakciju u logu. Deaktivacija pauzira nove narudžbe na Hubu; ne briše povijest ili zaduženja.

Promjene verzije protokola moraju biti kompatibilne ili uz izričitu migraciju. Ne tražiti od svakog dobavljača ručno rješavanje retry redova; Hub i podrška imaju dijagnostiku.
