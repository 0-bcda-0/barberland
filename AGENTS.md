# Upute za rad na Barberlandu

## Početak svake nove sesije

1. Pročitaj README.md i docs/project/decisions.md.
2. Pročitaj docs/project/roadmap.md: razlikuj potvrđeno, predloženo i vanjsku potvrdu.
3. Prije promjene financija pročitaj docs/business/settlements.md i docs/business/legal-model.md.
4. Prije promjene integracija pročitaj obje specifikacije dodataka, protokol i scenarije prihvata.
5. Dokumentacija je trenutačni proizvod. Ne tvrdi da dodaci postoje ili rade ako ih nema.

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
- Synesis trenutno samo šalje Nishmanovu zalihu; Slanje na web Nishman Da / Echosline Ne. Svi računi su ručni. Nema web-order importa ili automatske fiskalizacije; ne izmišljati ERP adapter kao preduvjet POC-a. Postojeća 1:1 konfiguracija i njezina promjena izvan su opsega.
- POC je na produkcijskom Echoslineu/Nishmanu, Barberland pre-production. Poštovati korisnikovo dopuštenje za ograničene Echosline izmjene količina i GLS label probe. Aktivacija dodatka ne smije zahvatiti obične narudžbe; zasebni operation_mode i allowlist.
- Privremeni stock rollback mora očuvati konkurentnu stvarnu prodaju; ne vraćati slijepo staru apsolutnu količinu. Nishman prvo read-only zbog Synesisova izvoza.
- Testni nalozi ne smiju povećati stvarnu proviziju: postojeći woo-sales-dashboard još ne podržava Barberland 0 bucket. Testovi izvan njegovih processing/completed statusa; stvarna Nishman prodaja za GLS prefiks zadržava Nishman prodajni izvor.
- Cilj je minimalan rad partnera. Automatiziraj potvrdu uz provjeru zalihe; ručna potvrda svake narudžbe nije zadano pravilo.
- Početno samo pouzeće, bez kupona/sniženja. Novčani model mora podržati kasnije druge načine plaćanja bez poistovjećivanja pošiljatelja s primateljem novca.
- Standard 7 EUR nije stvarni GLS račun. Ne zahtijevaj od partnera trošak po paketu; stvarni ukupni GLS trošak prati Hogar zasebno.
- Nema korisničkog statusa „potrebna provjera”. Zaliha/cijena/pravila provjeravaju se prije zaključivanja kupnje. Interni alarmi za kvarove su potrebni.
- Ne prikazuj neisplativost kao lažnu informaciju da proizvoda nema na zalihi.
- Kod podijeljene narudžbe zbroj naplata paketa jednak je dugu kupca. Isti artikl/rezervacija/naplata ne knjiži se dvaput.
- Ne izjednačuj dostavljeno s doznačenim pouzećem. Ne izjednačuj mjesečni obračun s računom/eRačunom.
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
