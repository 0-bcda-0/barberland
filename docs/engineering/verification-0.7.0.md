# Barberland 0.7.0

Barberland i tri simulirana dobavljača koriste četiri odvojene WooCommerce instalacije i baze. Testna klasična blagajna prihvaća pouzeće. Hub šalje svakom dobavljaču njegov dio košarice, a dobavljači rezerviraju i razdužuju količinu kroz WooCommerce. Otkaz prije simulirane predaje vraća količinu koja pripada otkazanoj kupnji.

## Pokretanje

Pripremi sanitiziranu lokalnu mapu `site` prema [uputama za lokalnu blagajnu](poc-release.md). Pokreći jedan skup u istom mrežnom prostoru. Hub koristi port 9447, a dobavljači 9448, 9449 i 9450. Svaki dobavljač ima vlastiti ključ i njegov katalog sadrži samo njegove artikle. Red poslova radi kroz WooCommerce Action Scheduler.

```sh
python3 tools/test-local-mariadb.py /putanja/do/site /putanja/do/legacy-testa \
  --split-suppliers --invoice-boundary --erp-replay
python3 tools/test-local-mariadb.py /putanja/do/site /putanja/do/hpos-testa \
  --split-suppliers --invoice-boundary --erp-replay --hpos
python3 tools/test-local-mariadb.py /putanja/do/site /putanja/do/demo-kopija \
  --split-suppliers --serve
```

Prve dvije naredbe stvaraju svježe baze, provjeravaju klasičnu Woo blagajnu uz klasično i HPOS spremište te gase kopije. Radni nalog identificira se parom dobavljača i njegova Woo ID-ja. Woo ID-jevi mogu biti jednaki na dvjema različitim instalacijama. Odbija se katalog koji vraća stariju reviziju bilo kojeg izvora. Uloge na stvarnom hostingu ostaju izvan ovih naredbi.

Za cijenu robe od 85 € s pet komada test provjerava jednu kupčevu Woo narudžbu, dva dobavljačka naloga po internim oglednim cijenama i dva paketa od 51 € i 34 € pouzeća. Izravni dobavljač dobiva adresu i kontakt za dostavu u standardnom Woo nalogu. Podnalog za preuzimanje ima nula eura pouzeća i nema kupčevih podataka. Primatelj i naplata na paketu ostaju odvojeni od vrijednosti dobavljačeva naloga.

Rezultati pokretanja nalaze se u [izvještaju 0.7.0](../../reports/poc-0.7.0.json).

## Veza kataloga 0.2.0

Isti ZIP instalira se na Barberland i na dobavljačev WooCommerce. Na Barberlandu se unosi jedna adresa dobavljača po vezi. Obje strane moraju imati istu 0.2.0 verziju za osvježavanje zalihe. Postavke su pod **WooCommerce → Barberland katalog**.

Na `barberland.hr` potvrđena je aktivacija 0.2.0 i otvaranje administratorskog ekrana. Povezivanje dobavljača i periodično očitavanje u postavkama su isključeni.

1. Na obje strane unose se isti zasebni ključ od 64 heksadecimalna znaka i isti parovi `Woo ID:SKU` ili `Woo ID:EAN`. Probno izdanje podržava do tri proizvoda u jednoj vezi.
2. Na Barberlandu **Uvezi u skice** kopira opis, kratki opis, cijenu i glavnu sliku objavljenog jednostavnog proizvoda ili konkretne varijacije. Ponovljeni puni uvoz osvježava iste skice. Za svakodnevno očitavanje koristi se zasebna radnja.
3. **Osvježi samo izvornu zalihu** čita količinu i status iz izvornog WooCommercea. Uključivanjem opcije periodično očitavanje pokreće isti posao otprilike svakih 15 minuta putem Action Schedulera. Stražnji red na web-mjestu mora raditi da se održava taj raspored.
4. Zadnje očitanje i eventualna greška vidljivi su na istom ekranu. Artikl kojim Woo brojčano ne upravlja ostaje označen bez brojčane količine. Količina i status evidentiraju se uz mapiranje izvora. Ta količina još ne otvara kupnju jer dodatak za katalog nema pravo rezervacije.

Automatizirani testovi provjeravaju potpis, ograničenje odabranih stavki, slike i skice, uvoz bez duplikata, neovisno očitanje zalihe, zaštitu uređenog proizvoda i ponašanje nakon neuspjelog očitanja. Za provjeru se koristi lokalni HTTP. Produkcijska konfiguracija traži HTTPS na obje strane.

```sh
python3 tools/test-catalog-bridge.py /putanja/do/legacy-testa --php /putanja/do/php --mariadb-base /putanja/do/mariadb
python3 tools/test-catalog-bridge.py /putanja/do/hpos-testa --php /putanja/do/php --mariadb-base /putanja/do/mariadb
```

## Prije stvarne prodaje

| Područje | Provjereno | Preostali uvjet |
| --- | --- | --- |
| Woo dobavljači | Potpisani HTTP između izoliranih instalacija, zasebne baze, ključevi i nalozi | Konfiguracija stvarnih dobavljača, ugovorene cijene, ovlašteni artikli i provjera njihovih postojećih Woo dodataka |
| Nishman i Synesis | Stari apsolutni ERP upis u lokalnom testu ponovno učini prodani komad dostupnim | Uskladiti zaduženja tako da Synesisova objava količine uključi otvorene Woo prodaje prije izlaganja robe drugom kanalu |
| GLS | Simulirani paketi i naljepnice, simulirani tracking i zasebno stanje naplate | Stvarni MyGLS API, postojeća naljepnica bez dupliciranja i potvrđena COD referenca u doznaci |
| Kupac i obračun | Puni otkaz prije predaje, iznosi po paketu i potvrda na izvornom Woo nalogu | Djelomični otkaz i povrat, račun samo jednom, usklađenje doznačenog pouzeća, mjesečna salda i konačni obračuni |

Hub i Supplier 0.7.0 i dalje se aktiviraju samo na pripremljenim lokalnim kopijama. ZIP veze kataloga služi kontroliranom čitanju proizvoda. Stvarne Echosline i Nishman instalacije uvodi Jan kad pripadajući dodaci budu spremni.
