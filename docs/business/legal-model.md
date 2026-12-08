# Poslovni i pravni model

Status: korisnik je potvrdio **preprodaju bez vlastitog lagera** i tok Frisko → Hogar → kupac. Usporedba drugih modela ispod je objašnjenje, ne otvoreni izbor. Konkretni ugovori, porezne osnovice i integracijska provedba nisu time verificirani. Vanjske izvore vidi u [popisu](../project/sources.md).

## Pravna osoba i brend

Korisnik navodi: Hogar vodi Nishman i Echosline; Hogar sklapa ugovor s Friskom za Barberland. Zasebno vodstvo Barberlanda može imati svoje ovlasti, budžet, analitiku i interni rezultat unutar Hogara. Time ne nastaje novi OIB, pravna odgovornost ili drugi zakonski prodavatelj.

Potvrđeni projektni prikaz je Barberland kao brend/prodajni kanal, s Hogarom kao trgovcem. Barberland vode Ivan i Jan, Nishman Jan, Echosline i Hogar Zoran. Interna raspodjela rezultata Barberlanda je 50/50 Ivanu/Janu. To ne stvara novu pravnu osobu. Puni registrirani podaci, status PDV-a i ovlasti još nisu verificirani.

Ako kasnije postoji stvarno novo društvo Barberland, trebaju novi ugovori ili uredan prijenos, odvojene bankovne/GLS postavke i pravila knjiženja. Naplata preko Hogara za drugo društvo ne smije se samo uključiti tehničkom promjenom naziva.

## Usporedba za mašinicu 100 EUR

| Pitanje | Preprodaja bez vlastitog lagera | Posredovanje/zastupanje uz proviziju | Komisija |
| --- | --- | --- | --- |
| Bit odnosa | Hogar kupuje od Friska i prodaje kupcu | Frisko prodaje kupcu; Hogar ugovoreno posreduje ili zastupa | Komisionar obavlja posao u svoje ime za račun komitenta |
| Predloženi računi u ilustraciji | Frisko → Hogar 70; Hogar → kupac 100 | Frisko → kupac 100; Hogar → Frisko ugovorena usluga/provizija | Potrebna posebna pravna/porezna razrada; nije sinonim prethodnog stupca |
| Što zarađuje Hogar | Trgovačku razliku, prije dostave i ostalih troškova | Naknadu za uslugu po ugovoru | Ugovorenu komisijsku naknadu i odgovarajuće obveze |
| Prodavatelj prema kupcu | Hogar | Frisko, ako je tako stvarno i transparentno ugovoreno | Ne pojednostavnjivati kao Frisko uvijek prodavatelj jer komisionar nastupa u svoje ime |
| Tko fizički šalje | Može Frisko ili Hogar | Može Frisko ili ugovoreni izvršitelj | Logistika sama ne određuje pravnu kvalifikaciju |
| Mješovita košarica | Jedan prodavatelj uz više izvršitelja isporuke | Više prodavatelja i njihovih odnosa s kupcem | Dodatna složenost |

Riječ „provizija” u razgovoru nije dovoljna da odredi ugovor. ZOO posebno uređuje komisiju (čl. 785), trgovinsko zastupanje i posredovanje (čl. 835). Za samo posredovanje nalog nije automatsko ovlaštenje za primitak ispunjenja: čl. 837 predviđa posebnu pisanu punomoć. Ovo su razlike pravnih instituta, ne tvrdnja da jedan naziv ugovora rješava cjelokupnu platformsku naplatu. [S01]

## Zašto je odabrana preprodaja

Projekt želi jednu trgovinu, zajedničku košaricu, jednu dostavnu politiku, objedinjavanje različitih artikala i centralnu naplatu na Hogarov račun. To je jednostavnije objasniti kupcu i razviti uz Hogar kao prodavatelja. Vlastiti fizički lager ne mora postojati: Frisko može isporučiti artikl po nalogu za već ostvarenu prodaju uz dogovorenu odgodu plaćanja.

