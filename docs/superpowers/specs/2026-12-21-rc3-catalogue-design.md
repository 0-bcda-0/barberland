# RC.3 – katalog i rezervacije na izoliranim Woo kopijama

Cilj: povezati već uvezene Woo skice s autoritativnim artiklom dobavljača bez pretvaranja javne maloprodajne cijene u nabavnu cijenu. Početno biramo eksplicitne lokalne profile i odobreni cjenik (centi); ne generaliziramo automatski cijeli katalog. Alternativa je automatsko preuzimanje svih Woo proizvoda, što odbacujemo zbog opasnosti nenamjerne prodaje i nepoznate nabave. Postojeći fixture način ostaje regresijska baza. Novi način rada ostaje zaključan na loopback; bez produkcijskog deploya.

Identitet: strogo `BLITEM-<supplier>-<Woo ID>`, ne SKU sam za sebe. Hub prepoznaje uvezenu skicu preko točne kombinacije origin/ID/SKU ili EAN, nikad samog SKU-a. Dobavljač odobrava artikl i nabavnu cijenu iz vlastitog profila, Hub ne kreira drugi proizvod niti prepisuje sadržaj ili prodajnu cijenu. Omogućavanje prodaje je zaseban ručni postupak objave. Promjena ili nestanak mapiranja zatvara prodaju; postojeće narudžbe ostaju u dnevniku.

Produkcijska sigurnost, GLS adresnice i stvarne doznake, Synesis i pravni model ostaju zasebni gateovi. Nema pristupa produkciji ni stvarnih podataka.
