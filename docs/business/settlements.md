# Novac, dostava i mjesečni obračuni

Status: potvrđene poslovne namjere + predložena provedba. [Pravni model](legal-model.md) preprodaje korisnik je potvrdio; konkretni ugovori/knjigovodstvena provedba slijede. Svi primjeri su ilustracije konačnih novčanih iznosa, bez zasebnog izračuna PDV-a; ostatak nije neto dobit.

## Pet odvojenih uloga

Za svaku pošiljku spremiti: zakonskog prodavatelja; vlasnika robe/izvora; fizičkog pakiratelja i mjesto prikupa; ugovornog platitelja dostave; primatelja novca od kupca. Dodati potvrđenu adresu povrata. Frisko može pakirati, Hogar plaćati GLS i primati pouzeće, a Barberland biti prodajni kanal Hogara.

shipment_mode ne određuje payment_recipient. customer_shipping_charge ne određuje carrier_invoice. „Pošiljatelj” na naljepnici ne koristiti kao jedini identifikator pravne osobe za knjiženje.

## Primarni smjer: Hogarov GLS i centralni priljev

Preduvjet je GLS potvrda Hogarova ugovora, usluga i pristupa. Partner ne prepisuje stvarni trošak paketa niti radi mjesečne izračune ručno.

| Događaj: prodaja mašinice | Iznos | Evidencija |
| --- | ---: | --- |
| Kupac plaća pouzeće | 100,00 | Dug kupca, vezan na pošiljku |
| GLS zaprimi novac od kupca | 100,00 | Potraživanje prema dostavljaču; još nije bankovna uplata |
| GLS doznači Hogaru | 100,00 | Zatvaranje potraživanja prema dostavljaču, ako nema odbitaka |
| Nabavna obveza prema Frisku | 70,00 | Zasebna obveza po ugovoru/računu |
| Interni standard izlaznog paketa | 7,00 | Barberlandova planska ili interna logistička stavka |
| Ostatak nakon nabave i standarda | 23,00 | Upravljački rezultat prije drugih troškova |

Kod Hogarova ugovora **ne umanjuj Friskovih 70 za 7 EUR**. Frisko nije platio prijevoz. GLS račun pripada Hogaru. Promjena stvarnog GLS računa s 6,20 na 8,10 ne mijenja dogovorenu nabavu niti zahtijeva partnerov unos.

Ako kupac dodatno plati 7 EUR dostave: naplata je 107, nabava ostaje 70, standard je 7, ilustrativni ostatak 30. Ovaj primjer prikazuje mehaniku naknade; prema zadanoj politici roba 100 ima besplatnu dostavu. Kupčevu naknadu ne odbijaj dvaput od troška. Ako roba prema važećem pravilu prelazi prag besplatne dostave, ne dodavati 7.

## Fiksnih 7 i stvarni GLS račun

- 7 EUR je početni standard po stvarnom izlaznom paketu kupcu, ne po artiklu, brendu ili dobavljačkoj narudžbi.
- Standard je verzioniran i spremljen na narudžbi. Kasnija promjena postavke ne mijenja stare obračune.
- U centralnom modelu standard je interna projekcija/troškovna alokacija Barberlanda. Stvarni GLS račun ostaje zasebna Hogarova knjigovodstvena obveza.
- Financijski izvještaj razlikuje planski doprinos, partnerove obveze, stvarne doznake i stvarni ukupni GLS trošak. Ne zbrajati planski standard i isti stvarni račun kao dva eksterna troška.
- Razliku planskog standarda i stvarnog troška Hogar analizira ukupno po razdoblju/kanalu, bez rada dobavljača po paketu.
- Za povratnu vožnju kod nepreuzimanja nije potvrđeno da je pokrivena istim iznosom. Potreban je zaseban standard povrata ili centralno knjižen stvarni trošak. Ne pretpostaviti 7 pokriva odlazak i povrat.
- Treba odabrati je li postavka 7 EUR bruto/neto. Prag odluke koristi usporedive osnovice, ne bruto prihod protiv neto nabave.

## Ako kasnije partner koristi vlastitu dostavu i prima novac

Ovo je sekundarni adapter, ne nužan dio početnog centralnog GLS modela. Pretpostavka za tablicu: Hogar snosi ugovorenu fiksnu naknadu partneru za izlazni paket 7 EUR; partner preuzima odstupanja vlastitog stvarnog troška kako ugovor odredi.

| Slučaj, roba 100 / nabava 70 | Partner naplati | Partneru pripada nabava + fiksna dostava | Partner šalje Hogaru |
| --- | ---: | ---: | ---: |
| Besplatna dostava kupcu | 100 | 77 | 23 |
| Posebna ilustracija: kupac plaća dodatnih 7 dostave | 107 | 77 | 30 |

