# Pilot kupčeva računa i dobavljačkih naloga

Hogar je prodavatelj pod Barberlandom. Za prvi stvarni prolaz predlažemo artikle Hogara s jednog skladišta evidentiranog u Synesisu. Lokalni test simulira dvije otpremne lokacije i prolazi kroz razdvojenu otpremu. [Poslovni model](../business/legal-model.md) · [Pravilo pristupa](../../AGENTS.md)

## Lokalna provjera s tri plus dva komada

U dvije izolirane Woo instalacije potvrdi jednu kupnju s tri komada artikla probnog partnera A i dva komada artikla probnog partnera B. Test očitava spremljene Woo zapise preko WooCommerce CRUD-a. Dvije probne otpremne lokacije predstavljaju odvojene podnaloge. Podaci i cijene su sintetički.

| Zapis | Što treba sadržavati |
| --- | --- |
| Kupčeva Woo narudžba | Svih pet komada po maloprodajnoj cijeni. Ukupno 85,00 EUR. |
| Radni nalog partnera A | Tri komada, 35,70 EUR u sintetičkoj nabavnoj vrijednosti. |
| Radni nalog partnera B | Dva komada, 23,80 EUR u sintetičkoj nabavnoj vrijednosti. |
| Dva probna paketa | Pouzeća od 51,00 i 34,00 EUR. Zbroj mora iznositi 85,00 EUR. |
| Predviđeni izvor za kupčev račun | Originalna Barberlandova narudžba. Obrada računa provjerava se zasebno u Synesisu. |

```sh
python3 tools/test-local-mariadb.py /putanja/do/site /putanja/do/novog-testa --hpos --invoice-boundary
```

Naredba izvršava uobičajenu lokalnu Woo provjeru te dodatno uspoređuje kupčev nalog s oba podnaloga i pouzećima. Zapis o kontroli nalazi se u dijelu `invoice_boundary` datoteke `results/classic-checkout.json`. [Preduvjeti lokalnog okruženja](poc-release.md)

Lokalni prolaz 10. prosinca 2026. potvrdio je sve iznose iz tablice na istoj verziji WooCommercea s oba tipa pohrane narudžbi. Prošla je 51 provjera s uključenim HPOS-om i 56 s klasičnom pohranom, uključujući pet dodatnih provjera simuliranog izvoza zalihe iz ERP-a. Oba prolaza provela su nula produkcijskih zahtjeva.

## Provjera Synesisa prije prve stvarne narudžbe

1. **Odredi ulaz za račun.** Provjeri iz kojeg izvora Hogarova instalacija Synesisa može učitati kupčevu Barberlandovu narudžbu. Zabilježi podržane Woo statuse, mapiranje artikla i upotrebljivu referencu računa. Ako se zadržava postojeća Woo veza, treba odlučiti kako će preko nje stići isključivo kupčev zapis spreman za izdavanje računa. [Pupilla: WooCommerce i Synesis](https://www.pupilla.hr/pdf/eportal.pdf#page=10)
2. **Prođi pregled jednog računa.** U pregledu provjeri sve stavke, količine, kupčeve cijene, pouzeće i ukupni iznos. Provjeri i narudžbu s naplaćenom dostavom od 7 EUR. Prema uputama Pupille, stavka dostave može izostati pri uvozu ako Synesis nema odgovarajuću stavku s tim iznosom. Operativni podnalozi služe pripremi i internom praćenju. [Pupilla: Račun G](https://www.pupilla.hr/wp-content/themes/Synesis/details.php?id=InvoiceGF2) · [Uvoz narudžbi i troškova dostave](https://www.pupilla.hr/pdf/eportal.pdf#page=10)
3. **Prođi pregled razduženja.** Za prvi pilot evidentiraj jedno konkretno skladište i jednu količinu po stavci. Razdvoji provjeru prodaje na dva skladišta, jer Synesisov modul Prodaja veže dokument uz odabrano skladište. Za taj slučaj s knjigovodstvom potvrdi vrstu kupčeva dokumenta i točno jednu skladišnu stavku izlaza za svaki prodani komad. [Pupilla: modul Prodaja](https://www.pupilla.hr/categories/prodaja/)
4. **Odvoji račun, otpremu i doznaku.** Zabilježi koristi li Synesis opciju koja po spremanju računa javlja Woo status completed. GLS broj i stanje paketa vode se zasebno. Za stvarni prolaz prije izdavanja računa trebaju autorizacija, ugovorene cijene, odabrana roba i mjerljiv postupak provjere. [MyGLS pilot](mygls-sandbox-pilot.md)

Dok se provjerava postojeća konfiguracija, dovoljan je anonimizirani prikaz Synesisova prozora za učitavanje Woo narudžbi i postavke automatske promjene Woo statusa. Izostavi API ključeve i podatke kupaca. Ako je automatski uvoz Barberlandova zapisa nedostupan, za pilot provjeri ručni unos iz originalne narudžbe uz njezinu referencu i evidentiraj broj računa na Barberlandu. Uvoz i razduženje u stvarnom Synesisu provjeravaju se zasebno.

Prije uključivanja stvarne zajedničke zalihe treba provjeriti redoslijed rezervacije, izdavanja računa i slanja količine iz Synesisa. Lokalna simulacija pokazala je da izvoz stare apsolutne količine može ponovno učiniti prodani komad dostupnim dok prodaja još nije razdužena u ERP-u. [Pilot i provjera zalihe](poc-mariadb-gls.md)
