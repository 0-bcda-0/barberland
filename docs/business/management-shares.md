# Ivan i Jan — podjela Barberlandova rezultata 50/50

Potvrđeno: Ivan i Jan dijele Barberlandov rezultat nakon zajedničkih troškova 50 % / 50 %. Eventualnu naknadu Hogaru/Zoranu zasad snosi **Jan iz svojeg dijela**, poslije podjele. Ne tereti Ivana niti automatski umanjuje zajedničku osnovicu. Pravna osnova i porezni tretman stvarnih isplata ostaju zasebni od ovog poslovnog dogovora.

## Osnovica i redoslijed

1. Izračunati dogovorenu robnu razliku: prodajna vrijednost robe kupcu minus nabavna ili interna transferna vrijednost. Vanjski cjenici još nisu ugovoreni.
2. Dodati kupčev prihod dostave i odbiti zajedničke troškove: standard izlaznih paketa, dogovorene rute/pakiranje, povrate/nepreuzimanja, marketing i druge odobrene stavke. Ne knjižiti isti standard i stvarni GLS račun kao dva puna troška.
3. Preostali dogovoreni rezultat podijeliti 50/50.
4. Zasebnu dogovorenu naknadu Hogaru/Zoranu teretiti isključivo Janovu dijelu. Iznos, osnova i vrijeme primjene nisu potvrđeni; ne izmišljati postotak.

Potvrda korisnika na izričit upit: **najprije zajednički troškovi, zatim 50/50**. To zamjenjuje otvoreno pitanje dijeli li se robna razlika prije troškova. Porezne osnovice, rezerve, pojedine kategorije troškova i način pravne isplate još treba urediti. Negativan rezultat ne prikazivati kao pozitivno raspoloživu isplatu; pravilo njegova prijenosa/financiranja još nije određeno.

## Nishman: Standard Commission je ulaz Barberlanda

Korisnik definira da zarada na Nishman proizvodima odgovara iznosu koji bi za tu prodaju bio **Standard Commission** u postojećem Nishman dashboardu. Taj iznos pripada Barberlandovoj osnovici, a ne dodatnoj proviziji Janu na Nishmanu. Za ovu prodaju Nishmanov `Commission to Pay` ostaje 0; na Barberlandu se nakon zajedničkih troškova rezultat dijeli Ivanu i Janu.

Pregledani referentni kod `WSD_Commission_Service` na commitu `378e9261c00af642e09b3794ab9bebc2c998448a` računa:

```text
V = S / 1,4
C = (S - V) + 20 % × V = 3/7 × S
```

S je vrijednost proizvoda, bez dostave. Postojeći dashboard zbraja stavke s porezom nakon evidentiranih refundacija. C je približno 42,857143 % od S, **nije 30 %**. Referentni kod nije dokaz instalirane verzije; prije stvarnog rada usporediti deploy i potvrditi dosljedne porezne osnovice.

Predložena provedba: izračunati C na stvarnoj prodajnoj vrijednosti Nishman stavki na Barberlandu, po verzioniranom pravilu i snapshotu narudžbe. Interna zadržana vrijednost je S - C; nije potvrđeni fizički nabavni trošak niti vanjski račun Hogara sebi. Ako se Barberlandova cijena razlikuje od Nishmanove, potvrditi ovu referentnu osnovicu prije komercijalnog uključivanja. Ne računati C nad nižim lokalnim transfernim iznosom niti prenositi tuđu mjesečnu komisiju/marketing.

Ilustracija S=100,00: C≈42,86; interna zadržana vrijednost≈57,14. Jedan besplatni izlazni paket od 7,00 ostavlja 35,86 prije drugih troškova; Ivan 17,93, Jan 17,93. Ako je zasebna Janova naknada Hogaru 5,00 (samo ilustracija), Ivan ostaje 17,93, Janov dio je 12,93, naknada 5,00. Naknada se ne odbija drugi put od zajedničkog rezultata.

Echosline nema automatski istu formulu. Njegovu internu transfernu vrijednost treba posebno dogovoriti; do tada POC koristi jasno označene ilustracije.

## Tri različita prikaza

| Pokazatelj | Značenje |
| --- | --- |
| Procijenjeni udio | Projekcija iz narudžbi, robne razlike i troškovnih standarda; još nije slobodan novac |
| Potvrđeno raspoloživo | Odobreni rezultat razdoblja nakon naplate, obveza, zajedničkih troškova, korekcija i dogovorene rezerve |
| Isplaćeno / preostalo | Stvarna evidentirana isplata i saldo osobe; nije klik za generiranje obračuna |

Prikazati robnu razliku, zajedničke troškove, osnovicu 50/50, Ivanov dio, Janov dio prije naknade, zasebnu Janovu naknadu i njegov preostali saldo. Evidentirati kome je naknada stvarno podmirena i po kojoj osnovi; ne provoditi automatsku bankovnu isplatu. Ako naknada premaši Janov dio, pokazati nepokriveni saldo bez tihog terećenja Ivana.

Kod centnog ostatka koristiti deterministički prijenos/poravnanje po razdoblju, ne davati uvijek istoj osobi dodatni cent po narudžbi. Računati decimalno/u centima, s dokumentiranim trenutkom zaokruživanja; ne kopirati binarne floatove iz referentnog koda u novi novčani model.

## Sprječavanje dvostruke provizije i prihoda

Nishmanov izvorni nalog ide u **Barberland Sales**, uz 0 dodatne Nishmanove provizije. Izvor nadjačava VIP/Bundle i Count as Standard. Standard formula služi izračunu Barberlandove robne razlike u zasebnoj evidenciji; ne vraća lokalni nalog u commissionable Standard bucket.

Nishman/Echosline su zasebni operativni dobavljači, ali isti Hogar ne izdaje račun sebi niti ista maloprodaja postaje dva vanjska prihoda. Njihova lokalna transferna vrijednost nije nužno Barberlandova maloprodajna vrijednost.

## Ovlasti

Ivan/Jan vide svoj kanal i podjelu; Zoran/financije usklađuju pravne obveze, knjiženje i stvarne isplate. Detalji naknade Hogaru, poreza, razdoblja, rezervi i negativnog salda trebaju potvrdu prije stvarnog obračuna, bez ponovnog otvaranja već dogovorenog omjera i tereta Janove naknade.
