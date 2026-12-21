# RC.3 katalog – implementacijski plan

**Cilj:** stvarni lokalni Woo artikli u Hub planu, rezervaciji i obračunu.
**Spec:** ../specs/2026-12-21-rc3-catalogue-design.md

1. Testovi domenskog identiteta, validacije profila i karte; negativni slučajevi duplikata i nepripadajućeg artikla. Implementirati centralni ugovor kataloga.
2. Testovi povezivanja skice s origin/ID/identifikatorom, odobrene nabave i Woo prodajne cijene. Implementirati projekciju kod Huba i autoritativnu lokalnu selekciju kod Suppliera.
3. Provjeriti da checkout i red poslova koriste isti identitet te da stara fixture grana radi.
4. Izvršiti lokalne domenske, MyGLS, klasične i HPOS testove. Ne proglasiti spremnost bez stvarnog prolaza.
5. Zasebni koraci: konfigurabilni HTTPS transport i autorizacija, GLS stvarne adresnice i statusi, skaliranje pohranâ, reproduktibilni build i CI; vanjski dokazi ostaju otvoreni.
