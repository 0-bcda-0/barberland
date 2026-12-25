# Upute za rad na Barberlandu

## MASTER RULE — SAMO BARBERLAND

**Izričita korisnikova uputa od 2026-12-09: „NEMOJ DIRATI NISTA STA NIJE BARBERLAND JER TO SU SVE PRODUKCIJSKE STRANICE.”**

- Dopušten operativni cilj je samo `barberland.hr`, njegova potvrđena instalacija, pripadajuća baza i Barberland repozitorij.
- Na zajedničkom hostingu ne otvarati ni mijenjati druge instalacije, njihove konfiguracije, baze, podatke kupaca, narudžbe, zalihe, dodatke, teme, cronove ili datoteke. Nishman, Echosline i sve ostale stranice izvan su trenutnog operativnog opsega.
- Ne mijenjati zajedničke postavke hostinga, PHP-a, DNS-a, e-maila, dozvola, servisa ili account-wide backupa/restorea koji mogu zahvatiti druge stranice. Zaseban SSH ključ nije izolacija korisničkog računa.
- Prije naredbi na hostingu potvrditi punu stvarnu Barberland putanju; cPanel prikazuje home-relative `/barberland.hr`. Ne pretpostaviti apsolutni home direktorij. Nikad ne tretirati glavni `public_html` kao Barberland.
- WP-CLI i datotečne/bazne zahvate vezati isključivo uz provjerenu Barberland instalaciju i njezinu bazu. Bez rekurzivnog pretraživanja/mijenjanja cijelog hosting računa, masovnih wildcarda ili globalnih naredbi. Ako cilj ili učinak nije sigurno ograničen na Barberland, zaustaviti taj zahvat.
- U Barberland POC-u ne uključivati automatske pozive, kreiranje naloga, sinkronizacije ili promjene zaliha prema drugim produkcijskim webshopovima. Razvoj i provjere nastaviti lokalno/na Barberlandu s odvojenim sintetičkim podacima, bez dodavanja nove stranice na hosting.
- Raniji planovi produkcijskog POC-a na Echoslineu/Nishmanu, uključujući male stock promjene, nisu aktualna dozvola agentu. Za rad na bilo kojoj drugoj stranici potrebna je nova izričita korisnikova uputa za tu konkretnu radnju.
- Ovo je pravilo opsega rada za svaku buduću AI sesiju. Čuvanje poslovnog plana i javno istraživanje dokumentacije ne proširuju operativne ovlasti.
- Jan je 10.12. potvrdio da će osobno raditi na produkcijama Echosline i Nishman kad dodaci budu spremni. Agent razvija i testira na lokalnim simulacijama i na Barberlandu prije javne prodaje.

## Početak svake nove sesije

