# Mapa parcel okresu Jičín

## Zápisník rozhodnutí

### Proč RÚIAN VFR

Pro výkup pozemků je užitečné vyhledat třeba ornou půdu nad 10 000 m². V kompletním exportu RÚIAN má parcela vedle hranice a čísla také evidovanou výměru, druh pozemku a případné údaje o využití a ochraně. To umožní filtrovat parcely i zobrazit detail ze stejného zdroje. Údaje o vlastnících v něm nejsou.

### Jak najít soubor na webu ČÚZK

1. Na [stránce VFR](https://www.cuzk.gov.cz/vfr) v části **Stažení VFR** přejít na [stahovací služby Atom](https://atom.cuzk.gov.cz/).
2. U současných stavových dat RÚIAN vybrat kompletní datovou sadu VFR a otevřít [seznam souborů v S-JTSK](https://services.cuzk.gov.cz/atom-index/RUIAN-S-K-U/5514/).
3. Vyhledat kód obce `572659` (Jičín). Přímou adresu ZIPu uvádí i [Atom XML pro Jičín](https://atom.cuzk.gov.cz/RUIAN-S-K-U/datasetFeeds/CZ-00025712-CUZK_RUIAN-S-K-U_572659.xml) v atributu `href` odkazu na data.

Pro první kontrolu jsem použil [20261130_OB_572659_UKSH.xml.zip](https://vdp.cuzk.gov.cz/vymenny_format/soucasna/20261130_OB_572659_UKSH.xml.zip). Datum označuje stav k 30. 11. 2026. Podle [popisu VFR, kapitola 4.2.4, strana 33](https://www.cuzk.gov.cz/ruian/Poskytovani-udaju-ISUI-RUIAN-VDP/Vymenny-format-RUIAN-%28VFR%29/DL058RR2-v5-0-Struktura-a-popis-VFR_final.aspx#page=33) znamená `UKSH` úplnou kopii, kompletní sadu, současná data RÚIAN a originální hranice. Soubor `ADR.csv.zip` pro stejnou obec obsahuje adresní místa.

Obec Jičín zahrnuje pět katastrálních území. V souboru je celkem 16 980 parcel, z toho 12 307 v samotném KÚ Jičín. Pro celý okres použijeme celostátní soubor `ST_UKSG` pro výběr obcí okresu `3604` a pro každou obec stáhneme `OB_<kód obce>_UKSH` ke stejnému datu.

### Jak často data obnovovat

Pro první verzi volím úplný měsíční import. Data půjde předem uložit do SQLite a připravit z nich vektorové dlaždice. Při posouvání mapy tak aplikace nebude čekat na odpovědi ČÚZK. Nevýhodou je stáří dat, proto má mapa uvádět datum posledního importovaného stavu.

ČÚZK vydává také [denní změnové soubory pro celou ČR](https://www.cuzk.gov.cz/ruian/Poskytovani-udaju-ISUI-RUIAN-VDP/Vymenny-format-RUIAN-%28VFR%29/DL058RR2-v5-0-Struktura-a-popis-VFR_final.aspx#page=28). Pokud by Viagem potřeboval aktuálnější data, další možností je zpracovávat změny postupně, hlídat vynechané dny, odstraňovat zaniklé parcely a obnovovat dotčené dlaždice.