Kod drugog retka partner prvo koristi naplaćenih 7 za svoju dostavu. Iz Barberlandove razlike nadoknađuje se još 0; ne dodatnih 7. Time je ispunjena korisnikova želja da se partneru prioritetno pokrije njegov trošak, bez darovanja dodatnih 7 preko već pokrivenih 7.

Ako je partner samo pakirao pod Hogarovim GLS-om, nema ovu automatsku naknadu 7. Dodatna naknada za pakiranje može postojati samo ako je posebno ugovorena i nije još dogovorena.

## Mješovita košarica, centralna naplata

| Stavka | Kupac | Nabava |
| --- | ---: | ---: |
| Frisko mašinica | 100 | 70 |
| Vanjski partner B proizvod | 50 | 35 |
| Ukupno | 150 | 105 |

Jedan zajednički paket: standard 7, ostatak 38 prije troška skupljanja/pakiranja. Dva izravna paketa: standard 14, ostatak 31. Ako je dovoljno prema konfiguriranom minimalnom doprinosu, mogu ići izravno; nema razloga automatski uvoditi skupljanje. Nijedan od ovih iznosa nije potvrđena stopa stvarnih artikala.

## Raspodjela pouzeća na više paketa

U početku nema drugih plaćanja. Za svaki paket: cod = dodijeljena maloprodajna vrijednost stavki + dodijeljen dio kupčeve dostave. Nabavna vrijednost nije iznos koji se stavlja na naljepnicu kupcu.

Invarijanta: zbroj cod svih aktivnih paketa = otvoreni iznos naplate narudžbe, uz evidentirane već plaćene/otkazane dijelove. Dostavu kupcu naplatiti ukupno samo jednom po zadanoj politici, ne 7 EUR svakom dobavljaču.

Ilustracija robe 20 + 10, kupčeva dostava 7: prvi paket 27, drugi 10, ukupno 37. Nisu to 37 + 37. Primjer demonstrira naplatu, ne isplativost slanja tako male košarice.

Predložena deterministička raspodjela: ako neki partner koristi svoj ugovor i plaća slanje, kupčevu dostavnu naknadu prvo dodijeliti tim paketima do njihove fiksne naknade, uz stabilan redoslijed; ostatak na centralni paket. U potpuno centralnom GLS modelu sav prihod dostave ide Hogaru, a raspored po paketima služi jednoznačnoj naplati. Raspodjela se zaključava pri izradi naljepnice i ne mijenja ovisno o redoslijedu stvarne dostave.

## Evidencija obveze nije isto što i raspoloživa isplata

