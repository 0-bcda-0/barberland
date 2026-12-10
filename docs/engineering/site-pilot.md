# Kontrolirana proba na Barberlandu

**Barberland — probne narudžbe** uvodi administratorski tok s privatnim probnim artiklima i odvojenom dobavljačkom zalihom. Namijenjen je instalaciji `barberland.hr`. Lokalna provjera dopuštena je na izričito označenoj razvojnoj kopiji. Dodaci Hub i Supplier za lokalni par i dalje služe provjeri stvarne komunikacije između dviju WooCommerce instalacija.

## Instalacija i proba

1. U repozitoriju pokreni `python3 tools/build-plugins.py`. Za Barberland koristi `artifacts/barberland-site-pilot-0.1.1.zip`.
2. Na `barberland.hr` u WordPressu otvori **Dodaci → Dodaj dodatak → Prenesi dodatak**, učitaj ZIP i aktiviraj ga.
3. Otvori **WooCommerce → Barberland proba** i klikni **Pripremi probne artikle**. Nastaje pet privatnih artikala s prefiksom `BL-SITE-`.
4. Odaberi po jedan **POC vosak A** i **POC četka B**. Nakon klika na **Kreiraj probnu narudžbu** očekuj dva dobavljačka podnaloga i jedan objedinjeni paket, s **34,00 € robe + 7,00 € dostave = 41,00 € pouzećem**. Probna količina oba artikla treba pasti sa 100 na 99.
5. Klikni **Otkaži probnu narudžbu**. Provjeri stanje **Otkazana** i povrat obje probne količine na 100.

## Što potvrđuje svaki način rada

- Ako Woo tablice podržavaju InnoDB transakciju, proba sprema kupčev Woo nalog i povezane dobavljačke podnaloge s vlastitim probnim statusima. Nalozi su izuzeti iz Woo analitike dok je dodatak aktivan.
- Ako proba utvrdi netransakcijsku tablicu, spremi kupčev probni zapis i simulirane podnaloge u evidenciju dodatka. Taj način potvrđuje izračun, rezervaciju i otkaz na hostingu. Izravan upis probnih Woo narudžbi traži transakcijsku pohranu.
- Pozadinski poslovi stvarnog dobavljača, MyGLS, Synesis i javna naplata imaju zasebne provjere. Radnje probe odbijaju WordPress HTTP, WordPress e-poštu i Woo webhookove za vrijeme izvođenja obrasca.

Na lokalnim MariaDB kopijama proba se izvršava s klasičnom pohranom i HPOS-om. Integracijska provjera je u `tests/site-pilot.php`. Namjerno provocirani kvar pri upisu podnaloga provjerava povrat kupčeva naloga i probne rezervacije, a netransakcijska tablica aktivira spremanje u odvojenu evidenciju.

## Rezultat na Barberlandu — 10. prosinca 2026.

- Aktivirana je verzija 0.1.1. U WooCommerceu je provjereno svih pet privatnih artikala s prefiksom `BL-SITE-`.
- Hosting je prijavio najmanje jednu tablicu izvan InnoDB-a. Proba je dovršena u evidenciji dodatka. Potvrđena su dva simulirana dobavljačka podnaloga i jedan objedinjeni paket od 41,00 EUR. Obje probne količine pale su sa 100 na 99 i po otkazu se vratile na 100. Zapis je ostao u stanju **Otkazana**.
- Lokalna MariaDB provjera paketa 0.1.1 prošla je po 41 provjeru s klasičnom pohranom i HPOS-om. Na hostingu je time potvrđen simulacijski način. Izravan upis Woo narudžbi na hostingu i stvarne dobavljačke veze ostaju zasebne provjere.
