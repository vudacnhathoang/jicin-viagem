# Mapa parcel okresu Jičín

Backend v čistém PHP 8.4 připravuje data pro mapu v MapLibre GL JS. Import stáhne stavové soubory RÚIAN, uloží atributy do SQLite a hranice do vektorových dlaždic. Server vrací JSON a MVT. Uživatelské rozhraní mapy bude samostatná část.

## Spuštění

Z kořene repozitáře vyberte jednu variantu. Obě při prvním spuštění připraví data, pokud chybí. Při dalším spuštění použijí existující databázi a dlaždice.

| Varianta | Příkaz | Předpoklady |
|---|---|---|
| Docker | `make docker` | Docker s Compose v2 a Make |
| Lokální PHP | `make start` | PHP 8.4, Composer 2, Make a pro první import Tippecanoe nebo spuštěný Docker |

Otevřete [přehled dat](http://127.0.0.1:8000/api/meta), [vyhledávání parcely 1854/42](http://127.0.0.1:8000/api/search?q=1854%2F42%20Jicin) nebo [detail parcely](http://127.0.0.1:8000/api/parcels/97638798010). Kořenová cesta vypíše dostupné endpointy. Pro jiný port použijte např. `make start PORT=8080`. Server ukončíte přes Ctrl+C.

První spuštění vyžaduje internet a volné místo na disku. Počítejte s několika GB včetně sestavení obrazu Dockeru. Data stačí připravit před pohovorem. Adresář `data/` obsahuje lokální cache a výstupy importu, v Gitu je vynechaný. Publikace využívá symbolické odkazy a souborové zámky na macOS nebo Linuxu.

### Jednotlivé příkazy bez Make

Pro lokální variantu ověří Composer rozšíření PHP uvedená v [composer.json](composer.json). Závislosti zahrnují PDO SQLite, cURL, ZIP, XMLReader, SimpleXML, iconv, mbstring a zlib. Tippecanoe se hledá v PATH. Pokud chybí, import sestaví a použije obraz z cíle `tiles` v [Dockerfile](Dockerfile).

```sh
composer install
php bin/import.php
php -S 127.0.0.1:8000 -t public public/index.php
```

Docker používá stejnou složku `data/`. Kontejner s API ji připojuje pouze pro čtení.

```sh
mkdir -p data
docker compose build api
docker compose run --rm --user "$(id -u):$(id -g)" import
docker compose up api
```

### Aktualizace a opakování importu

Samotný HTTP server import nespouští. Pro novou měsíční verzi spusťte `php bin/import.php` nebo příkaz pro službu `import` výše. Importér zjistí datum z Atom feedu Jičína, zkontroluje ZIPy a použije jednotné datum pro celou dávku. Pevné datum lze zadat přes `--date=YYYYMMDD`. Dostupnost starších souborů na serveru ČÚZK není zaručena.

Po stažení všech ZIPů včetně číselníků lze stav z 30. 11. 2026 znovu sestavit bez požadavků na ČÚZK. Pro tento režim je třeba mít připravené také Tippecanoe nebo jeho obraz.

```sh
php bin/import.php --date=20261130 --offline
```

## API

Všechny cesty podporují `GET` a `HEAD`. Pro souřadnice používá API WGS84 v pořadí délka, šířka. Výměry jsou v m². ID parcely v JSON je řetězec.

| Cesta | Obsah |
|---|---|
| `/api/meta` | Datum zdroje, počty obcí, KÚ a parcel, součet výměr, číselník druhů pozemku s počty, rozsah mapy a zoomů |
| `/api/ku` | Pole KÚ s obcí, počtem parcel, součtem výměr a průměrem souřadnic definičních bodů pro orientační přiblížení |
| `/api/search?q=1854%2F42%20Jicin` | Pole parcel s číslem, KÚ, obcí, druhem pozemku, výměrou a souřadnicemi pro přesun mapy |
| `/api/parcels/97638798010` | Detail včetně kódů a popisků využití a ochran, odkazů do RÚIAN a Nahlížení do KN |
| `/api/tiles/{z}/{x}/{y}.pbf` | Vektorová dlaždice XYZ, vrstva `parcels`, komprese gzip a cache přes ETag |

Vyhledávání rozpozná ID, parcelní číslo s volitelným poddělením, stavební parcelu (`st. 1`) i název či kód obce nebo KÚ. Diakritika a velikost písmen jsou volitelné. Číslo lze kombinovat s názvem v obou pořadích. Bez `q` je nutný alespoň jeden filtr. Parametry `ku`, `land_type` a `min_area` lze kombinovat. Výchozí `limit` je 20, nejvyšší 100.

```sh
curl -G --data-urlencode 'q=Jičín st. 1' http://127.0.0.1:8000/api/search
curl 'http://127.0.0.1:8000/api/search?land_type=2&min_area=10000&limit=5'
```

Prázdný výsledek hledání je `[]`. Dlaždice mimo pokrytí má stav `204`, shoda `If-None-Match` vrátí `304`. Neplatné parametry vracejí `400`, neznámá parcela nebo cesta `404`, nepovolená metoda `405` a dosud chybějící data `503`. Chyby mají JSON s polem `error`. Nahlížení do KN může na externím webu vyžádat CAPTCHA.

### Napojení MapLibre

Z `/api/meta` použijte `tiles.bounds`, `tiles.minzoom`, `tiles.maxzoom` a šablonu URL doplněnou o původ serveru. Zdroj má typ `vector` a `source-layer` je `parcels`. Atributy `area`, `land_type` a `ku_code` umožňují lokální filtrování. Při kliknutí používejte `feature.id` a detail načtěte přes `/api/parcels/{id}`. Pro výběr více parcel deduplikujte ID, protože jedna parcela může zasahovat do více dlaždic. Pozemky vykreslujte s uvedením zdroje ČÚZK, RÚIAN a data z `source_date`.

## Ověření

```sh
composer test
php tests/http.php http://127.0.0.1:8000
```

První příkaz používá malé testovací soubory a dočasné databáze. Druhý vyžaduje běžící API a kontroluje počty a výměry, vyhledávání, detail, souřadnice dlaždice, kompresi, ETag a chybové odpovědi. V Dockeru použijte po sestavení obrazu `docker compose run --rm api composer test` a při běžícím serveru `docker compose exec api php tests/http.php`.

## Zápisník rozhodnutí

### Proč RÚIAN VFR

Pro výkup pozemků je užitečné vyhledat třeba ornou půdu nad 10 000 m². V kompletním exportu RÚIAN má parcela vedle hranice a čísla také evidovanou výměru, druh pozemku a případné údaje o využití a ochraně. To umožní filtrovat parcely i zobrazit detail ze stejného zdroje. Údaje o vlastnících v něm nejsou.

### Jak najít soubor na webu ČÚZK

1. Na [stránce VFR](https://www.cuzk.gov.cz/vfr) v části **Stažení VFR** přejít na [stahovací služby Atom](https://atom.cuzk.gov.cz/).
2. U současných stavových dat RÚIAN vybrat kompletní datovou sadu VFR a otevřít [seznam souborů v S-JTSK](https://services.cuzk.gov.cz/atom-index/RUIAN-S-K-U/5514/).
3. Vyhledat kód obce `572659` (Jičín). Přímou adresu ZIPu uvádí i [Atom XML pro Jičín](https://atom.cuzk.gov.cz/RUIAN-S-K-U/datasetFeeds/CZ-00025712-CUZK_RUIAN-S-K-U_572659.xml) v atributu `href` odkazu na data.

Pro první kontrolu jsem použil [20261130_OB_572659_UKSH.xml.zip](https://vdp.cuzk.gov.cz/vymenny_format/soucasna/20261130_OB_572659_UKSH.xml.zip). Datum označuje stav k 30. 11. 2026. Podle [popisu VFR, kapitola 4.2.4, strana 33](https://www.cuzk.gov.cz/ruian/Poskytovani-udaju-ISUI-RUIAN-VDP/Vymenny-format-RUIAN-%28VFR%29/DL058RR2-v5-0-Struktura-a-popis-VFR_final.aspx#page=33) znamená `UKSH` úplnou kopii, kompletní sadu, současná data RÚIAN a originální hranice. Soubor `ADR.csv.zip` pro stejnou obec obsahuje adresní místa.

Obec Jičín zahrnuje pět katastrálních území. V souboru je celkem 16 980 parcel, z toho 12 307 v samotném KÚ Jičín. Pro celý okres používám celostátní soubor [ST_UKSG](https://vdp.cuzk.gov.cz/vymenny_format/soucasna/20261130_ST_UKSG.xml.zip) pro výběr obcí okresu `3604` a pro každou obec `OB_<kód obce>_UKSH` ke stejnému datu. Původní kandidát `ST_ZKSG` měl v hlavičce `TypDavky=Prirustek` a obsahoval jen změny. Import proto kontroluje i hlavičku XML. Popisky dodávají [číselníky ISKN](https://cuzk.gov.cz/Katastr-nemovitosti/Poskytovani-udaju-z-KN/Ciselniky-ISKN/Ciselniky-k-nemovitosti.aspx) v CSV s kódováním Windows-1250. ČÚZK je poskytuje v aktuální verzi, import si je ukládá do cache k dané dávce.

### Jak často data obnovovat

Pro první verzi volím úplný měsíční import. Aplikace čte z lokálních dat, takže při posouvání mapy nečeká na odpovědi ČÚZK. Nevýhodou je stáří dat, proto má mapa uvádět datum posledního importovaného stavu.

ČÚZK vydává také [denní změnové soubory pro celou ČR](https://www.cuzk.gov.cz/ruian/Poskytovani-udaju-ISUI-RUIAN-VDP/Vymenny-format-RUIAN-%28VFR%29/DL058RR2-v5-0-Struktura-a-popis-VFR_final.aspx#page=28). Pokud by Viagem potřeboval aktuálnější data, další možností je zpracovávat změny postupně, hlídat vynechané dny, odstraňovat zaniklé parcely a obnovovat dotčené dlaždice.

### Cesta jedné parcely

1. [RuianReader](src/Services/RuianReader.php) čte XML přímo ze ZIPu po záznamech. [ParcelParser](src/Services/ParcelParser.php) sestaví atributy, včetně volitelného poddělení. Identitu určuje ID RÚIAN. V jednom KÚ se mohou vyskytovat dvě číselné řady a tedy i čísla `1` a `st. 1`. Značení vychází z [popisu ČÚZK](https://nv.cuzk.gov.cz/Web/Help/topics/pridaninemovitosticsv_aspx.htm).
2. [GeometryParser](src/Services/GeometryParser.php) zachová vnitřní okruhy polygonu a aproximuje oblouky tětivami s maximální odchylkou 5 cm. [CoordinateTransformer](src/Services/CoordinateTransformer.php) obrátí [Křovákovo zobrazení](https://proj.org/en/stable/operations/projections/krovak.html) a převede datum sedmiparametrovou Helmertovou transformací [EPSG:5239](https://epsg.io/5239). Test porovnává výsledek s PROJ pro stejnou operaci. Uváděná přesnost operace je přibližně metr. Mapa je vhodná pro přehled, geodetické vytyčení hranic vyžaduje jiné podklady.
3. [DistrictImporter](src/Services/DistrictImporter.php) uloží obec, její KÚ a parcely v jedné transakci. Příkaz UPSERT pro parcely se připraví jednou. SQLite drží evidovanou výměru, popisná data a definiční bod pro přílet na parcelu. Ochrany jsou pole JSON, protože jich může být více a zatím se zobrazují jen v detailu.
4. [GeoJsonWriter](src/Services/GeoJsonWriter.php) zapíše jeden polygon na řádek do dočasného GeoJSON. [Tippecanoe](https://github.com/felt/tippecanoe/tree/2.79.0) vytvoří MBTiles. Po kontrole výstupů se mezisoubor odstraní. [TileRepository](src/Repositories/TileRepository.php) při čtení převrací osu Y z XYZ na TMS.
5. [Snapshot](src/Services/Snapshot.php) brání dvěma současným importům pomocí `flock`. Novou dvojici databází sestaví v samostatné složce. Krátký zámek při publikaci chrání čtenáře, kteří otevírají aktuální verzi. Název verze je uložený v `data/publish.lock`, protože Docker Desktop na macOS může dočasně vracet starý cíl přepnutého odkazu. Pro práci s SQLite zůstávají stabilní odkazy `data/parcels.db` a `data/jicin.mbtiles`. Kompletní obnova odstraní i parcely zaniklé mezi dvěma měsíci.

### Plynulost a kontrola výsledků

Ve stavu z 30. 11. 2026 bylo 111 obcí, 240 KÚ a 271 714 parcel. Import vytvořil 8 421 dlaždic pro zoomy 8 až 16. Na vývojovém Macu trvala opakovaná příprava z cache s lokálním PHP a Tippecanoe v Dockeru přibližně 42–46 sekund. Běh celého importu v Dockeru trval přibližně 90 sekund. Jde o orientační časy bez stahování ZIPů a sestavení obrazu.

Při přehledu okresu se malé pozemky nevejdou ani do jednoho pixelu. Pouhé omezení velikosti dlaždic vedlo k tomu, že některé parcely při přiblížení mizely. Proto má každá parcela minimální zoom podle výměry. Pro zoomy 8, 9, 10, 11 a 12 jsou prahy 5 000, 2 500, 1 250, 300 a 75 m². Od zoomu 13 vstupují do generování všechny parcely. Při zjednodušení mohou drobné polygony zaniknout. Dekódováním dlaždic jsem pro tento stav ověřil všech 271 714 různých ID v každé úrovni 14 až 16. Vyhledávání a statistiky vždy pracují s celým okresem.

Nejvíc času nad základní variantu zabraly ověřování souřadnic, zpracování oblouků a otvorů, porovnání velikostí dlaždic a testování výměny dat za běhu. Dalším krokem je na skutečné mapě změřit rychlost vykreslování a zatížení při posouvání v Chrome a Firefoxu. Časy importu ani odezvy API samy o sobě snímkovou frekvenci neprokazují.