Ta jednostavnost znači da Hogar ne može kupca samo preusmjeriti partneru i proglasiti da nema odgovornost. Kod prodaje potrošačima obveze prodavatelja za neispravnu robu ostaju relevantne i kad pakiranje obavlja drugi subjekt. [S03] Operativna podjela reklamacije s Friskom uređuje njihov međusobni odnos, ne ukida kupčeva prava.

Nisu univerzalno potvrđena pravila prijenosa vlasništva, rizika, povrata, trenutka nabave i nastanka partnerove tražbine. Treba ih urediti; ne pretpostaviti da je svaka B2B nabava poništena samom činjenicom da krajnji kupac nije preuzeo paket.

## Provizija nije automatski 30 EUR konačnog računa

Kod preprodaje 100/70 je primjer prodajne i nabavne vrijednosti na istoj osnovici. Kod usluge posredovanja potrebno je posebno definirati je li 30 ugovorena naknada bez PDV-a, s PDV-om ili postotak određene osnovice. Ne preslikavati iste iznose bez obračuna poreza.

Kada se kupac naplaćuje u korist stvarnog prodavatelja preko druge osobe, ugovor i ovlaštenja moraju pratiti taj odnos. Ne pretpostavljati da GLS naljepnica ili WooCommerce narudžba određuju porezni tretman.

## Nishman i Echosline unutar Hogara

Ako je pravna osoba ista, prijenos robe ili interni rezultat Barberlanda prema Nishmanu/Echoslineu jest interni upravljački obračun. Ne stvarati vanjski račun Hogar → Hogar, vanjsku isplatu sebi ili drugi prihod od iste maloprodaje. Partnerov dodatak može tehnički upravljati zalihom na tim stranicama, ali financijski partner ima oznaku internal_same_entity.

Operativno Nishman i Echosline jesu obični dobavljači s odvojenim vodstvima, cijenama i izvještajima. Oznaka internal_same_entity ne smije sakriti njihov zasebni upravljački saldo. Za Barberlandovu Nishman prodaju Jan ne dobiva drugu Nishman proviziju: izvorni nalog mora biti označen Barberland, stopa tog Nishman obračuna 0. Pravila [integracije](../specifications/nishman-commission.md) i [podjele 50/50](management-shares.md) odvojena su.

Zajednički GLS račun ne znači zajednički prikaz svih podataka svim vodstvima. Pristup Barberlandovim narudžbama i podaci o doprinosu drugih kanala moraju biti ograničeni u aplikaciji. Konačne ovlasti prema banci/GLS-u ovise o ugovoru i administraciji tih sustava.

## Računi, mjesečni obračun i fiskalizacija

Mjesečni obračun prikazuje obveze i uplate; nije sam po sebi račun ili eRačun. Rok plaćanja i trenutak izdavanja računa nisu ista stvar. Prema službenom objašnjenju Porezne, od 2026. primjenjuju se fazne B2B obveze eRačuna, ovisno o PDV statusu, a proširenje za obveznike izvan PDV-a slijedi od 2027. [S02]

Hogar koristi Synesis, ali **svi računi izrađuju se ručno**. Jedina sadašnja veza prema webu jest slanje Nishmanove zalihe, bez automatskog importa narudžbi ili izdavanja računa. U POC-u ne razvijati Synesis adapter ni novu fiskalizaciju. Plugin priprema jasan popis za ručnu obradu s jednom izvornom prodajom; interni Nishman/Echosline nalog nije drugi račun kupcu. Buduća automatizacija računa zahtijeva zaseban opseg.

## Što potvrditi

1. Provedbu već potvrđene preprodaje i Hogara kao prodavatelja u ugovorima/Synesisu.
2. Status PDV-a i osnovice cjenika, 7 EUR i eventualnih naknada.
3. Nabavni cjenik ili točna formula rabata po stavci; dopuštena izmjena cijena.
4. Dospijeće računa i pravila obračuna naplaćenih/nepreuzetih/povratnih stavki.
5. Odgovornost za pakiranje, pogrešan artikl, servis, povrat i transportnu štetu.
6. GLS ovlaštenja i lokacije; centralni primitak naplate za robu koju preuzima kod Friska.
7. Kupčeve obavijesti, prodajni uvjeti, obrada osobnih podataka i čuvanje dokumentacije.