Iznimka prema korisnikovoj uputi za pripremu izdanja 1.0.0: `staging.nishman.hr` odobren je kao testni Supplier. Odvojene mape i baza potvrđene su u WordPressu i cPanelu. Jan je naknadno odabrao zadržavanje postojećih staging integracija i ponovni klon kao postupak povrata. Barberlandovi testovi koriste sintetičke kupce i ne šalju poruke stvarnim kupcima. Sva ograničenja za produkcijski Nishman, Echosline i zajednički hosting i dalje vrijede. [Odluka](docs/project/decisions.md#odobreni-staging-za-pripremu-izdanja-100)

Za nastavak razvoja u novom Codex razgovoru pročitaj [predaju zadatka](docs/engineering/codex-handoff.md).

1. Pročitaj README.md i docs/project/decisions.md.
2. Pročitaj docs/project/roadmap.md: razlikuj potvrđeno, predloženo i vanjsku potvrdu.
3. Prije promjene financija pročitaj docs/business/settlements.md i docs/business/legal-model.md.
4. Prije promjene integracija pročitaj obje specifikacije dodataka, protokol i scenarije prihvata.
5. Aktualni kandidat za pilot, pokretanje testova i povratak opisani su u docs/engineering/pilot-candidate.md. Lokalna Woo blagajna opisana je u docs/engineering/poc-release.md. Provjere ERP zalihe i doznaka opisane su u docs/engineering/verification-0.8.0.md, odvojene Woo kopije i veza kataloga u docs/engineering/verification-0.7.0.md, a MyGLS sandbox u docs/engineering/mygls-sandbox-pilot.md. Privatni ZIP od 9.12. ostaje izvor za lokalne kopije.

## Projektna pravila

- Razgovaraj i dokumentiraj na hrvatskom. API identifikatori mogu biti na engleskom.
- Najnovija izričita korisnikova odluka ima prednost nad starijim prijedlogom asistenta. Promjenu zapiši u dnevnik odluka i sve pogođene specifikacije.
- Ne pretvaraj ilustracije (30 %, 70 EUR, dva dana) u univerzalne ugovorene vrijednosti.
- Hogar, poslovna cjelina Barberland, dobavljač, brend, WooCommerce stranica i mjesto otpreme različiti su pojmovi.
- Nishman i Echosline pod istim Hogarom ne stvaraju automatski vanjsku B2B prodaju Hogara samome sebi.
- Poslovni model preprodaje bez vlastitog lagera korisnik je potvrdio. Ne vraćati ga na otvoreno pitanje; ugovorna provedba i GLS ovlasti ostaju zasebni.
- Nishman i Echosline jesu zasebni operativni dobavljači i profitni centri. Razlikovati supplier_id, profit_center_id, legal_entity_id i fizički stock_pool_id.
- Narudžba iz Barberlanda kod Nishmana ima obaveznu izvornu oznaku i 0 Nishmanove provizije, s prednošću nad VIP/Bundle/Count-as-Standard. To ne ukida Janov Barberland udio.
- Ivan i Jan dijele rezultat 50/50 **nakon zajedničkih troškova**. Eventualnu naknadu Hogaru/Zoranu zasad snosi samo Jan iz svoje polovice; ne umanjivati Ivanov dio. Nishmanova robna razlika Barberlanda odgovara Standard Commission formuli (referentno 3S/7), uz 0 dodatne lokalne Nishman provizije. Ne pretpostaviti isto za Echosline. Pravna isplata, porezi i pojedinačne troškovne stavke još se uređuju.
- Partnerov UI je standardni WooCommerce order list/detail s proširenjima, ne obavezni drugi custom ekran.
- Kupčeva ukupna dostava je 7 EUR, besplatna kada roba prelazi 40 EUR. Ne vraćati staru cijenu 5 EUR; na točno 40 POC pretpostavku jasno označiti.
- Hibrid isporuke odobren je: izravni dio ne čeka turu za ostatak, nakon zajedničke potvrde dostupnosti; otkaz/povrat rješavati po stavci/paketu.
- Jan u Synesisu učitava Nishmanove Woo narudžbe i radi Račun G, koji razdužuje Synesisovo skladište. Na ručni sync Synesis šalje konačnu raspoloživost u Nishman Woo. Slanje na web Nishman Da / Echosline Ne. Zadrži postojeću vezu za lokalni POC. Prije produkcijskog pilota provjeri uvoz pravog kupčeva zapisa, knjiženje samo jednom i razlikovanje GLS statusa od eventualnog Woo statusa completed iz Synesisa.
- Aktualni POC opseg je samo Barberland i lokalni sintetički testovi. Raniji plan za produkcijski Echosline/Nishman suspendiran je MASTER RULE pravilom; ne instalirati dodatke, rezervirati zalihu ili slati testne naloge na te stranice bez nove konkretne korisnikove upute.
- Budući stock rollback mora očuvati konkurentnu stvarnu prodaju; ne vraćati slijepo staru apsolutnu količinu. Nishmanova produkcija trenutno je izvan opsega, uključujući raniji read-only POC.
- Testni nalozi ne smiju povećati stvarnu proviziju: postojeći woo-sales-dashboard još ne podržava Barberland 0 bucket. Testovi izvan njegovih processing/completed statusa; stvarna Nishman prodaja za GLS prefiks zadržava Nishman prodajni izvor.
- Cilj je minimalan rad partnera. Automatiziraj potvrdu uz provjeru zalihe; ručna potvrda svake narudžbe nije zadano pravilo.
- Početno samo pouzeće, bez kupona/sniženja. Novčani model mora podržati kasnije druge načine plaćanja bez poistovjećivanja pošiljatelja s primateljem novca.
- Standard 7 EUR nije stvarni GLS račun. Ne zahtijevaj od partnera trošak po paketu; stvarni ukupni GLS trošak prati Hogar zasebno.
- Nema korisničkog statusa „potrebna provjera”. Zaliha/cijena/pravila provjeravaju se prije zaključivanja kupnje. Interni alarmi za kvarove su potrebni.
- Ne prikazuj neisplativost kao lažnu informaciju da proizvoda nema na zalihi.
- Kod podijeljene narudžbe zbroj naplata paketa jednak je dugu kupca. Isti artikl/rezervacija/naplata ne knjiži se dvaput.
- Ne izjednačuj dostavljeno s doznačenim pouzećem. Ne izjednačuj mjesečni obračun s računom/eRačunom.
- GLS kanal identificira isključivo Referenca klijenta koju Hub dodjeljuje po paketu, u obliku `BL-<Woo ID>-<redni broj>`, do 20 znakova. Naziv pošiljatelja i referenca pouzeća ne utječu na pripadnost.
- Ne vraćaj zalihu na početku povrata; čekaj potvrđeni fizički primitak i odluku o ponovnoj prodaji.
- Koristi centne iznose ili decimalni novčani tip; nikad binarni float za obračun.
- U zaključene obračune dodaj korekcije; ne prepisuj povijest.
- Pravne i GLS pretpostavke nisu potvrđene činjenice. Provjeri primarne izvore i ugovorne uvjete prije implementacije koja o njima ovisi.
- Za budući WooCommerce kod koristi javne CRUD/API slojeve, HPOS kompatibilnost, pouzdani red poslova i kompatibilnost s obje vrste checkouta kada se odabere podržani opseg.
- Bez tajni, kupčevih podataka, stvarnih IBAN-a ili produkcijskih payloadova u javnom repozitoriju.

## Opseg ovlasti

Zahtjev za dokumentacijom ne znači autorizaciju produkcijskog deploya, slanja stvarnih narudžbi, kontaktiranja partnera ili bankovnih isplata. Kod može pripremati konkretan obračun za pregled; ne provodi automatske isplate bez posebno ugovorenog i odobrenog mehanizma.

## Provjera izmjena

Za dokumentaciju provjeri relativne poveznice, dosljednost odluka i aritmetiku primjera. Za budući kod provjeri novčane invarijante, konkurentne rezervacije, ponovne zahtjeve, djelomičnu dostavu/povrat i stvarnu kompatibilnost s WooCommerceom. Ne nazivaj provjeru dokumentacije testiranjem dodatka.
