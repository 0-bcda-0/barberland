# Dnevnik odluka i rasprave

Datum: 2026-12-08. Sve stavke opisuju ovu raspravu; ne pretpostavljaju potpisane ugovore ili postojeći kod.

## Važeće korisnikove odluke

| ID | Odluka | Posljedica |
| --- | --- | --- |
| D01 | Barberland je WooCommerce trgovina proizvodima više partnera | Glavni dodatak upravlja ponudom i usmjeravanjem |
| D02 | Nishman i Barberland prodaju istu fizičku zalihu | Dobavljački izvor upravlja količinom, Barberland je prikaz; prodaja s obje strane mora smanjiti isti fond |
| D03 | Početni potpuni uvoz, poslije samo zalihe | Nema automatskog prepisivanja lokalnih slika/opisa/cijena; nabavni podaci smiju se tehnički ažurirati |
| D04 | Dva dodatka: središnji i zajednički dobavljački | Univerzalnost se odnosi na WooCommerce; drugi sustavi zahtijevaju adapter |
| D05 | Tri pravila dostave iz README-a | Odluka se računa na košarici, rok se pokazuje prije kupnje |
| D06 | Početni standard izlaznog paketa 7 EUR | Jedno polje postavke; buduće promjene ne mijenjaju povijest |
| D07 | Partner ne unosi stvarnu cijenu svakog paketa | Fiksni standard za komercijalni izračun; Hogar prati stvarne ukupne troškove |
| D08 | Selektivan katalog | Frisko u početku skuplji uređaji; izvan ZG samo održivi proizvodi za izravnu dostavu |
| D09 | Jeftiniji artikli naknadno s rastom količine | Proširenje ponude je upravljačka odluka, bez izmišljenog automatskog praga prometa |
| D10 | Nema kupnje neprodane robe unaprijed kao nužnog temelja modela | Cross-docking obrađuje već naručenu robu |
| D11 | Nema korisničkog „potrebna provjera” | Kupac dobiva kupivu ponudu i rok; interne tehničke iznimke nisu zabranjene |
| D12 | Početno samo pouzeće | Kartični gateway izvan MVP-a, podaci za naplatu ne ovise o gatewayu |
| D13 | Nema kupona ni sniženja | Ne implementirati promotivni sustav u MVP-u |
| D14 | Više paketa može imati više manjih iznosa pouzeća | Kupcu prikazati raspodjelu i ukupan iznos bez dvostrukog terećenja |
| D15 | Nepreuzeti paket vraća se na adresu pošiljatelja; Barberland snosi trošak | Potvrditi stvarni povrat, ne samo neuspjeli prvi pokušaj; razlikovati djelomičnu dostavu |
| D16 | Dostavljeno i novac primljen različiti su statusi | Odvojene logističke i financijske evidencije |
| D17 | Korekcije nakon mjesečne isplate ostaju povezane s izvornikom | Ne prepisivati zaključene obračune |
| D18 | Što manje operativnih obveza partnera | Ugovor, instalacija/povezivanje, priprema/predaja robe, pregled obračuna; automatske tehničke potvrde |
| D19 | Hogar vodi Nishman/Echosline, ima GLS ugovor i sklapa partnerske ugovore | Jedna navedena pravna osoba; Barberland odvojeno vodstvo i analitika |
| D20 | Razraditi Hogarov GLS prikup kod Friska i centralnu naplatu | Preferirani projektni smjer, još zahtijeva potvrdu GLS-a |
| D21 | Partneri koji plaćaju dostavu imaju prednost u raspodjeli kupčeve dostavne naknade | Ne stvarati naknadu partneru koji samo pakira, a GLS račun plaća Hogar |
| D22 | Sav kontekst i specifikacije pohraniti u 0-bcda-0/barberland | Sažetak za ljude i upute za AI; implementacija dodataka nije naručena ovim dokumentacijskim korakom |

## Predloženo, nije konačno odabrano

- Preprodaja preko Hogara kao primarni pravni model; korisnik izričito traži pojašnjenje prije konačne odluke.
- Barberland kao poslovna cjelina / profitni centar Hogara, uz buduću mogućnost novog društva.
- Centralni GLS model kao primarni, naplata dobavljaču kao mogući kasniji adapter, ne obavezni dio MVP-a.
- Detalji API-ja, HMAC, model redova, TTL rezervacije, raspored isplata, pravilo djeljivosti i zaokruživanja su inženjerski prijedlozi.
- Isplata partneru za isporučene i potvrđeno naplaćene stavke je predložena ugovorna politika; ne tvrditi da rok plaćanja računa smije automatski čekati naplatu.

## Raniji prijedlozi koji više nisu zadani

| Ranije | Trenutačno |
| --- | --- |
| Svaka mješovita košarica ide na objedinjavanje | Zasebno slanje kada ekonomika dopušta |
| Partner svaki put unosi stvarni trošak dostave | Fiksni standard 7 EUR; nema ručnog troška po paketu |
| Ručna potvrda svake dobavljačke narudžbe | Automatska provjera/rezervacija, ljudska obrada samo iznimaka |
| Kartice kao dio početnih scenarija | Samo arhitekturna priprema; MVP pouzeće |
| Kuponi/sniženja kao početni problem | Ne postoje u početnoj ponudi |
| Svaki partner preko vlastitog GLS-a prima kupčev novac | Preferira se Hogarov GLS i centralni priljev, uz potvrdu |
| Četvrta korisnička opcija „potrebna provjera” | Nije prihvaćena; uvjete ponude riješiti prije kupnje |

## Prijedlog koji nije usvojen kao ponašanje sustava

Korisnik je predložio da se za neisplativu već primljenu narudžbu kaže da artikla nema. Dokumentirani operativni prijedlog je istinita dostupnost i preventivna kontrola ponude/košarice. Ne implementirati lažnu poruku o zalihi. Otkaz nakon stvarne greške vodi se s pravim razlogom.

## Ilustracije, ne ugovorene konstante

30 % razlike, 70 % nabavne vrijednosti, mašinica 100 EUR, proizvod 17 EUR i preuzimanje svaka dva dana korišteni su za objašnjenje. Nisu jamstvo iste marže za sve proizvode. Dostava kupcu 5 EUR i besplatna iznad 40 EUR jesu radna početna politika iz rasprave; treba potvrditi točnu granicu, poreznu osnovicu i iznimke prije objave.
