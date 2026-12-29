# DTX/DTZ letöltések bekötése a diatar.eu szerveren

A `Publish download catalog` Action a `main` minden push-a után közzéteszi a
`catalog.json`-t a `catalog` ágon. Az ág csak a katalógust tartalmazza; az
énekeskönyveket nem másolja át. Első élesítés előtt ellenőrizd, hogy az Action zöld,
és a [nyilvános katalógus](https://raw.githubusercontent.com/diatar-eu/diatar-dtxs/catalog/catalog.json)
elérhető. Az Action alapértelmezett `GITHUB_TOKEN`-nel ír, a `catalog` ágra
engedélyezni kell az írását, ha szabály védi az ágat.

## PHP

1. A webgyökéren **kívüli** mappába (például `/home/FIOK/diatar-catalog`) másold
   a `catalog.php` és `books.php` fájlokat ebből a könyvtárból. Hozz létre melléjük
   egy `cache` alkönyvtárat, amelybe a PHP írhat. A PHP 7.3+ `curl` bővítménye és
   a szerverről a `raw.githubusercontent.com` felé HTTPS-kapcsolat szükséges.
2. A `downloads/enektarak/_list.php` tartalmát cseréld erre (a mappa elérési
   útját igazítsd a tárhelyedhez):

   ```php
   <?php
   require '/home/FIOK/diatar-catalog/catalog.php';
   diatar_download_request('dtx');
   ```

   A `downloads/dtz/_list.php` ugyanez, de `diatar_download_request('dtz');`
   hívással. A két lista eddigi oszlopai változatlanok: DTX esetén fájlnév,
   bájtméret, `YYYYMMDDhhmmss` formátumú dátum, csoport, sorrend, hosszú és rövid
   cím; DTZ esetén csak az első három. A dátum a fájl utolsó Git-módosításának
   UTC ideje, nem a tárhelyre másolás ideje, így az átálláskor egyszer néhány
   változatlan fájlt is újként jelezhet a program.
3. Az Énektárak oldal PHP-sablonjában a régi fájllista helyén illeszd be:

   ```php
   <?php require '/home/FIOK/diatar-catalog/books.php'; ?>
   ```

   Ez mindkét listát a katalógusból állítja elő. A linkek a régi, fix címekre
   mutatnak. A beépített JavaScript azért menti a fájlt az eredeti néven, hogy a
   böngésző ne a GitHub nyers szöveges megjelenítőjében nyissa meg a DTX-et. Ha az
   oldal tiltja az inline scripteket, a `<script>` tartalmát a webhely meglévő
   betöltési módjával töltsd be. JavaScript nélkül a közvetlen link megmarad.

## Útvonalak

Ha a tárhely feldolgozza az Apache `.htaccess` fájlokat, a meglévő szabályok elé
tedd a megfelelő szabályt. Az `enektarak` mappa `.htaccess` fájljába:

```apache
RewriteEngine On
RewriteRule ^[^/]+\.dtx$ _list.php [END,NC]
```

A `dtz` mappában ugyanez `\.dtz$` végződéssel. Ezek belső átírások: a PHP az
eredetileg kért nevet látja, és ő adja vissza a külső `302`-t.

Ha nginx szolgálja ki közvetlenül ezeket az útvonalakat, a `server` blokkba
kerüljön a két szabály, a rájuk illeszkedő általános statikus szabály elé:

```nginx
location ~* ^/downloads/enektarak/[^/]+\.dtx$ {
    rewrite ^ /downloads/enektarak/_list.php last;
}
location ~* ^/downloads/dtz/[^/]+\.dtz$ {
    rewrite ^ /downloads/dtz/_list.php last;
}
```

Az átírás a tárhelyen még létező régi fájlokra is fusson le; ne legyen benne
„csak ha a fájl nem létezik” feltétel. Így nem kell törölni a régi példányokat
az átálláshoz. A szabály nem érinti a kottákat, zenei ZIP-eket vagy más
letöltéseket. Ha a tárhely külön CORS-fejlécet is hozzáad, ügyelj arra, hogy
csak egy `Access-Control-Allow-Origin: *` legyen a válaszban.

## Összes DTX letöltése egy ZIP-ben

1. A `dtx-bundle.php`-t másold a már telepített `catalog.php` mellé. A szerveren
   a `curl` mellett a PHP `zip` bővítménye és a `codeload.github.com` felé is
   HTTPS-kapcsolat kell. A meglévő, PHP-ból írható `cache` mappát használja.
2. Hozd létre a `downloads/enektarak/osszes-dtx.php` fájlt a webgyökér alatt:

   ```php
   <?php
   require '/home/orgonam/diatar_catalog/dtx-bundle.php';
   diatar_send_dtx_bundle();
   ```

3. Az Énektárak oldalon a kívánt helyre tedd a linket. Nem kell hozzá új
   átírási szabály, `download` attribútum vagy JavaScript:

   ```html
   <a href="/downloads/enektarak/osszes-dtx.php">Összes DTX letöltése (ZIP)</a>
   ```

Az első kérés letölti az aktuális katalógus commitjához tartozó GitHub
forrásarchívumot, és a katalógusban szereplő DTX-fájlokra szűri. A szerver
`Diatar-DTX.zip` néven adja vissza. A következő kérések addig a kész ZIP-et
kapják, amíg a katalógus commitja nem változik. Új verziónál az első kérés
készíti el az új csomagot; sikertelen előállításnál nem küld hiányos ZIP-et.
Ellenőrzés:

```text
curl -fSL -o Diatar-DTX.zip https://diatar.eu/downloads/enektarak/osszes-dtx.php
unzip -t Diatar-DTX.zip
```

## Ellenőrzés

```text
curl -fsS https://diatar.eu/downloads/enektarak/_list.php
curl -fsS https://diatar.eu/downloads/dtz/_list.php
curl -sSI https://diatar.eu/downloads/enektarak/szvu.dtx
curl -fsSL -o szvu.dtz https://diatar.eu/downloads/dtz/szvu.dtz
```

Az első két kérés listát ad, a harmadik `302`-t és commitazonosítós GitHub-címet,
a negyedik letölti a fájlt. Ellenőrizd a böngészős letöltést az Énektárak oldalon
és a webes Diatárban is. Egy későbbi push után az új katalógus az Action futását
és a legfeljebb egyperces helyi cache lejártát követően jelenik meg; a GitHub
oldali cache is okozhat késést. Ha a GitHub átmenetileg nem érhető el, a PHP a
legutóbbi sikeresen betöltött katalógust adja (ha még nincs ilyen, `503`-at).
