# Integracijski protokol — nacrt v1

**Ovo su projektirani endpointi, ne postojeći API ni potvrđeni GLS format.** Primjeri koriste sintetičke identifikatore. Postoji ograničeni lokalni prototip opisan ispod; nema produkcijskih ključeva ili stvarnih podataka kupaca.

## Komunikacija

HTTPS, server–server, tenant ograničenje i autentikacija po partneru. Predloženi HMAC-SHA256 pokriva metodu, kanonski path+query, hash sirovog tijela, timestamp i nonce. Sve promjenjive naplate i identiteti moraju biti unutar potpisa. Dogovoriti kanonikalizaciju i toleranciju sata u prototipu; ne pretpostaviti sigurnost samo zbog jednog shared secret polja.

Predložena zaglavlja: X-BL-Key-Id, X-BL-Timestamp, X-BL-Nonce, X-BL-Signature, Idempotency-Key. Trajno poslovno dedupliciranje nije zamjena za kratkoročnu zaštitu od replaya; ponavljanje nakon isteka nonce-a mora biti sigurno prema idempotency ključu. Ključ rotirati s prijelaznim razdobljem, nikad ispisati u log.

Webhook prijem znači da je događaj trajno spremljen; tek tada 2xx. Red poslova obrađuje događaj nakon potvrde. API s prihvatom u red vraća operation_id; ne tvrdi da je posao završen.

## Supplier endpointi

Predloženi namespace /wp-json/barberland-supplier/v1.

| Metoda i put | Svrha |
| --- | --- |
| GET /health | Ovlaštena provjera verzije i sposobnosti |
| GET /catalog?cursor=... | Odobreni proizvodi, nabavni podaci, lokacije |
| GET /inventory?cursor=... | Snapshot autoritativnih fondova i revizija |
| POST /reservations | Atomski rezervirati partnerov dio |
| GET /reservations/{id} | Oporavak nakon timeouta |
| POST /reservations/{id}/commit | Pretvoriti u trajni radni nalog bez drugog skidanja |
| POST /reservations/{id}/release | Idempotentno osloboditi privremenu rezervaciju |
| GET /orders/{external_reference} | Provjera postojeće radne narudžbe |
| POST /orders/{id}/cancel | Zahtjev otkaza, ne neistinit dokaz povrata robe |
| POST /orders/{id}/instruction | Verzionirana izmjena još nepokrenute isporuke |
| POST /orders/{id}/label | Dostava ograničeno dostupne partnerove naljepnice |
| POST /orders/{id}/change-prepare | Zaključati još nepredani dio radi koordiniranog otkaza/izmjene |
| POST /orders/{id}/change-commit | Potvrditi novu verziju ili sigurno oslobađanje prethodne |
| POST /settlements | Dostava njegove nepromjenjive projekcije obračuna |

## Hub endpointi

Predloženi namespace /wp-json/barberland-hub/v1.

| Metoda i put | Svrha |
| --- | --- |
| POST /supplier-events | Promjene zalihe, kataloški kandidati, spremnost, predaja i povrat |
| POST /settlement-disputes | Dobavljačeva prijava neslaganja uz njegov dokument |
| GET /operations/{id} | Status ranije primljene operacije |
| POST /print-jobs | Partnerov zahtjev postojećih paketa i A4 početne pozicije, bez kreiranja novog COD-a |

GLS transport koristi zaseban centralni adapter. Supplier ne poziva GLS s glavnim Hogarovim računom. Nije pretpostavljeno da GLS ima webhook ili idempotency ključ istog formata; treba prilagoditi potvrđenim mogućnostima.

## Omotnica događaja

Obavezno: protocol_version, event_id, tenant_id, supplier_id, source_site_id, aggregate_type, aggregate_id, aggregate_revision, occurred_at UTC, correlation_id i payload. Novac kao cijeli broj centi + currency + tax_basis. Datumi u transportu UTC; radni rasporedi Europe/Zagreb.

Revizije su po određenom agregatu/fondu, ne proizvoljno globalni timestamp. Događaji smiju stići izvan redoslijeda. Isto event_id s drukčijim tijelom je sukob za audit, ne nova promjena. Stara stock revizija ne može vratiti već prodanu količinu.

## Rezervacija

Zahtjev: client_reservation_reference, hub_order_reference, quote_version, location_id, line_items s source product/variation, stock_pool_id, quantity i očekivanim pricing_revision. Odgovor: accepted, reservation_id, expires_at, state, potvrđene cijene/verzije i stavke ili strukturirana odbijenica.

Status uspješno dobivenog HTTP odgovora nije sam po sebi prihvat svih količina. Partial acceptance nije zadana kupčeva suglasnost. Ako cijeli dio nije moguć, vratiti stvarni razlog i koordinirano osloboditi ostatak.

Komitiranje koristi isti token/referencu i dodatnu versioned uputu isporuke. Isti zahtjev uvijek vraća istu narudžbu. Ako token istekne prije commita, ne pokušavati tiho novu kupnju bez nove provjere.

## Uputa isporuke

Obavezna polja: hub_order_reference, supplier_order_reference, instruction_version, mode (DIRECT_TO_CUSTOMER ili HOLD_FOR_BARBERLAND_PICKUP), legal_seller_id, location_id, pickup_window ili pickup_batch_id, prep_deadline, payment_method COD, collection_owner HOGAR u primarnom modelu, shipment_reference, cod_amount_minor i return_address_id.

