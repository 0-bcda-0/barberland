# Kupnja i korisničke obavijesti

## Prije potvrde

Kupac vidi stvarnu raspoloživost, ukupnu cijenu robe, jednu ukupnu dostavnu naknadu, način plaćanja pouzećem, procijenjeni rok i očekivani broj paketa. Ne vidi nabavne cijene, interne pragove i raspored financijskih obveza.

Potvrđena politika: **7 EUR ukupne kupčeve dostave; kada vrijednost robe prelazi 40 EUR, dostavu snosi Barberland.** POC doslovno tretira točno 40 EUR kao naplativih 7; granično pravilo potvrditi prije produkcije. Prag je vrijednost robe prije dostave, ne ukupni COD s dodanih 7. Standardni interni trošak također je 7, ali kupčeva naknada i svaki stvarni izlazni paket odvojene su evidencije.

Predloženi tekst kada postoji više paketa:

> Vaša narudžba stiže u 2 paketa. Svaki paket plaćate pouzećem u iznosu prikazanom ispod. Ukupno ćete platiti 150,00 EUR; podjela ne povećava ukupni iznos narudžbe.

Ispod prikazati Paket 1: 100 EUR; Paket 2: 50 EUR, očekivani raspon dolaska za svaki. Ovo su nacrti tekstova, ne objavljene obavijesti. Može se objasniti da paketi dolaze iz partnerskih skladišta, bez uvođenja različitih prodavatelja ako je prodavatelj Hogar.

Objedinjena dostava:

> Artikle iz partnerskih skladišta pripremamo u jednu pošiljku. Očekivana dostava: [raspon datuma]. Plaćate pouzećem [ukupni iznos].

Ne prikazivati fiksni generički rok 1–2 dana preko duljeg roka konkretnog plana. Promjena artikla, adrese ili količine ponovno izračunava plan prije završne potvrde.

## Nakon potvrde

- Jedan broj kupčeve narudžbe; zasebni brojevi pošiljaka i njihove naplate.
- Podjela artikala i raspon dolaska ostaju vidljivi u potvrdi e-mailom i pregledu narudžbe.
- Kod svakog novog slanja obavijest s pripadajućim iznosom, ne ponovno puna suma.
- Dostavljeno ne znači da je Hogar već dobio uplatu; kupcu ne slati novu obavijest „platite” dok se čeka GLS doznaka.
- Nakon djelomične isporuke ne označavati cijelu narudžbu konačno dostavljenom.
- Kod otkaza jednog dijela jasno pokazati što je isporučeno/naplaćeno i što više neće doći.

## Tko komunicira

Barberland/Hogar je jedna kontaktna točka za kupca u preporučenom modelu. Supplier ne šalje svoju maloprodajnu potvrdu ili zahtjev za plaćanje. Njegova interna Woo narudžba ne smije uključiti postojeće e-mail/fiskalne dodatke koji bi kupcu stvorili drugi račun za istu prodaju.

## Iznimke

Nema korisničkog procesa „možda kupujete / čekamo provjeru isplativosti”. Tehnička greška ili stvarni nestanak zalihe može se dogoditi i mora imati istinitu obavijest, brzo rješenje i oslobađanje rezervacija. Ne tvrditi da se narudžba ne može nikada otkazati.

Kupčevu adresu mijenjati prije naljepnice uz novi plan; poslije predaje pošiljke promjena ovisi o prijevozniku i ne znači automatsko ponovno kreiranje COD-a.

## Povrati

Objaviti identitet pravnog prodavatelja, kontakt i stvarni postupak povrata/reklamacije. Operativna povratna adresa ne smije kupcu oduzeti prava prema prodavatelju. Potrošačka i poslovna kupnja nisu ista pravna kategorija. Detalji prodajnih uvjeta nisu odobreni ovim nacrtom.

## Hibrid, automatski statusi i otkazivanje

Izravni dio ide prvi, ostatak kroz naknadnu zajedničku pošiljku. Prikazati zasebni raspon i iznos za svaki paket; broj paketa ne povećava ukupnu kupčevu dostavnu naknadu. Termine računati uz GLS prikup pon–pet 11–15 i partnerovu pripremu.

Status se dohvaća automatskim Hub poslom preko GLS API-ja. Partner ne prepisuje tracking, a doznaka novca ostaje zasebna evidencija.

Kupac može potvrđeno zatražiti/izvršiti cijeli ili djelomični otkaz dok se pogođena roba može sigurno zaustaviti, preko svojeg računa ili ovlaštene upravljačke poveznice gosta. Cilj je izbjeći e-mail i novu narudžbu za preostali artikl. Novi iznos dostave, COD i rok moraju se prikazati prije potvrde promjene; već predani dio ne prepisuje se. Potpuni proces u [otkazivanju](cancellations.md).
