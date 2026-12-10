# Kontrolirana proba na Barberlandu

**Barberland — probne narudžbe** uvodi administratorski tok s privatnim probnim artiklima i odvojenom dobavljačkom zalihom. Namijenjen je instalaciji `barberland.hr`. Lokalna provjera dopuštena je na izričito označenoj razvojnoj kopiji. Dodaci Hub i Supplier za lokalni par i dalje služe provjeri stvarne komunikacije između dviju WooCommerce instalacija.

## Instalacija i proba

1. U repozitoriju pokreni `python3 tools/build-plugins.py`. Za Barberland koristi `artifacts/barberland-site-pilot-0.1.2.zip`.
2. Na `barberland.hr` u WordPressu otvori **Dodaci → Dodaj dodatak → Prenesi dodatak**, učitaj ZIP i aktiviraj ga.
3. Otvori **WooCommerce → Barberland proba** i klikni **Pripremi probne artikle**. Nastaje pet privatnih artikala s prefiksom `BL-SITE-`.
4. Odaberi po jedan **POC vosak A** i **POC četka B**. Nakon klika na **Kreiraj probnu narudžbu** očekuj dva dobavljačka podnaloga i jedan objedinjeni paket, s **34,00 € robe + 7,00 € dostave = 41,00 € pouzećem**. Probna količina oba artikla treba pasti sa 100 na 99.
5. Klikni **Otkaži probnu narudžbu**. Provjeri stanje **Otkazana** i povrat obje probne količine na 100.

## Što potvrđuje svaki način rada

- Proba sprema kupčev Woo nalog i povezane dobavljačke podnaloge preko WooCommerce CRUD-a s vlastitim probnim statusima. Nalozi su izuzeti iz Woo analitike dok je dodatak aktivan.
- Dnevnik dodatka potvrđuje referencu prije Woo upisa. Zasebna blokada serijalizira probne radnje. Ako upis podnaloga vrati grešku, poznati probni nalozi poništavaju se kroz WooCommerce prije puštanja rezervacije. Ako stanje upisa nije poznato, referenca ostaje u prekinutoj obradi radi pregleda zapisa. Kod otkaza potvrđuju se Woo statusi pa se vraćaju probne količine.
- Probni zapisi iz izdanja 0.1.1 ostaju čitljivi kao simulacije u evidenciji dodatka. Pozadinski poslovi stvarnog dobavljača, MyGLS, Synesis i javna naplata imaju zasebne provjere. Radnje probe odbijaju WordPress HTTP, WordPress e-poštu i Woo webhookove za vrijeme izvođenja obrasca.

Integracijska provjera u `tests/site-pilot.php` koristi lokalne Woo tablice s MyISAM-om u oba načina pohrane narudžbi. Paket 0.1.2 prošao je po 58 provjera za klasičnu pohranu i HPOS. Obuhvaćeni su stvarni Woo zapisi, ponovljeni zahtjev, oporavak nakon greške pri upisu podnaloga i provjera vrste tablica prije i nakon pokusa.

## Rezultat na Barberlandu — 10. prosinca 2026.

- Aktivirana je verzija 0.1.1. U WooCommerceu je provjereno svih pet privatnih artikala s prefiksom `BL-SITE-`.
- Hosting je prijavio najmanje jednu tablicu izvan InnoDB-a. Proba je dovršena u evidenciji dodatka. Potvrđena su dva simulirana dobavljačka podnaloga i jedan objedinjeni paket od 41,00 EUR. Obje probne količine pale su sa 100 na 99 i po otkazu se vratile na 100. Zapis je ostao u stanju **Otkazana**.
- Lokalna MariaDB provjera paketa 0.1.1 prošla je po 41 provjeru s klasičnom pohranom i HPOS-om. Na hostingu je time potvrđen simulacijski način. Izravan upis Woo narudžbi na hostingu i stvarne dobavljačke veze ostaju zasebne provjere.

## Izravan Woo upis u izdanju 0.1.2

- Na Barberlandu je potvrđena postojeća klasična pohrana narudžbi. Paket 0.1.2 izvodi probu preko WooCommerce API-ja uz postojeće tablice i MyISAM.
- Administratorski obrazac napravio je kupčev Woo nalog i dva povezana probna podnaloga. Na standardnom Woo ekranu provjereni su dvije stavke robe za ukupno 34,00 EUR i dostava od 7,00 EUR. Obje probne količine pale su sa 100 na 99, a nakon otkaza vratile se na 100. Na standardnom Woo popisu sva tri zapisa imaju status **Barberland proba otkazana**.
- Dobavljački podnalozi iz ove probe spremljeni su na Barberlandu. Slanje podnaloga na zaseban webshop, javna blagajna na hostingu i stvarni prijevoz provjeravaju se zasebno.
