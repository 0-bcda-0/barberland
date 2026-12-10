# Predložena arhitektura i podatkovni model

Status: dizajn za buduću implementaciju. Nisu odabrane produkcijske verzije, migracije ili storage schema. Prije razvoja pregledati instalirane dodatke i hosting oba kraja.

## Granice sustava

Hub na Barberlandu koordinira prodajni kanal i financije; Supplier lokalno štiti izvorni stock_pool i prikazuje radni nalog. GLS adapter centralno komunicira preko Hogarova ugovora. Trenutačni računi su ručni; Hub priprema reference/pregled za ručni postupak. Računovodstveni adapter ostaje moguća kasnija granica, ne zahtjev prvog POC-a.

Zahtjev je pouzdan modularan WordPress dodatak, ne nužno zaseban mikroservis. Trajni red poslova i periodični worker/cron nužni su i na slabije posjećenim trgovinama; ne oslanjati se samo na posjete webu za izvršenje poslova.

## Predloženi agregati

| Entitet | Ključna polja i ograničenja |
| --- | --- |
| LegalEntity | ID, registrirani podaci, porezni status, potvrda; Hogar je jedna pravna osoba |
| BusinessUnit | BARBERLAND, management prava, pripada LegalEntity |
| Supplier | pravna osoba, uvjeti ugovora, internal_same_entity, kontakt/ovlasti |
| SourceSite | supplier, Woo URL, protokol, capability i stanje veze |
| Location | fizička lokacija, radno vrijeme, prikup, povratna adresa |
| OfferMapping | izvorni product/variation, Hub product, SKU, stock_pool, eligibility |
| PriceVersion | nabavna vrijednost/osnovica, način izračuna, važenje |
| InventoryProjection | revizija i vrijeme izvora; prikaz nije druga zaliha |
| Reservation | vanjska referenca, količine, token/rok i stanje |
| FulfillmentPlan | verzija, način, doprinos, obećani datumi i konfiguracijski snapshot |
| SupplierOrder | Hub referenca, partnerov nalog, radna uputa, prihvat i commit |
| Shipment | stavke/količine, prikup/povrat, GLS ID, COD iznos, primatelj naplate |
| Collection | paket, kupčevo plaćanje, očekivano/prikupljeno |
| Remittance | GLS izvještaj/doznaka, bruto/odbitak/neto, bankovna referenca |
| FinancialEvent | nepromjenjiv događaj s izvorom, potpisanim centnim iznosom i korekcijom |
| SupplierStatement | razdoblje, događaji, saldo, zaključavanje, isplata |
| PickupBatch | ruta/termin, partneri i stavke, potvrda primopredaje |
| Outbox/Inbox | event_id/idempotency, hash tijela, pokušaji i potvrda |
| PrintJob | postojeći shipment ID-jevi, A4 pozicija, partner/print station, PDF i potvrda ispisa ako postoji |
| ChangeRequest | ovlašteni kupac, verzija plana, zahvaćene stavke, zaključavanje predaje i konačni ishod |
| ManagementAllocation | osnovica razdoblja, Ivan/Jan 50/50, procjena/odobrenje/isplata i korekcije |
| AuditEvent | tko, kada, zašto i što se promijenilo; bez tajnih/pretjeranih podataka |

Vanjske reference jedinstvene po tenant/supplier. Shipment mora moći sadržavati samo dio quantity iste narudžbene stavke. Ne pretpostaviti jedan supplier_order = jedan fizički paket = jedna uplata.

## Neovisna stanja

| Područje | Predložena stanja |
| --- | --- |
| Rezervacija | requested, accepted, committed, released, expired, failed |
| Partnerov nalog | accepted, awaiting_release, preparing, ready, handed_over, cancelled, exception |
| Paket | planned, label_created, pickup_requested, collected, in_transit, delivered, return_in_transit, returned, lost |
| Naplata | expected, customer_collected, awaiting_remittance, remitted, partially_reconciled, refunded, exception |
| Obračun | draft, calculated, approved, locked, payment_recorded, disputed |

Nazivi su interni prijedlog. Ne postavljati sve na kupčev Woo status. Woo COD narudžba može biti u obradi bez primljenog novca; konkretne hookove potvrditi na verziji/gatewayu pilota. Jedan nepreuzeti paket ne poništava isporučenu stavku drugog paketa.

## Tijek odluke

```mermaid
flowchart TD
    A["Košarica i raspoloživa ponuda"] --> B{"Jedno mjesto otpreme?"}
    B -->|Da| C["Izravni plan"]
    B -->|Ne| D{"Dovoljan doprinos zasebnog slanja?"}
    D -->|Da| E["Više izravnih paketa"]
    D -->|Ne| F{"Izvediv objedinjeni ili hibridni plan?"}
    F -->|Da| G["Grupe paketa i zasebni rokovi"]
    F -->|Ne| H["Prilagodba ponude prije kupnje"]
```

