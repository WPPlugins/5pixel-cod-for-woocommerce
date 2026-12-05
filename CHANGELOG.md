# 5pixel COD for WooCommerce – história zmien

## 1.0.1 – 4. 12. 2026

- PDF návod je v pluginovi vo všetkých 13 jazykoch (docs/5pixel-cod-for-woocommerce-<locale>.pdf), staré navod-sk a guide-en sú odstránené.
- Odkaz Dokumentácia otvorí návod podľa jazyka profilu používateľa: presná zhoda, potom rovnaký jazyk (cs → cs_CZ, de_AT → de_DE), inak angličtina.
- Opravený názov pluginu Smart COD for WooCommerce v ponuke importu a v Nástrojoch.
- Návod: doplnené obmedzenie dopravy priamo vo WooCommerce, poradie správ pri viacerých pravidlách, filter Len objednávky / Zobraziť všetky kontroly a vrátenie skladu pri návrate do stavu Dokončená.

## Neuvoľnené

- Prehľad v menu 5pixel delí pluginy na „Platené pluginy“ a „Pluginy zdarma“. Bezplatný plugin má namiesto licencie štítok Zdarma, odkaz „Stránka pluginu“ na 5pixel.sk a pod ním odkaz „Hodnotiť na WordPress.org“. Sekcia bez pluginov sa nezobrazí.
- Funkcia Záloha pri dobierke je odstránená, plugin rieši dobierku len ako celú platbu pri doručení.
- Bezpečnosť: overovací kód sa pošle len vtedy, keď ho objednávka v košíku naozaj vyžaduje, a web má celkový hodinový limit odoslaných kódov.
- Bezpečnosť: bloková pokladňa prijme len platobnú metódu, ktorá v obchode existuje.
- Záznam rozhodnutí neukladá priebežné kontroly prázdnych košíkov a návštevníkov bez e-mailu a PSČ.
- Opravené: pri objednávke z blokovej pokladne chýbal poplatok v okne Dobierka v detaile objednávky.
- Nové: pri produkte sa dá zaškrtnúť „Bez dobierky“ (v úprave produktu aj hromadne). Keď je taký produkt v košíku, dobierka sa skryje, s vlastnou správou pre zákazníka.
- Nové podmienky: predchádzajúce objednávky zákazníka, celková útrata zákazníka, značka produktu, rozsah dátumov a iná fakturačná adresa ako adresa doručenia.
- Nové: k poplatku sa dá pripočítať suma za každý začatý kilogram alebo za každý kus, prípadne až nad zadanú hmotnosť alebo počet.
- Nové: v detaile objednávky sú tlačidlá „Pridať na zoznam blokovaných“ (alebo „Odstrániť zo zoznamu blokovaných“) a „Vynulovať históriu“. Každý zásah sa zapíše do poznámok objednávky.
- Nové: e-mail pre obchod, keď sa zákazník zo zoznamu blokovaných alebo so zlou históriou doručení pokúsi objednať na dobierku. Najviac jeden e-mail za hodinu na zákazníka.
- Nové: záložka Štatistiky s podielom dobierok, percentom neprevzatých zásielok, poplatkami a odmietnutými pokusmi, za zvolené obdobie aj po mesiacoch.
- Nové: návrh textu do zásad ochrany súkromia a história doručení v nástrojoch WordPressu na export a vymazanie osobných údajov. Zoznam blokovaných sa pri vymazaní ponechá a plugin na to upozorní.
- Pri odinštalovaní so zapnutým mazaním dát sa zmaže aj označenie produktov „Bez dobierky“.
- Nové: tabuľka „Dobierka podľa spôsobu dopravy“ v záložke Poplatky. Pri každej doprave sa dobierka zapína alebo vypína a dá sa jej zadať vlastný poplatok, s hranicou „Bez poplatku od“. Prázdny poplatok = rozhodnú pravidlá poplatkov.
- Nové: v Overení e-mailu sa dá zvoliť, kde si plugin overenie zapamätá: v prehliadači a v účte prihláseného zákazníka (predvolené), len v prehliadači, alebo pre e-mail na akomkoľvek zariadení. Overenie v prehliadači je v cookie podpísanej webom, bez e-mailu.
- Nové: návod v PDF po slovensky a anglicky priamo v plugine (priečinok docs). Odkaz Dokumentácia otvorí slovenský návod v slovenskej a českej administrácii, inak anglický.
- Opravené nefunkčné odkazy: Dokumentácia vedie na návod v plugine, Podpora do Klientskej zóny 5pixel, stránka pluginu na 5pixel.sk.
- Nové: pri každej sume (tabuľka dopráv, pravidlá poplatkov, minimum, maximum, príplatok, sumy v iných menách) je napísané, či sa zadáva s DPH, bez DPH, alebo či sa poplatok nezdaňuje. Pod sumami je veta, kde sa to mení.
- Nové: na stránke WooCommerce → Nastavenia → Platby → Dobierka je tlačidlo „Nastaviť pravidlá dobierky“, ktoré otvorí nastavenia pluginu.
- Príprava na WordPress.org: readme doplnené o dokumentáciu, podporu a licencie fontov.
- Nové: pri stave „Neprevzatá dobierka“ sa tovar vráti na sklad ako pri zrušenej objednávke (dá sa vypnúť). Keď sa objednávka vráti do stavu Spracováva sa, sklad sa znova odpočíta.
- Nové: história doručení rozpozná zákazníka aj podľa adresy doručenia (ulica s číslom domu a PSČ, uložené ako hash), takže pomôže aj vtedy, keď zákazník zmení e-mail a telefón. Dá sa vypnúť.
- Nové: podmienka „Otvorené dobierky zákazníka“, teda koľko objednávok na dobierku zákazník ešte nemá vybavených (čaká na platbu, pozastavená, spracováva sa).
- Nové: tlačidlo „Prepočítať“ v úprave objednávky pridá, upraví alebo odstráni poplatok za dobierku podľa pravidiel, aj pri objednávkach vytvorených v administrácii. Ručne pridaný poplatok ostane.
- Nové: voľba, aby hranica „Bez poplatku od“ odpočítala aj zľavy, ktoré iný plugin pridáva ako záporný poplatok (vernostné odmeny).
- Nové: stavy objednávky od pluginu dopravcu (napríklad „Vrátená“) sa dajú nastaviť tak, aby sa objednávka na dobierku sama zmenila na „Neprevzatá dobierka“. Pre integrácie je akcia `wdob_parcel_returned`.
- Nové: pri prvej aktivácii plugin pridá zapnuté pravidlo bez dobierky pre predplatné, darčekové poukazy a súbory na stiahnutie.
- Woo Veľkoobchod: skupina veľkoobchodu sa berie len pri schválenom zákazníkovi. Keď veľkoobchod skrýva ceny, informácia o dobierke na webe ani názov platby neukáže sumu poplatku.
- Opravené: poplatky iných pluginov sa do súčtu košíka započítajú aj počas výpočtu poplatkov.

