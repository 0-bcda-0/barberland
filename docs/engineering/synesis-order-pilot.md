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

Dopunjena HPOS provjera prošla je 54 provjere. Na kupnji od 41 EUR lokalni Woo REST vraća potvrđenu narudžbu pod `on-hold`, dok je upit za `processing` izostavlja. REST nosi 7 EUR dostave odvojeno od ukupnog iznosa, a stavke imaju sintetičke šifre s prefiksom `REMOTE-`. To su podaci koje treba usporediti sa statusima i šiframa robe u ePortalu. Rezultat je u `invoice_rest` u istom izvještaju. Provjera izvršava Woo REST upit unutar lokalnog WordPressa. Prijava iz Synesisa i uvoz Računa G čekaju zaseban prolaz.

## Potvrđeni Nishmanov postupak

1. U Synesisu otvori **ePortal → WooCommerce → Narudžbe**, odaberi razdoblje i status `processing` pa učitaj podatke.
2. Za svaku učitanu narudžbu izradi i spremi **Račun G**. Račun razdužuje Synesisovo skladište.
3. Nakon slaganja narudžbe ručno postavi `completed` u WooCommerceu. Taj korak bilježi završenu obradu u trgovini.
4. Naknadno pokreni ručnu sinkronizaciju zalihe iz Synesisa u WooCommerce.

U postojećem ePortalu odabrano je **Glavno skladište (Veleprodaja)** i grupa za trošak dostave **17 - Usluga**. Slanje samo stanja zaliha je uključeno. Automatsko postavljanje Woo statusa te automatsko slanje zalihe pri izradi računa su isključeni.

## Provjera Synesisa prije prve stvarne narudžbe

Hogar izdaje kupčev račun za Barberlandovu prodaju. Barberlandova narudžba izvor je stavki i iznosa za račun. Za prvi pregled može se ručno prepisati u nacrt Računa G u Hogarovu Synesisu. Ovo je početni predloženi postupak uz postojeću konfiguraciju ePortala. Trenutna veza s nishman.hr služi Nishmanovim kupčevim narudžbama. Echoslineov webshop nema Synesisovu web vezu. Dobavljački podnalozi služe pripremi i isporuci robe.

Jan je odobrio probni uvoz i otvaranje nacrta u produkcijskom Synesisu jer zasebna tvrtka ili kopija baze nije dostupna. Dozvoljeno je po potrebi izraditi probnog klijenta. Granica pokusa je nespremljen Račun G. Na kraju zatvori nacrt bez spremanja ili fiskalizacije i preskoči slanje zalihe.

### Prvi prolaz s ručnim nacrtom

1. Iz probne kupčeve narudžbe preuzmi dvije robne stavke po 17 EUR i dostavu 7 EUR. To su probne cijene. Ukupni iznos je 41 EUR.
2. U Hogarovu Synesisu otvori novi Račun G. Upotrijebi postojeće šifre robe za oba artikla i odaberi pouzeće. Provjeri da nacrt ima ispravne šifre, količinu 1 po artiklu, zasebnu dostavu i isti ukupni iznos.
3. Provjeri ispravan odabir skladišta i zabilježi referencu originalne Barberland narudžbe. Zatvori nacrt bez spremanja. Time se provjerava ručni postupak i sadržaj nacrta. Knjiženje i stvarno razduženje ostaju za zasebni prolaz.

### Zasebna provjera automatskog uvoza ePortalom

Automatski uvoz služi prijenosu podataka kupčeve narudžbe iz Barberlandova WooCommercea. Moguće ga je provjeriti poslije ručnog nacrta.

ePortal traži adresu WooCommercea dostupnu s računala sa Synesisom putem HTTPS-a te potrošački ključ i tajnu. Sadašnji POC sluša samo na lokalnom `127.0.0.1` u razvojnom okruženju. Za ovaj korak treba pripremiti dostupan HTTPS Woo izvor s jednom probnom narudžbom i zasebnim API ključem s ovlašću **Read**. Postojeće Nishmanove vjerodajnice pripadaju postojećoj vezi. Pupilline upute prikazuju jedno polje za URL trgovine. Ako instalacija nudi samo tu konfiguraciju, zasebno dogovori termin i povrat postavki prije privremene izmjene aktivne veze. [Pupilla: ePortal parametri](https://www.pupilla.hr/pdf/eportal.pdf#page=9) · [WooCommerce REST API ključevi](https://woocommerce.com/document/woocommerce-rest-api/)

| Provjera u ePortalu | Očekivani rezultat za probnu kupnju od 41 EUR |
| --- | --- |
| Izvor i status | Originalni broj kupčeve Barberland narudžbe, status `on-hold` |
| Roba | Dva artikla po jedan komad, ukupno 34,00 EUR. Obje Woo šifre mapirane su na probne šifre robe u Synesisu. |
| Dostava i ukupno | Dostava 7,00 EUR kao zasebna stavka, ukupno 41,00 EUR |
| Naplata i račun | Pouzeće, jedan nacrt kupčeva računa |

1. **Učitaj originalnu kupčevu narudžbu.** Na vezi odabranoj za probni pristup Barberlandu filtriraj `on-hold` i razdoblje probne kupnje. Po Woo broju pronađi jedan kupčev zapis. [Pupilla: WooCommerce i Synesis](https://www.pupilla.hr/pdf/eportal.pdf#page=10)
2. **Prođi pregled jednog računa.** U pregledu provjeri sve stavke, količine, kupčeve cijene, pouzeće i ukupni iznos. Provjeri i narudžbu s naplaćenom dostavom od 7 EUR. Prema uputama Pupille, stavka dostave može izostati pri uvozu ako Synesis nema odgovarajuću stavku s tim iznosom. Operativni podnalozi služe pripremi i internom praćenju. [Pupilla: Račun G](https://www.pupilla.hr/wp-content/themes/Synesis/details.php?id=InvoiceGF2) · [Uvoz narudžbi i troškova dostave](https://www.pupilla.hr/pdf/eportal.pdf#page=10)
3. **Zaključi pregled.** Zabilježi rezultat provjere i zatvori nacrt bez spremanja. Ovom provjerom potvrđujemo uvoz i popunjavanje polja. Knjiženje, razduženje i ponašanje nakon slanja količine provjeravaju se u zasebnom prolazu nakon odobrenja.

## Provjera nakon odobrenja izdavanja računa

- Kreni s jednim konkretnim skladištem. Za slučaj s dva skladišta s knjigovodstvom potvrdi vrstu dokumenta i po jedan skladišni izlaz svakog prodanog komada. [Pupilla: modul Prodaja](https://www.pupilla.hr/categories/prodaja/)
- Poveži broj stvarno izdanog Računa G s originalnom kupčevom narudžbom. Provjeri tu vezu pri sljedećem učitavanju jer fakturirana narudžba može ostati u filtru prije ručnog zatvaranja. Status otpreme i doznaku pouzeća prati zasebno. [MyGLS pilot](mygls-sandbox-pilot.md)

Prije uključivanja stvarne zajedničke zalihe treba provjeriti redoslijed rezervacije, izdavanja računa i slanja količine iz Synesisa. Lokalna simulacija pokazala je da izvoz stare apsolutne količine može ponovno učiniti prodani komad dostupnim dok prodaja još nije razdužena u ERP-u. [Pilot i provjera zalihe](poc-mariadb-gls.md)