Lokalni POC 0.8.0 ima centralni uvoz probne doznake iz normaliziranog CSV-a. Po paketu evidentira potvrđeni bruto, odbitak i neto iznos. Zbroj neto iznosa mora odgovarati doznaci. Status paketa, nabavna obveza i odobrenje isplate ostaju zasebni zapisi. [Format i provjere](../engineering/verification-0.8.0.md#probne-doznake)

1. Nabavna obveza nastaje prema ugovoru i dokumentu, ne proizvoljno klikom dodatka.
2. Primitak novca prati se po paketima iz doznake/referenci, uz moguć zbirni bankovni iznos za više kanala Hogara.
3. Predložena ugovorna politika je uključivanje isporučenih i potvrđeno naplaćenih stavki u redovni obračun isplate. To ne smije potajno produžiti već ugovoreno dospijeće računa; prenijeti kao otvoreno pitanje ugovora.
4. Isplate su predložene i odobravaju se; generiranje obračuna nije bankovna uplata.
5. Za centralni GLS plaća se partneru nabava; za naplatu kod partnera računa se razlika u drugom smjeru.
6. Zaključani obračun ima razdoblje, verziju, sažetak stavki, dokumente i potvrdu isplate. Kasne promjene su novi događaji/korekcije.

## Jedna logika za oba smjera

Predloženi znak: pozitivan neto saldo znači Hogar duguje vanjskom partneru.

saldo = nabavna obveza + ugovorene naknade partneru - novac koji je partner prikupio za Hogar - odobrenja nabave - već izvršene isplate partneru + već primljene uplate partnera + ostale potpisane korekcije.

Primjer centralno: 70 + 0 - 0 = +70. Partner naplaćuje bez kupčeve dostave: 70 + 7 - 100 = -23. Partner naplaćuje uz kupčevih 7: 70 + 7 - 107 = -30.

Ilustracija razdoblja: deset partnerovih naplata po -23 i pet centralnih prodaja po +70 daje -230 + 350 = +120; Hogar plaća partneru 120. Pravno dopušteno zatvaranje/prebijanje i dokumente treba dogovoriti. Ne razvrstavati rezultat po oznaci brenda nego po stvarnoj pravnoj osobi.

## Nepreuzimanje, djelomična isporuka i povrat

- Jedan paket nije preuzet: kupac nije platio, nema izmišljene doznake. Trošak izlaska i povrata snosi Barberland prema korisnikovoj odluci. Robu vratiti na ugovorenu povratnu adresu.
- Kada vanjski partner zaprimi robu natrag, treba potvrditi stanje i odobrenje/storno nabave prema ugovoru. Do tada ne proglasiti financijski saldo nulom niti automatski vratiti prodajnu zalihu.
- Kod objedinjavanja povrat dolazi Hogaru: roba vanjskog partnera fizički je kod Hogara dok se ne odluči o povratu partneru ili drugoj ugovorenoj obradi. To stvara ostatak zalihe iako se početno ne nabavlja lager unaprijed.
- Dva paketa, jedan plaćen: otkazuje se/korigira neisporučeni dio. Ne otkazati cijelu narudžbu ni stornirati kupnju već preuzetog paketa.
- Povrat nakon isplate: kupčev povrat novca, partnerovo odobrenje nabave i nova isplata/kompenzacija tri su zasebna događaja. Originalni obračun ostaje zaključan.
- U sporu ili kod oštećenja postoji interna iznimka, ne automatsko brisanje obveze. Partnerova odgovornost za grešku pakiranja nije ista kao obični trošak nepreuzimanja.

## Hogarovi interni kanali

Nishman/Echosline mogu imati internu transfernu vrijednost za praćenje Barberlanda. Ako je isti Hogar, nema vanjskog duga ili isplate Hogaru samome sebi. Jedna vanjska prodaja ne smije dvaput povećati prihod kroz dvije WooCommerce narudžbe.

Za management: poseban kanal BARBERLAND, troškovni centar, početno stanje, nabava/transferi, dostavne projekcije i razlike, povrati, pripadajući dio zajedničkog GLS računa. Potrebne su oznake na referencama paketa čak i kada GLS/banka dostave zajednički izvještaj za sve Hogarove brendove.

## Mjesečni prikaz partneru

Broj njegovih narudžbi i isporučenih artikala; nabavna vrijednost; storna/odobrenja; ugovorene naknade dostave samo ako ih je on financirao; njegove prikupljene naplate samo u sekundarnom modelu; preneseni saldo; prethodne isplate; iznos za isplatu; datum/rok; status obračuna; poveznice na njegove dokumente. Ne prikazivati tuđe proizvode, ukupnu zaradu Hogara ili bankovne tajne.

Ne zahtijevati od partnera mjesečno ponovno tipkanje svih stavki. Automatski sažetak uz mogućnost prijave neslaganja i izvoz za knjigovodstvo. Točan dan obračuna, prigovorni rok i uvjeti isplate još nisu određeni.

## Odvojeni dobavljački centri i podjela vodstva

Nishman i Echosline imaju vlastiti supplier_id/profitni centar i uobičajenu operativu, premda pravno pripadaju Hogaru. Njihova interna transferna vrijednost nije vanjski račun ili druga naplata. Barberlandov raspoloživi rezultat dijele Ivan i Jan 50/50; detalji u [podjeli](management-shares.md). Nishman izvorna Barberland narudžba ima 0 dodatne Nishman provizije Janu, uz njegovih 50 % na Barberlandu.

Kupčeva dostava sada je potvrđeno 7 EUR ukupno, besplatna kada roba prelazi 40 EUR. Na točno 40 POC doslovno naplaćuje 7, označeno za konačnu potvrdu. Primjeri s robom 100 i dodanom dostavom su samo računovodstvene ilustracije posebne naknade, ne zadano checkout pravilo.

## Naknadno potvrđena management raspodjela

Robna razlika nije konačni iznos za isplatu osobama. Najprije kupčev prihod dostave i zajednički troškovi/korekcije daju raspoloživu osnovicu, zatim 50/50 Ivan/Jan. Eventualna naknada Hogaru/Zoranu ide samo iz Janova dijela nakon podjele, bez drugog zajedničkog terećenja. Kod Nishmana robna razlika odgovara Standard Commission izračunu 3S/7 u referentnom kodu; interna transferna vrijednost predloženo je S-C, bez vanjske fakture samome sebi i bez dodatne Janove Nishman provizije. [Detaljna pravila](management-shares.md).