Ovo nije korisnički ekran provjere nakon kupnje. Za jedan izvor održivost se osigurava prethodnim odabirom artikala i serverskom provjerom pravila košarice.

## Pouzdanost

- Outbox: promjenu i namjeru slanja trajno povezati, da pad između spremanja i mrežnog poziva ne izgubi događaj.
- Inbox: deduplikacija prije mutacije; eventualno ponovni odgovor prethodnim rezultatom.
- At-least-once dostava uz idempotentne poslovne operacije; ne obećavati mrežno exactly-once.
- Rezervacije preko više trgovina imaju kompenzacije, ne zajedničku SQL transakciju.
- Verzije štite od stock događaja izvan reda i neovlaštenih izmjena naloga nakon predaje.
- Vanjski timeout rješava se dohvatom/reconciliationom. Nepoznat ishod nije poziv da se ponovno kreira COD.
- Periodični snapshot i pregled pending operacija ispravljaju prekide uz audit.

## WooCommerce kompatibilnost

Koristiti javne WooCommerce CRUD i query API-je za narudžbe, umjesto izravnih wp_posts/wp_postmeta pretpostavki. Službeni HPOS vodič upozorava na drukčiji storage i potrebu prilagodbe dodataka. [S08]

Business domenu odvojiti od WordPress hookova i admin ekrana. Platform adapter kontrolira stock i e-mail/fiskalne integracije. Podržane verzije WP/Woo/PHP, HPOS, classic checkout i blocks definiraju se u implementacijskom planu, ne nagađanjem iz ovog repozitorija.

## Ovlasti i podaci

Uloge: Hub administrator; operater Barberlanda; financije; read-only management; partnerov operater. Partner vidi samo svoje naloge, naljepnice i obračune. Management Barberlanda ne dobiva automatski bankovne/GLS podatke ostalih Hogarovih kanala.

Nabavne cijene i credentiali nisu u javnom Store API-ju ili browser bundleu. Endpointi nisu autorizirani samo zato što imaju nonce WordPress admina: server–server ima zasebne identitete i potpise. Primijeniti HTTPS, capability checks, rate limits, validaciju sheme i zaštitu od poziva na neodobrene URL-ove/slike (SSRF).

Retention i uloge obrade osobnih podataka određuju se s pravnim/operativnim dogovorom. Naljepnice preko privatne pohrane ili kratkotrajno autoriziranog pristupa, ne javnih trajnih URL-ova s imenima i adresama. Logovi redigiraju adrese, telefone, potpise i tajne.

## Operativna odvojenost Hogarovih kanala

Obavezno business_unit_id na planovima, paketima, financijskim događajima i izvještajima. GLS reference moraju se moći upariti s Barberlandom i kada izvještaj sadrži Nishman/Echosline. Interna transferna vrijednost nije vanjski račun ni drugi prihod.

Buduća nova pravna osoba ne mijenja povijesnog prodavatelja starih narudžbi. Promjena se radi s datumom važenja, novim ugovorima i eksplicitnom migracijom odgovarajućih podataka/ovlasti.

## Novije potvrđene nadogradnje dizajna

Hibrid ima neovisne rasporede otpreme nakon potvrđene dostupnosti svih dijelova. Standardni partnerov Woo order UI je primaran. Središnji tracker automatski usklađuje aktivne pakete; Nishmanov analitički dashboard zadržava svoju malu arhitekturu bez tracking polling-a.

Postojeća Synesis veza uvozi Nishmanove Woo narudžbe na zahtjev operatera i izvozi Synesisovu zalihu. Jan izdaje Račun G iz učitanog zapisa. U Barberland integraciji treba potvrditi importni status, vezu kupčeva zapisa s računom te je li uključena promjena Woo statusa na completed pri spremanju računa. Produkcijski POC odvojen je operation_mode zastavicom i allowlistom od običnih narudžbi. Echosline smije imati odobrene male testne delte; Nishman prvo read-only zbog vanjskog stock pusha. Dobavljačke same-entity operacije nisu drugi račun kupcu.

Kupčeva izmjena ima zasebno requested/locked/transport_pending/applied/rejected/exception stanje. Ne zamjenjuje obični customer status. PrintJob ne kreira pošiljku. ManagementAllocation ne izvršava bankovnu uplatu i ne povećava Nishmanovu proviziju za Barberland nalog.

## Management osobna korekcija

Uz zajednički rezultat i raspodjelu čuvati zasebnu osobnu korekciju: Janova ugovorena naknada Hogaru nakon 50/50. Obavezni su osoba, primatelj/osnova, razdoblje, iznos, odobrenje i status podmirenja; nema tihog terećenja druge osobe. Nishmanova robna razlika ima snapshot verzije referentne Standard formule i prodajne osnovice, odvojen od nulte lokalne Nishman provizije.