Dodati origin_channel=barberland, environment, profit_center_id i trajnu origin referencu koju Supplier postavlja u Woo prije statusa/snapshot hookova. `_barberland_origin` nije slobodan kupčev unos. Hybrid je oznaka plana; svaka partnerova uputa i dalje je jednoznačna direct ili hold. Print-job ima postojeće shipment reference, start_position 1–4, printer_format, partnerov print_station i potvrdu ispisa samo ako je korisnik stvarno potvrdi.

Za zajedničku turu partnerova interna faza nema kupčev COD: cod_amount_minor je 0, a konačna naplata nalazi se na Hogarovoj završnoj pošiljci. Kod izravnog slanja COD je maloprodajni dio kupca, nikad partnerovih 70 % nabave. Partner ne smije povećati COD za vlastitu neodobrenu dostavu.

Adresa/kontakt kupca samo za izravnu isporuku i ovlaštene dokumente. Za preuzimanje dovoljni su interni broj, artikli i tura. Nijedan partner ne vidi tuđe artikle, cijene ili maržu.

## Kodovi rezultata

- 200/201: potvrđen rezultat uključujući idempotentan prethodni rezultat.
- 202: trajno prihvaćeno za obradu uz operation_id, još nije izvršeno.
- 400: neispravan schema/novac/količina.
- 401/403: autentikacija ili neovlašteni tenant/podatak.
- 409: neusklađena revizija, drukčiji payload za isti ključ ili stanje koje ne dopušta prijelaz.
- 422: stvarni poslovni razlog poput nedovoljne količine, isteka rezerve ili nemoguće pripreme; definirati konačnu podjelu s 409 u prototipu.
- 429/5xx: privremeno; backoff i kontrolirani ponovni pokušaj.

Timeout nije dokaz neuspjeha: prvo dohvat postojeće operacije/rezervacije/narudžbe. Trajni retry red, ograničeni pokušaji, alarm i alat za oporavak. Ponovno slanje istog događaja koristi istu poslovnu referencu.

## Pouzeća i obračuni

shipment_reference mora jednoznačno povezati Hub, partnera, GLS parcel_id, COD referencu, kupčevu stavku i poslovni kanal. Točne GLS duljine/format potvrditi prema aktualnom API-ju i ugovoru; ne koristiti ovaj nacrt kao GLS payload.

Potvrda doznake nosi provider_reference, settlement_date, gross_collected, deductions i net_transferred. Ukupna bankovna uplata može pokrivati više paketa i kanala; treba kontrolni zbroj i red neusklađenih stavki. Primljeni izvještaj s istom referencom ne smije ponovno knjižiti uplatu.

Mjesečni obračun: settlement_id, period_start/end, revision, line_events, opening_balance, obligations, collections, credits, prior_transfers, closing_balance i status. Potpis/sažetak mora omogućiti dokaz koja je verzija poslana partneru. Izvještaj nije instrukcija banci za plaćanje.


## Izvedeni lokalni podskup 0.2.0 — nije produkcijska API kompatibilnost

Vidi [izvedbu](../engineering/poc-transport.md). Supplier: GET `/health`, `/catalog`, `/reservation/{reference}`; POST `/reserve`, `/commit`, `/cancel`, `/fixture-adjust`. Hub: GET `/health`, `/projection`, `/jobs`, `/jobs/{reference}`; POST `/sync`, `/jobs`, `/event`. Svi su u gornjim namespaceovima, ali nazivi i schema nisu konačni produkcijski ugovor.

HMAC kanonski niz ima šest redaka: metoda, REST route bez `/wp-json`, SHA256 sirovog tijela, timestamp, nonce, key ID. Upiti nisu dopušteni. Key ID je samo `local-peer`, sat ±60 sekundi, nonce 32 heksadecimalna znaka, HMAC-SHA256. Tajne po servisu generira lokalni pripremni alat; nonce se trajno deduplicira u WordPress options i čisti poslije prozora. Replay nonce i poslovna idempotentnost su odvojeni.

Fiksne lokalne adrese/portovi jedini su dopušteni radniku; redirect se ne slijedi s potpisanim tijelom. HTTP bez TLS-a dopušten je samo za loopback POC; to nije način povezivanja stvarnog partnera. Produkcijska rotacija, tenant ovlasti, paginacija i limitiranje još nisu dovršeni. `fixture-adjust` je isključivo testna simulacija promjene odvojene zalihe, ne API za uređivanje produkcijskog skladišta.


### Lokalna GLS simulacija 0.4.0

Potpisani testni Hub API koristi `POST /shipments` za pripremu paketa postojeće potvrđene narudžbe, `POST /shipment-labels` za dohvat probnog PDF-a i `POST /shipment-event` za simulirani događaj pojedinog paketa. Priprema prima `reference`. PDF prima istu referencu i `position` od 1 do 4, a odgovor sadrži `pdf_base64`. Događaj sadrži `reference`, `package`, `event_id` i novi `status`.

Reference paketa nastaju jednom iz potvrđenog Woo naloga i paketa isporuke. Točan ponovljeni događaj ne mijenja noviji status. Simulirani status dostave ne knjiži primitak pouzeća. Cijeli otkaz koordinatora nakon simulirane predaje vraća konflikt. [Izvedba i test](../engineering/poc-mariadb-gls.md)

Od 0.9.0 Hub automatski upisuje `client_reference` pri potvrdi narudžbe. Administrator može jednom vezati `gls_parcel_number` iz MyGLS SearchExport CSV-a uz točnu referencu. `number` zadržava interni probni identifikator. Uvoz CSV-a je na Woo administratorskom ekranu uz provjeru ovlasti i noncea. [Format i koraci](../operations/gls-labels-tracking.md#pregled-mygls-searchexport-csv-a)
