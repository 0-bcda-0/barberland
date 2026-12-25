# Pristupi WordPressu i hostingu

> **MASTER RULE — 2026-12-09:** operativni rad dopušten je samo na Barberlandu. Ostale produkcijske stranice i zajedničke hosting postavke ne dirati. Raniji Echosline/Nishman POC koraci u ovom dokumentu nisu aktualna dozvola za izvođenje; vrijedi [AGENTS.md](../../AGENTS.md).

Status 2026-12-09: sigurna prijava u Barberland WordPress uspješno je provjerena u pregledniku; prikazana je autentificirana administracija s WooCommerceom, stranicama i dodacima. Nije izvršena instalacija ili sadržajna promjena. Zaseban SSH par pripremljen je za korisnikov uvoz javnog dijela; SSH veza i API pristup još nisu uspostavljeni. Korisnik potvrđuje MyDataKnox i cPanel; Barberland, Nishman i Echosline na istom su hosting paketu. Naziv „barberhood” u poruci tumačimo kao Barberland, ne novu domenu.

## Izolacija Nishman staginga za 1.0.0

WordPress administracija na `staging.nishman.hr` potvrđuje staging domenu za Home URL i Site URL te staging putanje WordPressa, dodataka i učitanih datoteka. WordPress prijavljuje vrstu okruženja `production`, a `WP_ENVIRONMENT_TYPE` nije definiran. cPanel WP Toolkit vodi klon kao zasebnu instalaciju i prikazuje istu bazu kao Site Health. cPanelov popis baza potvrđuje jednu podudarnu bazu i da se njezin WordPress korisnik ne pojavljuje uz druge baze. U cPanelu nije pronađen cron koji izričito cilja staging putanju ili domenu. Ta provjera ne obuhvaća izvođenje WordPress i Woo poslova kroz samu aplikaciju.

Na stagingu su aktivni GoSMTP, MailPoet, Nishman Order Copy i Google for WooCommerce. WordPressov Woo red ima zakazane poslove, uključujući MailPoet daemon. WooCommerce ne prikazuje aktivne webhookove. Pronađen je ERP REST ključ s pravom čitanja i pisanja kojemu je posljednja uporaba nepoznata. WooPayments i PayPal ponuđeni su za instalaciju, a pouzeće i bankovni prijenos već su konfigurirani za upravljanje. Aktivnu GLS vezu i konfiguraciju odredišta za kopiranje narudžbi nije bilo moguće potvrditi iz pregledanih stranica.