## 1.0.0 – prvé vydanie

- Poplatok za dobierku: pevná suma, percento z košíka alebo oboje, s minimom, maximom, zaokrúhlením nahor, vlastným názvom a DPH. Pre každú menu môžete zadať vlastnú sumu.
- Poplatok sa pripočíta ako bežný poplatok objednávky, takže ho vidia faktúry, Packeta aj e-maily. Pri výbere dobierky ho zákazník vidí aj v názve platby.
- Pravidlá s podmienkami: krajina, kraj, PSČ (aj rozsahy a hviezdička), mesto, doprava, zóna, hosť alebo prihlásený zákazník, rola, konkrétne účty, e-mail (aj celá doména), telefón, nákup na firmu, požadovaná faktúra, produkty, kategórie, štítky, triedy dopravy, SKU, druh produktu (virtuálny, na stiahnutie, predplatné, rezervácia, poukaz, na objednávku, v akcii), suma, počet kusov, hmotnosť, sklad, kupóny, mena, jazyk, deň a čas, opakované pokusy v pokladni, história doručení, predajcovia a veľkoobchodné skupiny. Platí prvé pravidlo, ktorého všetky podmienky sedia.
- Obmedzenie dobierky: dobierku môžete skryť alebo ponechať so zobrazeným dôvodom, prečo nie je dostupná.
- Overenie e-mailom: pred dobierkou môže zákazník potvrdiť e-mail kódom. Overenie si plugin zapamätá na nastavený počet dní.
- Ochrana pred nevyzdvihnutými zásielkami: plugin si pamätá, kto zásielku nevyzdvihol (nový stav objednávky „Nevyzdvihnutá dobierka“), a takémuto zákazníkovi dobierku skryje alebo vyžiada overenie e-mailu. Spoľahlivým zákazníkom ju povolí podľa úspešnosti alebo série doručení.
- Zoznam blokovaných e-mailov, telefónov a PSČ.
- Záznam rozhodnutí: pri každej pokladni vidíte, prečo bola dobierka dostupná alebo nie a aký poplatok sa použil.
- Funguje v klasickej aj blokovej pokladni a pri platbe už vytvorenej objednávky.
- Informácia o dobierke na webe: skratka [wdob_info], blok pre Gutenberg a widget pre Elementor.
- Prenos nastavení z pluginu Smart COD jedným kliknutím, export a import nastavení.
- Spolupracuje s Polylang, WPML, TranslatePress, viacerými menami (WPML, WOOCS, CURCY, Aelia a ďalšie), WooCommerce Subscriptions, LatePoint, darčekovými poukazmi, Dokan, WCFM, WP Rocket a LiteSpeed Cache.
- Preklady: slovenčina, čeština, angličtina, nemčina, maďarčina, poľština, ukrajinčina, rumunčina, chorvátčina, slovinčina, francúzština, taliančina a španielčina.
