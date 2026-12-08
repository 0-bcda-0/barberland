# Sintetički primjeri

Datoteke u ovom direktoriju ilustriraju predloženi projektni format i aritmetiku, ne postojeću implementaciju ili stvarne GLS zahtjeve. Nema stvarnih kupaca, kontakata, IBAN-a ili vjerodajnica.

- [shipment-plan.json](shipment-plan.json): dva izravna paketa, centralni primatelj naplate Hogar, roba 100 + 50, COD ukupno 150.
- [settlement-cases.json](settlement-cases.json): centralni i sekundarni modeli za provjeru aritmetike. Sve novčane vrijednosti su centi; tax_basis je označen kao ilustrativan i ne služi produkcijskom obračunu PDV-a.

Za stvarni razvoj treba izraditi i provjeriti formalne schema ugovore, migracije i integracijske testove. Podaci ispod nisu produkcijske postavke.