Jan je odabrao zadržavanje postojećih integracija i ponovni klon kao postupak povrata za staging. Zato testni tok narudžbe mora posebno spriječiti slanje poruka stvarnim kupcima iz Barberlandove probe. Postavke staginga nisu mijenjane, poslovi nisu ručno pokretani, a dodatna sigurnosna kopija je prema korisnikovoj uputi preskočena. [Odluka](../project/decisions.md#odobreni-staging-za-pripremu-izdanja-100)

### Potpisana provjera HTTPS veze

Provjera zdravlja radi samo između potvrđenih URL-ova Barberland i Nishman staging. Instaliraj Supplier na obje strane i Hub na Barberlandu. Koristi zaseban novi ključ za tu provjeru, pohranjen u konfiguraciji svake instalacije izvan repozitorija. Na obje strane postavi `BARBERLAND_STAGING_LINK` na `true`. Na Hubu postavi `BARBERLAND_STAGING_LINK_KEY` kao mapu s `key_id` i `secret`. Na Supplieru postavi `BARBERLAND_STAGING_LINK_KEYS` kao mapu indeksiranu istim `key_id`; unos ima `secret` i `expires_at` postavljen na `null`. Provedi provjeru kroz **Alati → Barberland staging veza** s WooCommerce administratorskim ovlastima. Provjera potvrđuje TLS, potpis i identitet odgovora. Odvojena ručna provjera prikazuje eksplicitno odabrane artikle i njihovu cijenu nabave i raspoloživost bez unosa u Barberlandov Woo katalog. Obje provjere rade bez checkouta, automatskog reda, GLS-a i Synesisa.

Na gostovanim instalacijama 25.12.2026. instalirani su Hub i Supplier 1.0.0-rc.5. Barberlandov administratorski zahtjev dobio je potvrdu potpisane HTTPS veze. Potpisano čitanje staging kataloga vratilo je nula artikala jer nijedan nije odobren za izvoz. Nepotpisano čitanje odbijeno je s `401 bl_auth`. Konfiguracija veze na svakoj je strani u zasebnom dodatku specifičnom za tu instalaciju. Isključi konfiguracijski dodatak za povrat. Time se gasi veza bez vraćanja ostatka WordPress instalacije. Postojeći checkout, Catalog Bridge i vanjske integracije ostali su aktivni. [Dokaz s hostinga](../../reports/hosted-staging-1.0.0-rc.5.json)

## Povrat i proba Woo narudžbe

JetBackup je 25.12.2026. dovršio punu lokalnu kopiju instalacije Barberland, pokrenutu u 12:40, prije nadogradnje i pokretanja probnih narudžbi. Kopija je u Barberlandovu WordPressu pod **JetBackup → Backups**. Vraćanje nije pokretano. Za povrat samo koda dostupan je i prethodni instalacijski ZIP. Prije vraćanja cijele baze provjeri treba li sačuvati kasnije zapise.

Administratorska proba u **Alati → Barberland staging veza** koristi odobrene staging artikle i stvarne probne Woo naloge. Za probu su rezerva i potvrda ponovljene s istom referencom, a dostava je simulirana. Zatvaranje probe na stagingu otpušta samo probnu količinu. Ciljani opseg i ishodi zabilježeni su u [izvještaju probe](../../reports/hosted-order-pilot-1.0.0-rc.7.json).

## Proba gostujuće Woo blagajne

Privatna klasična Barberland blagajna provjerena je s Nishman stagingom 25.12.2026. Dvije gostujuće sesije istodobno su pokušale kupiti zadnji komad. Dobavljač je prihvatio jednu narudžbu, a blagajna drugoj prikazala da artikl više nije raspoloživ. Nakon simuliranog prekida između potvrde dobavljača i zapisa potvrde u Hubu, ponovljena predaja dovršila je istu narudžbu. Oba otkaza kroz probnu potvrdu kupnje vratila su zalihu na jedan komad.

Prvi pokušaj otkrio je da klasična Woo blagajna može prikazati uspjeh i preskočiti obradu rezervacije. Hub 1.0.0-rc.9 zahtijeva obradu provjere dobavljača u probnoj blagajni prije prikaza potvrde. Po završetku je uklonjen privremeni odabir artikla za probu. [Izvještaj s narudžbama i stanjem zalihe](../../reports/hosted-checkout-pilot-1.0.0-rc.9.json)

## Preporučena radna kombinacija

| Kanal | Namjena | Što prvo provjeriti |
| --- | --- | --- |
| SSH s posebnim ključem + WP-CLI | Kod, ciljani deploy, dijagnostika, kontrolirani backup i brzo isključivanje vlastitog dodatka | Hosting dopušta shell, mreža izvođenja doseže host/port, poznat pravi document root i ovlasti računa |
| Zaseban WordPress račun + prijava u pregledniku | Postavke, sadržaj, Woo administracija i vizualni prihvat | Račun namijenjen radu na Barberlandu; korisnik može sam unijeti prijavu pri predaji kontrole |
| REST API + Application Password | Ponovljiva uređivanja stranica i podataka uz postojeće endpointove | HTTPS, podržani endpointi i odgovarajuće ovlasti korisnika; nije automatski proizvoljan pristup datotekama/PHP-u |

Najpotpuniji razvojni pristup predloženo je SSH/WP-CLI plus WordPress pregled. Dostupnost SSH-a i mrežnog puta nije potvrđena samim nazivom hostinga. Ako direktna veza nije moguća u konkretnoj sesiji, prijavljeni cPanel Terminal može poslužiti nakon provjere podržane interakcije preglednika; WP admin ostaje za stranice/postavke i ZIP instalaciju dodatka. Ne obećavati trajnu vezu ili automatski pristup u svakoj budućoj AI sesiji.

Za sam unos uvjeta i privatnosti može biti dovoljan WordPress korisnik s ovlastima uređivanja stranica. Za postavke trgovine/instaliranje POC dodataka potreban je odgovarajući administratorski pristup. Samo Woo REST ključ ne pokriva sav sadržaj i hosting. Ne instalirati proizvoljni plugin za izvršavanje naredbi kao prečac do servera.

## Prvi korak u cPanelu

1. Provjeriti prikazuju li se Security → SSH Access i Advanced → Terminal. Hosting može te mogućnosti ograničiti. [S17]
2. Pribaviti stvarni SSH hostname, port i korisničko ime te u Domains potvrditi Barberlandov document root. Ne pretpostaviti da je glavni public_html baš Barberland ili da je port 22.
3. Ako je dopušten direktni SSH, pripremiti poseban ključ za ovaj rad. Korisnik u SSH Access → Manage SSH Keys → Import Key unosi samo javni ključ, a zatim ga autorizira; privatni dio ostaje u izvođenju i ne stavlja se u git/chat. [S17]
4. Provjeriti identitet računa, host key neovisnim pouzdanim podatkom, WP/Woo verzije i dostupnost WP-CLI-ja prije prvog pisanja. Ne gasiti provjeru host ključa radi brzine.

Zaseban SSH ključ nije zaseban korisnik niti izolacija na mapu. Ako hostingov unix račun drži sve tri stranice, njegove ovlasti mogu obuhvatiti sve tri. Prije zahvata provjeriti stvarne mogućnosti ograničenja i dosljedno koristiti potvrđeni WordPress path; ne izmišljati da poseban naziv ključa daje izolaciju. Ne tražiti pristup ostalom Hogarovu poslovanju radi uređivanja Barberlanda.

## WordPress prijava i API

Korisnik može napraviti zaseban WordPress račun za ovaj projekt s odgovarajućim ovlastima. Za browser rad najbolje je da korisnik sam unese vjerodajnice u predanom pregledniku; lozinka se ne upisuje u javni repozitorij ni projektne bilješke. Ako je potreban API: Users → Profile → Application Passwords, naziv npr. Barberland Integration. Taj se pristup može zasebno opozvati bez mijenjanja glavne lozinke. [S15, S16]

Application Password nije lozinka za wp-admin. Nasljeđuje korisnikove ovlasti; sam naziv ne ograničava je na jednu stranicu/svrhu. Tajne prenositi samo putem dostupnog sigurnog povezivanja/unosa i čuvati izvan izvornog koda. Ne tražiti da korisnik zalijepi glavni cPanel password ili privatni SSH ključ u razgovor. Pronađen je WordPress poveznik u katalogu dostupnih alata, ali kompatibilnost baš s ovom samostalno hostanom instalacijom i potrebnim operacijama nije provjerena; ne tvrditi da instalacija poveznika rješava cijeli razvojni pristup.

## Izmjene i objava

Kod ostaje verzioniran u Barberland GitHub repozitoriju; vjerodajnice, backup baze, produkcijski logovi i podaci kupaca nikada u njemu. Prije promjene ciljano sačuvati pogođene postavke/sadržaj ili dodatak i pripremiti povrat. Za rad na sadržaju prvo pregledati postojeće Woo stranice, poveznice i potvrđene registrirane podatke Hogara; ne popunjavati OIB, adresu, kontakt, obradu podataka ili rokove iz pretpostavki.

Pristup nije potvrda da su uvjeti ili privatnost objavljeni. Ovlasti obuhvaćaju konkretan korisnikov zadatak; ne pretvarati login u dopuštenje za stvarne bankovne isplate, GLS prikup bez određenih podataka ili mijenjanje obične Nishman/Echosline prodaje. Produkcijski POC slijedi vlastiti allowlist i plan povrata; WordPress content update i deploy dodataka odvojene su operacije.

## Sljedeći korak povezivanja

Korisnik na svom cPanelu vidi SSH Access i postojeći neautorizirani ključ pt_deploy; taj ključ ne koristiti ili mijenjati za Barberland. Uvoziti novi javni ključ, bez privatnog dijela i bez lozinke ključa, zatim Manage → Authorize. Za test povezivanja još pribaviti SSH korisničko ime/port, potvrđeni hostname i Barberland document root. Vidljivost SSH Access nije dokaz da hosting dopušta interaktivni shell ili da je port dostupan iz okruženja izvođenja.

Prijava je obavljena putem sigurnog browserAuth obrasca. Buduće prijave također provoditi sigurnim unosom korisnika; ne unositi tajne iz chata model-vidljivim alatima niti ih prepisivati u dokumente. Ako je privatni ključ u izvođenju nedostupan u kasnijoj sesiji, ne obećavati da se isti pristup može nastaviti; po potrebi pripremiti novi ključ i opozvati stari. Nisu naručeni GLS prikupi, napravljene isplate ni pokrenut produkcijski POC ovom provjerom pristupa.

## Obavezno ograničenje nakon dostavljene cPanel slike

Na slici je Barberlandova mapa /barberland.hr prikazana uz ikonu home direktorija. To ne potvrđuje apsolutni /home/... path niti se glavni public_html smije koristiti kao Barberland. Punu stvarnu putanju provjeriti samo za cilj Barberland, a sve WP-CLI pozive vezati uz nju. Čitanje drugog wp-config.php ili baza i globalni hosting zahvati nisu dopušteni.

Širi pristup shared-hosting računa ne proširuje zadatak. Osim granice putanje provjeriti da Barberlandov kod/cron ne pokreće odlazne pozive koji bi mijenjali druge produkcijske webshopove. Novi ključ i sama prijava ne znače da je izolacija provedena na razini OS-a. Trenutačno nema potvrđene SSH veze ili odobrenja za promjenu account-wide postavki.

## Provjera spremnosti za POC — 2026-12-09

Korisnik potvrđuje da je novi Barberland SSH ključ uvezen i authorized. Dostavljena File Manager slika potvrđuje punu ciljnu mapu unutar korisničkog home direktorija; privatni korisnički naziv/home putanja ne prepisuju se u javni repozitorij. To nije dokaz uspješne autentikacije ili ograničenja ključa na tu mapu.

Jedna neautentificirana provjera TCP dosega kandidata SSH hosta s porta 22 nije uspjela zbog privremenog neuspjeha razrješavanja DNS naziva u okruženju izvođenja. Nije izvršena SSH prijava ili udaljena naredba. Poseban SSH host/port još treba potvrditi ako ih hosting navodi. Ne tvrditi da ključ ne valja ili da hosting blokira prijavu na temelju DNS neuspjeha.

Barberlandova WooCommerce Status stranica pregledana je read-only kroz postojeću prijavljenu sesiju. Prikazuje WordPress 7.1.5, WooCommerce 11.3.1, PHP 8.5.13, MariaDB 10.11.20 i klasičnu checkout stranicu s kratkim kodom [woocommerce_checkout]; HPOS i HPOS sinkronizacija označeni su crticom (nisu uključeni prema izvještaju). Uključivanje HPOS-a ili nadogradnja platforme nisu provedeni niti su preduvjet prvog POC-a.
