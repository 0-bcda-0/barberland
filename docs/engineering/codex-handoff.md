# Nastavak razvoja Barberlanda u Codexu

## Polazište

Kreni od aktualnog `main` u repozitoriju `0-bcda-0/barberland`. Verzija 0.9.0 na commitu `70e4083` povezuje GLS pakete prema jedinstvenoj Referenci klijenta iz SearchExporta. Hub i Supplier rade na izoliranim Woo kopijama, a zasebni katalog ima svoj dodatak. Dokazi prethodnog prolaza su u [provjeri 0.9.0](verification-0.9.0.md). Prvo pročitaj [AGENTS.md](../../AGENTS.md), [odluke](../project/decisions.md) i [roadmap](../project/roadmap.md).

## Stanje 11. prosinca 2026.

Kandidat 1.0.0-rc.2 je na grani `pilot/kandidat-1.0`. Sadrži oba ZIP-a, okruženje iz javnih distribucija i postupak isključenja. [Opis, naredbe i granice](pilot-candidate.md) · [izvještaj](../../reports/pilot-1.0.0-rc.2.json). Tadašnji izvještaj je polazište; naknadni review identificirao je i tehničke gateove.

## Stanje 21. prosinca 2026.

RC.3 radna grana polazi od kandidata 8048070. [Aktualne promjene i otvoreni gateovi](rc3-status.md). Nastavi s te grane; nemoj pretpostaviti da je kandidat spreman za produkciju.

## Nastavak prema izdanju 1.0.0

Razvoj nastavi od PR-a #2 i potvrđenog RC.3 commita `15790aa`. Cilj je spremnost svih ključnih tokova, lokalne provjere na klasičnoj Woo pohrani i HPOS-u, provjera izoliranog HTTPS para, povrat migracija, reproducibilni ZIP-ovi i završna odluka o objavi. Prvo se provjeravaju autentikacija, ponovni pokušaji i izolacija partnera. [Opseg testnog okruženja](../project/decisions.md#odobreni-staging-za-pripremu-izdanja-100)

## Cilj i kriteriji isporuke

Dovrši prvi kandidat za ograničeni Barberland pilot. Isporuči kod, instalacijske ZIP-ove Hub i Supplier dodataka, ponovljiv postupak pokretanja, izvještaj testova i postupak isključenja ili povratka prethodne verzije u jednom PR-u.

1. Na zasebnim Woo kopijama konfiguriraj Hub i dobavljače preko njihovih profila. Pokrij odabir artikala i varijacija, jednokratni uvoz sadržaja i slika te naknadnu sinkronizaciju zalihe koja čuva Barberlandove cijene i sadržaj. Provjeri izolaciju dobavljača i da postojeće Woo narudžbe i katalozi ostanu odvojeni od Barberland toka.
2. Dovedi narudžbu do kraja kroz izravno slanje i objedinjavanje te provjeri i hibrid s više paketa. Kupcu prikaži rokove i iznose, dobavljaču njegov Woo podnalog i uputu za slanje ili preuzimanje. Na lokalnom toku obuhvati konkurentnu rezervaciju zalihe, ponavljanje zahtjeva, oporavak nakon djelomičnog kvara te cijeli i djelomični otkaz prema [dogovorenim pravilima](../operations/cancellations.md).
3. Završi logistiku preko testnog adaptera prema [GLS postupku](../operations/gls-labels-tracking.md). Provjeri jedno kreiranje adresnice po paketu, ponovni ispis i A4 položaje 1–4, praćenje i GLS uvoz po Referenci klijenta. Iskazuj stvarnu isporuku i potvrđenu doznaku odvojeno.
4. U obračunu s testnim podacima pokaži obvezu po dobavljaču i dogovorenu podjelu 50/50 nakon zajedničkih troškova. Pokrij povrate i korekcije s vezom na izvorni zapis. Za pravila koristi [obračune](../business/settlements.md).
5. Pokreni domenske i GLS testove, regresiju kataloga i end-to-end provjere na oba Woo načina pohrane prema [postojećim provjerama](verification-0.9.0.md). Ako nedostaje lokalno okruženje za test, reproduciraj ga iz javnih distribucija WordPressa i WooCommercea i sintetičkih podataka te zapiši naredbe. Izvještaj navodi što je zaista izvršeno i što još ovisi o stvarnim podacima. Produkcijsku spremnost potvrdi tek nakon provjera sa stvarnim odobrenim integracijama.

Redoslijed odredi prema ovisnostima. Nastavljaj kroz implementaciju, popravke, ponovne testove i pakiranje bez traženja potvrde na kraju svake faze. Vanjsku ovisnost zapiši i nastavi sve neovisne zadatke. Stani kada su kriteriji za kandidat ispunjeni ili kada preostali posao zahtijeva konkretan pristup, podatak ili odluku.

## Opseg i vanjske provjere

- Rad se odvija u repozitoriju i na izoliranim Woo kopijama. Za stvarni pilot, promjene na hostingu i rad s produkcijskim integracijama vrijedi **MASTER RULE** iz AGENTS.md. Nishman, Echosline, Frisko i zajednički hosting izvan su opsega ove predaje. Za lokalne testove koristi sintetičke kupce, iznose i zalihe.
- Jan je 11. prosinca 2026. javio da je poslao stvarni **Nishman** paket s Referencom klijenta. Očekuje da će oko tjedan dana kasnije provjeriti vidi li se referenca u dokumentaciji ili prikazu uplate. Rezultat je otvoren. Provjeri razlikuju li se podaci u MyGLS popisu paketa, dokumentu doznake i prikazu banke. Ako je uplata zbirna, treba utvrditi po kojem podatku je moguće povezati dokument doznake s bankovnim priljevom. Nishmanova pošiljka služi kao dokaz prikaza reference i zadržava Nishman prodajni izvor. Prvi prolaz na Hogarovu Barberland toku ostaje zasebna provjera.
- Stvarni izvještaj doznake, ePortal/Synesis i produkcijski dobavljači ostaju vanjske provjere. Za njih koristi anonimizirane uzorke kad ih korisnik dostavi. Zadrži testni adapter i kontrolirane postupke do provjere stvarnog toka.

## Naredba za novi Codex razgovor

```text
/goal Dovrši Barberland kandidat za pilot od aktualnog main prema docs/engineering/codex-handoff.md i AGENTS.md. Rješavaj greške i nastavljaj kroz sve faze do testiranog PR-a s oba ZIP-a i ponovljivim testovima. Dok čekaš stvarni GLS dokaz, dovrši sav neovisan posao na izoliranim Woo kopijama.
```
