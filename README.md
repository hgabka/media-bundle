# hgabka/media-bundle

Médiakezelő (média-könyvtár) bundle Symfonyhoz és Sonata Adminhoz: mappastruktúrába rendezett fájlok, képek, PDF-ek és távoli (YouTube/Vimeo/Dailymotion videó, SoundCloud hang, slideshow) elemek feltöltése, kezelése, kiválasztása űrlapokból és CKEditorból, Imagine alapú képátméretezéssel. A Kunstmaan MediaBundle ötleteire épül.

## Telepítés

```bash
composer require hgabka/media-bundle
```

```php
// config/bundles.php
Hgabka\MediaBundle\HgabkaMediaBundle::class => ['all' => true],
```

Függőségek: `hgabka/utils-bundle`, `liip/imagine-bundle`, `knplabs/gaufrette`, `twig/intl-extra`. Az entitások táblái (`hg_media_media`, `hg_media_folders`, + fordítás táblák) Doctrine migrációval hozhatók létre. A kezdő mappákat a `DataFixtures\ORM\FolderFixtures` tölti be.

Routing (`config/routes.yaml`):

```yaml
hgabka_media:
    resource: '@HgabkaMediaBundle/Resources/config/routing.yaml'

hgabka_media_public:
    resource: '@HgabkaMediaBundle/Resources/config/routing_public.yaml'
```

Az útvonalak: `/media/…` (média-műveletek, chooser), `/media/folder/…`, `/media/icon-font/…`, `/media/public/…` (nyilvános letöltés/megjelenítés).

Frontend: az `assets/` (JS, CSS) és a `package.json` a médiakezelő UI-hoz tartozik; a Webpack Encore konfigot (`webpack.config.js`) a projektbe kell illeszteni.

### Repók

A hgabka csomagok nem szerepelnek a Packagiten, ezért a projekt `composer.json`-jában fel kell venni a repóikat (a függőségek saját `repositories` mezőjét a Composer nem olvassa). A repók nyilvánosak, az `https` url-ekhez nem kell SSH kulcs. Aki GitHub SSH kulccsal dolgozik, használhatja a `git@github.com:hgabka/<név>.git` url-eket is. Kulcs nélkül az anonim GitHub API kérés-limit (60/óra) miatt a Composer előbb-utóbb tokent kérhet.

```json
"repositories": [
    {"type": "vcs", "url": "https://github.com/hgabka/utils-bundle.git"},
    {"type": "vcs", "url": "https://github.com/hgabka/doctrine-translatable.git"},
    {"type": "vcs", "url": "https://github.com/hgabka/doctrine-translatable-bundle.git"},
    {"type": "vcs", "url": "https://github.com/hgabka/acl-bundle.git"},
    {"type": "vcs", "url": "https://github.com/hgabka/security-acl.git"},
    {"type": "vcs", "url": "https://github.com/hgabka/media-bundle.git"}
]
```

## Konfiguráció

```yaml
# config/packages/hgabka_media.yaml
hgabka_media:
    liip_imagine_cache_prefix: uploads/cache
    liip_imagine_web_root_dir: '%kernel.project_dir%/public'
    soundcloud_api_key: YOUR_CLIENT_ID
    remote_video:
        vimeo: true
        youtube: true
        dailymotion: true
    enable_pdf_preview: false          # elavult, nem csinál semmit (a PDF-előnézet megszűnt)
    blacklisted_extensions: [php, htaccess]
    folder_depth: 4                    # a feltöltött fájlok almappa-mélysége a fájlrendszerben
    protected_media_download_role: ROLE_MEDIA_ADMIN
    default_ckeditor_folders:
        images: imageroot              # mappa `internal_name`-je
        files: fileroot
```

Paraméterek (felülírhatók): `hgabka_media.upload_dir` / `hgabka_media.media_path` (alapból `/uploads/media/`, a `public/` alatt), `hgabka_media.protected_media_path` (`data/media/`, a projekt gyökerében, webről nem elérhető).

A bundle `prepend`-del a Twig (globálisok: `upload_dir`, `mediabundleisactive`, `mediamanager`) és a LiipImagine konfigurációba is beír (`imagine_filters.yaml`: `media_list_thumbnail`, `media_detail_thumbnail`, stb.), valamint saját `CacheManager`, `WebPathResolver`, `ImagineController` osztályokra cseréli a LiipImagine megfelelőit, és `BackgroundFilterLoader`-t regisztrál.

## Képszerkesztő

A helyi JPEG, PNG és WebP médiák adatlapján (a média admin `create` jogával) a „Szerkesztés” gomb vágást (szabad vagy rögzített képarány), forgatást és tükrözést ad. A szerkesztő a böngészőben, canvason dolgozik, a szerveren nem kell hozzá képkezelő könyvtár. A mentés új médiát hoz létre ugyanabban a mappában, az eredeti nevével, leírásával és copyright adatával; az eredeti megmarad. A JS és a CSS a `public/bundles/hgabkamedia/` alól jön (`bin/console assets:install`), webpack-fordítás nem kell hozzá.

### Fókuszpont

A szerkesztőben a „Fókuszpont” gombbal megjelölhető a kép lényeges pontja (kattintás vagy húzás). Ha csak a pont változik, a meglévő médiára mentődik (a média admin `edit` jogával), másolat nem készül; ha a kép is módosul, az új média kapja, a vágással, forgatással és tükrözéssel együtt mozgatva. Új fájl feltöltése a pontot törli.

A sablonban a `media.focusPosition` CSS-értéket ad (`"30% 70%"`, pont nélkül `"50% 50%"`), a `media.focusPoint` pedig `{x, y}` százalékban vagy `null`:

```twig
<img src="{{ asset(media.url) }}" alt="{{ media.name }}"
     style="width: 100%; height: 300px; object-fit: cover; object-position: {{ media.focusPosition }}">

<div style="background-image: url('{{ asset(media.url) }}'); background-size: cover; background-position: {{ media.focusPosition }}"></div>
```

**Ha nincs megadva pont**, a `focusPosition` értéke `50% 50%`. Az `<img>`-en ez semmit nem változtat, mert az `object-position` alapértéke is ez. Két esetben viszont más lesz a megjelenés:

- háttérképnél: a `background-position` alapértéke `0% 0%` (bal felső sarok), a kép ezentúl középre igazodik;
- ha a sablon vagy a CSS már mást ad meg (pl. `object-position: top` portréknál): a beírt `style` felülírja, és pont nélkül is középre kerül a kép.

Ilyenkor csak akkor írd ki, ha van pont, így a meglévő CSS marad érvényben:

```twig
<img src="{{ asset(media.url) }}" alt="{{ media.name }}"
     {% if media.focusPoint %}style="object-position: {{ media.focusPosition }}"{% endif %}>
```

Ha maga a média is hiányozhat, azt a szokásos `{% if media %}` feltétellel kell kezelni, mint a `media.url` miatt is.

A pontnak akkor van hatása, ha a kép vágva jelenik meg (`object-fit: cover`, `background-size: cover`). A szerveren vágó LiipImagine szűrők (`mode: outbound`) nem veszik figyelembe: ha ilyennel kicsinyítesz, előtte vágatlan méretet kérj (`mode: inset`).

## Működés

### Entitások

- `Folder` – hierarchikus (nested set: `lft`/`lvl`/`rgt`), fordítható mappa (`FolderTranslation`), `internal_name` alapján is kereshető, soft delete.
- `Media` – egy médiaelem: `name`, `location`, `content_type`, `metadata` (JSON), `filesize`, `url`, `original_filename`, `deleted`, `removed_from_file_system`, `protected` (védett fájlok a webgyökéren kívül tárolódnak); fordítható (`MediaTranslation`).

### Handlerek

A `Helper\MediaManager` a `hgabka_media.media_handler` taggel ellátott handlerek (`AbstractMediaHandler`) közül választ típus szerint (prioritás alapján):

| Handler | Típus |
|---|---|
| `ImageHandler` | képek (átméretezés Imagine-nel, védett mód is) |
| `FileHandler` | általános fájlok |
| `RemoteVideoHandler` | YouTube / Vimeo / Dailymotion |
| `RemoteAudioHandler` | SoundCloud |
| `RemoteSlideHandler` | slideshow (pl. Slideshare) |

Saját típus: származtass az `AbstractMediaHandler`-ből (`getName`, `getType`, `getFormType`, `canHandle`, `prepareMedia`, `saveMedia`, `removeMedia`, `createNew`, `getAddFolderActions`, …), és taggeld `hgabka_media.media_handler`-rel (a `MediaHandlerCompilerPass` gyűjti össze). A fájlok a Gaufrette `hgabka_media.filesystem` / `hgabka_media.filesystem_protected` fájlrendszereken (alapból helyi adapter) tárolódnak.

A `MediaManager` hasznos metódusai: `saveMedia()`, `removeMedia()`, `createNew()`, `getMediaPath()`, `getMediaContent()`, `getMediaSize()`, `convertToProtected()` / `convertToNonProtected()`, `getDownloadResponse()`.

### Űrlaptípusok

- `Form\Type\MediaType`, `MediaSimpleType`, `MediaMultiType` – média kiválasztása entitás-mezőhöz (chooser popup / egyszerű feltöltés / több elem)
- `Form\FolderType`, `SubFolderType`, `BulkUploadType`, `BulkMoveMediaType`, `Form\Remote*\*Type`, `Form\File\FileType`
- Validátorok: `Validator\Constraints\Media`, `HasGuessableExtension`

### Twig

`get_media_for_folder`, `get_last_media_for_folder`, `get_folder_by_internal_name`, `is_folder_traversable`, `render_svg_media`, `is_svg`.

### Admin

`Admin\MediaAdmin` és a `MediaMenuAdaptor` / `AdminMenuListener` a Sonata (utils-bundle-féle) menübe illeszti a médiakönyvtárat. Védett médiák letöltéséhez a `protected_media_download_role` szerep szükséges.

### Parancsok

| Parancs | Leírás |
|---|---|
| `hgabka:media:rebuild-folder-tree` | a mappafa (`lft`/`rgt`) újraépítése |
| `hgabka:media:rename-soft-deleted` | a soft-deleted médiák fájljainak átnevezése |
| `hgabka:media:clean-deleted-media` | az adatbázisban törölt médiák fizikai fájljainak törlése |

## Hol van használva egy média?

A média oldalán a „Használat” fül mutatja a hivatkozásokat, a törlés ablaka pedig figyelmeztet, ha a fájl használatban van. Amit a bundle átnéz:

- a `Media`-ra mutató Doctrine kapcsolatokat,
- a szöveges és JSON mezőket, amelyek a fájlt (az uuid-ját) vagy belső linket (`[M12]`) tartalmaznak.

A pagepart bundle-lel a blokk helyett az az oldal jelenik meg, amelyiken rajta van. A node bundle-lel az oldal akkor számít, ha egy fordítás publikus vagy piszkozat verziója; a régebbi verziók kimaradnak.

Nem nézi át a sablonokat, a konfigurációt és semmit, ami az adatbázison kívül van. A mappa törlése és ürítése előtt is megjelenik, hány fájl van használatban, és hol.

```yaml
hgabka_media:
    # osztálynevek, vagy `\` jelre végződő névtér-előtagok, amelyeket nem kell átnézni
    usage_ignored_entities: ['App\Entity\Log\']
```

Saját entitás a `Hgabka\MediaBundle\Usage\MediaUsageResolverInterface` megvalósításával vezethető vissza valami beszédesebbre (autoconfigure mellett magától bekötődik).

## Tesztek

A `require-dev` tartalmazza a szükséges csomagokat, a hgabka bundle-ök repóit a `composer.json` `repositories` szekciója adja, így a bundle önmagában is telepíthető és tesztelhető (a `git@github.com:...` url-ekhez SSH kulcs kell, kulcs nélkül cseréld őket `https://github.com/...`-ra):

```bash
composer install
vendor/bin/phpunit
```

## Licenc

MIT, lásd: [LICENSE](LICENSE).

## 8.2.0: `\DateTimeImmutable` (nem visszafelé kompatibilis)

A `Media` és a `Folder` entitás időbélyegei (`createdAt`, `updatedAt`) a `hgabka/utils-bundle` `TimestampableEntity` trait-jéből jönnek, ami a 8.2.0-tól `datetime_immutable` típusú. A getterek (`getCreatedAt()`, `getUpdatedAt()`) `\DateTimeImmutable`-t adnak, a setterek ilyet várnak. A `hgabka/utils-bundle` minimum verziója `^8.2`. Az SQL oszloptípus ugyanaz, migráció nem kell.

## 8.2.1: a Kunstmaan-örökségből maradt, halott kód eltávolítva

- Az ikonválasztó teljes egészében kikerült: `Form\Type\IconFontType`, `Controller\IconFontController` (`/media/icon-font/chooser-icon`), `Helper\IconFont\*`, az `iconfont_widget` form-blokk, a `hgabka_media.icon_font*` szolgáltatások és a `hg_media.widget.icon_chooser` fordítás. Egyik hgabka projekt sem használta, és már nem is működött (hibás útvonalnév, a `Controller::get()` hiánya Symfony 8-on).
- `Repository\MediaRepository::getPicture()` eltávolítva (nem létező `KunstmaanMediaBundle:Image` entitásra hivatkozott, sehol nem volt hívva).

## 8.3.0: visszatérési típusok (a handler-hierarchiában is)

- A korábban típus nélküli metódusok kb. kétharmada natív visszatérési típust kapott (204 → 12 típus nélküli), köztük az `AbstractMediaHandler` összes absztrakt és konkrét metódusa. **Aki saját média-handlert ír (az `AbstractMediaHandler`-ből vagy a `FileHandler`-ből származtat), annak a felülírt metódusoknak is kompatibilis visszatérési típust kell adnia:** `getFormTypeOptions(): array`, `getName(): string`, `getType(): string`, `getFormType(): string`, `canHandle(): bool`, `getFormHelper(): object`, `prepareMedia(): void`, `saveMedia(): void`, `updateMedia(): void`, `removeMedia(): void`, `createNew(): ?Media`, `getShowTemplate(): string`, `getImageUrl(): ?string`, `getAddFolderActions(): array`. A hgabka projektekben nincs saját média-handler.
- Nullable, mert a kód `null`-t is adhat (a docblockok többnyire tévesen non-null-t írtak): `createNew(): ?Media` (a `MediaManager`-ben is: `null`, ha egyetlen handler sem ismeri az adatot), `getImageUrl(): ?string`, `AbstractRemoteHelper::getName()`, `getCopyright()`, `getDescription()`, `getCode()`, `getFolder()`, `RemoteInterface::getCode(): ?string`, `FileHelper::getFile(): ?File` (a docblock `UploadedFile`-t írt, a tulajdonság `File`).
- Továbbá: a `RemoteInterface` és az `AbstractRemoteHelper` getterei `?string` (`getName`, `getCopyright`, `getDescription`, `getCode`, `getThumbnailUrl`, `getType`), a `setName/setCopyright/setDescription/setFolder` `void`, a `setCode/setThumbnailUrl/setType` `static` (fluent). **A `RemoteInterface` implementálóinak a típusokat követniük kell**, a hgabka projektekben csak a bundle saját `Remote*Helper` osztályai implementálják. `FolderController::deleteAction(): RedirectResponse`, `MediaControllerTrait::addFilter(): static` és `buildFilters(): void`, `MediaManager::getMediaSize(): int|false`, `FileHandler::getProtectedOriginalFile()` és `getNonProtectedOriginalFile()`: `\Gaufrette\File`.
- A típusok a docblockokból jönnek, de csak ahol a PHPStan (9-es szint, Doctrine-bővítménnyel) és a bundle tesztjei nem találtak ellentmondást a kóddal.

## 8.4.0: halott kód eltávolítva

- Eltávolítva a **PDF-előnézet**: `Helper\File\PdfHandler`, `Helper\Transformer\PdfTransformer`, `Helper\Transformer\PreviewTransformerInterface`, `Resources/config/pdf_preview.yaml`. Alapból ki volt kapcsolva (`enable_pdf_preview: false`), bekapcsolva viszont nem működött: a konfig egy nem létező parancsra (`CreatePdfPreviewCommand`) hivatkozott, a `PdfTransformer` pedig olyan Liip-interfészt implementált, ami a Liip jelenlegi verzióiban nincs meg. Az `enable_pdf_preview` opció elavultként megmarad, de nem csinál semmit.
- Eltávolítva a `Helper\Imagine\BackgroundFilterLoader` (a Liip #640-es hibájának megkerülése, a Liip azóta javította) és a `liip_imagine.filter.loader.background.class`, `liip_imagine.cache.manager.class`, `liip_imagine.controller.class` paraméterek (a Liip 2.x nem olvassa őket).
- **Javítva** a `Helper\Imagine\CacheManager` és az `ImagineController`: a mostani Liip szignatúráihoz (`$referenceType`) és típusaihoz igazítva, és a `DependencyInjection\Compiler\ImagineOverridePass` be is köti őket (a Liip 2.x fix osztállyal definiálja a `liip_imagine.cache.manager` és a `Liip\ImagineBundle\Controller\ImagineController` szolgáltatást, ezért a régi osztály-paraméter nem hatott). A `format` beállítású szűrők (képformátum-átalakítás) kimeneti fájlja így az új kiterjesztést kapja, az URL pedig az eredeti kiterjesztést az `originalExtension` paraméterben viszi.

## 8.5.0: PHP 8.4 és típusos property-k

- Minimum PHP 8.4.
- Az osztályok property-i natív típust kaptak (ahol a kód ezt megengedi), a konstruktorban csak értékül adott paraméterek konstruktor-promóciót.
- BC: ha egy osztály felülír egy ilyen property-t, a felülíró deklarációnak ugyanazt a típust kell viselnie (a PHP property-típusok invariánsak). Minimum `hgabka/utils-bundle` ^8.5.

## 8.6.0: natív típusok a visszatérési értékeken, paramétereken, property-ken

- Újabb natív visszatérési típusok (a kódból, PHPStan-nal levezetve), paramétertípusok (a nem felülírt metódusokon) és property-típusok.
- BC: ha egy osztály felülír egy ilyen metódust vagy property-t, a deklarációnak kompatibilisnek kell lennie (a property-típusok invariánsak). Minimum `hgabka/utils-bundle` ^8.6.

## 8.7.0: paramétertípusok az öröklési családokon

- A bundle-ek belső felülírási családjainak paraméterei egyszerre kaptak natív típust (a tagok docblockjából), néhány metódus visszatérési típusa is (`LayoutVarInterface::getValue(): ?string`, `getI18nPrefix(): string`).
- BC: a felülíró osztályok paraméterei nem lehetnek szűkebbek a szülőnél. Minimum `hgabka/utils-bundle` ^8.7.

## 8.8.0: típusos osztálykonstansok és további típusok

- Minden literális értékű osztálykonstans natív típust kapott (`public const string X = ...`, PHP 8.3+).
- További visszatérési, paraméter- és property-típusok (PHPStan-nal levezetve, a docblockokból és az alapértékekből).
- BC: ha egy osztály felülír egy típusos konstanst, a típusnak egyeznie vagy szűkebbnek kell lennie; a felülíró metódusok paramétere nem lehet szűkebb a szülőnél. Minimum `hgabka/utils-bundle` ^8.8.

## 8.9.0: további típusok, hibajavítások

- Docblock- és típusjavítások, `curl_close()` eltávolítva (PHP 8.0 óta hatástalan).
- BC: lásd a fentieket; a felülíró metódusok paramétere nem lehet szűkebb a szülőnél. Minimum `hgabka/utils-bundle` ^8.9.

## 8.9.1

- `FolderRepository::rebuildTree()` DBAL 4-kompatibilis (`executeStatement()`); két osztály `readonly class` lett.

## 8.9.4

- Új: `IconFontType` – egy ikonbetűtípus ikonjának kiválasztása (a Kunstmaan `IconFontType`-ja alapján): `loader` / `loader_data` opciók, ikonválasztó modál, az ikonlistát az `IconFontController` adja. Az alap loader (`DefaultIconFontLoader`) egy css fájl `.osztály:before` szabályaiból olvassa az ikonokat (`loader_data: ['css' => 'path/to/font.css']`, a `public/` mappához képest, a mappából kilépő útvonal nem megengedett); további loader a `hgabka_media.icon_font.loader` taggel adható. A választó JS-e a `hgabka/utils-bundle`-ben van.
- A `symfony/form` függőségként deklarálva. Minimum `hgabka/utils-bundle` ^8.9.4.

## 8.10.0

- Kódkarbantartás: PHPStan 5-7. szint hibamentes, a duplikált kód közös absztrakt ősosztályokba került (`AbstractMediaFormType`, `AbstractUploadMediaFormType`, `AbstractFileUploadTransformer`), `render()` a `renderWithExtraParams()` helyett.

## 8.10.1

- Javítás: a `MediaAdminController` és a `MediaControllerTrait` ütköző `$folderManager`/`$translator` property-deklarációja (fatal error a konténer fordításakor).

## 8.11.0

- Új: képszerkesztő (vágás, forgatás, tükrözés) a megszűnt Adobe Aviary helyett.
- Új: fókuszpont a képeken (`Media::getFocusPoint()`, `getFocusPosition()`), a szerkesztőben állítható.
- BC: megszűnt az `AviaryController`, a `HgabkaMediaBundle_aviary` útvonal, az `aviary_api_key` paraméter és az `ImageHandler` harmadik konstruktor-argumentuma (`getAviaryApiKey()` is).
- A bundle már nem állítja a LiipImagine `driver`-ét `imagick`-re, az alapérték a LiipImagine-é (`gd`). Aki imagickot akar, a projekt `liip_imagine.driver` beállításában adja meg.

## 8.12.0

- A fordítható entitások (`Folder`, `Media`) és fordításaik típusosak (`@implements TranslatableInterface<XTranslation>`, `TranslationInterface<X>`): a `$translations` `Collection<int|string, XTranslation>`, a `$translatable` a konkrét entitás típusú. A felesleges `@phpstan-ignore` megjegyzések kikerültek. Követelmény: `hgabka/utils-bundle` ^8.12.0.

## 8.12.1

- A típus nélküli paraméterek `mixed` típusúak lettek (a Gedmo és Imagine felülírások ugyanazt jelentik, kiírva).

## 8.12.2

- Javítás: a fordítható entitások property-jei `protected` láthatóságúak, a `MediaValidator` a paramétereket szövegként adja át (PHPStan 7-es szint).
- Új: GitHub Actions CI (tesztek és PHPStan 7-es szint), a fejlesztői függőségek között a vizsgált csomagokkal.

## 8.13.0

- Új: a média oldalán látszik, hol van használva a fájl, és a törlés figyelmeztet. Új route: `HgabkaMediaBundle_media_usage`, új beállítás: `hgabka_media.usage_ignored_entities`.

## 8.14.0

- A használati listában és a törlés figyelmeztetésében a „Page” típusnév le van fordítva (magyarul „Oldal”).
- Az admin felülettel rendelkező entitásoknál a típus az admin címkéje.
- Az e-mail csatolmány a sablonjaként vagy körleveleként jelenik meg.
- Az e-mail napló és a küldési sor nem számít használatnak.
- Új: `MediaUsageFinder::locate()`: tetszőleges entitásokról megmondja, hol szerkeszthetők (a `node-bundle` törött link ellenőrzője használja).

## 8.14.1

- Javítás: médiamappa nélkül (friss telepítés) az admin minden oldala 500-as hibát adott a média menüje miatt.

## 8.15.0

- Új: a mappa törlése és ürítése előtt figyelmeztetés, ha a benne lévő fájlok használatban vannak (`HgabkaMediaBundle_folder_usage`, `MediaUsageFinder::findMany()`).
- **Javítás:** a szövegszerkesztővel beillesztett képeket és linkeket eddig nem találta meg a használat-kereső (a fájl URL-jében nem az uuid szerepel). Most a fájl útvonalára keres.


## 8.15.1

- A használat-kereső belső átalakítása (referencia szerint töltött tömbök helyett visszatérési értékek); a viselkedés nem változott.

## 8.16.0

- Új: duplikátum-felismerés. A feltöltött fájlok tartalmának hash-e a `content_hash` oszlopba kerül; ha ugyanaz a tartalom már fent van, a szerkesztő a feltöltés után figyelmeztetést kap a meglévő fájlra mutató linkkel (a feltöltés megmarad). A média mappa „Duplikátumok” gombja a többször tárolt fájlokat listázza, a mappájukkal és a használati helyeikkel. Csak a bájtra azonos fájlok számítanak: az átméretezett vagy újratömörített kép másik fájl.
- Új: összevonás a duplikátumlistán (törlési jog kell). A kiválasztott példány marad; a többire mutató kapcsolatok, `[M12]` linkek és szövegbeli útvonalak átíródnak rá, majd a többi törlődik, ugyanúgy, mint bármely média törlésekor: a fájl véletlen néven a lemezen marad (amíg a `hgabka:media:clean-deleted-media` nem fut), a **régi címe viszont nem működik tovább**. A hivatkozások átírása egy tranzakció; a törlés csak a sikeres mentés után történik. Amit a használat-kereső nem lát (sablonba írt cím, külső hivatkozás), az nem íródik át. Védett és nyilvános fájl nem vonható össze.
- **Migráció kell** (`hg_media_media.content_hash` + index): `bin/console make:migration`, `doctrine:migrations:migrate` (a teszt adatbázison is).
- Utána egyszer: `bin/console hgabka:media:hash` a meglévő fájlokra (`-v` kiírja, amit nem tud olvasni).

## Alt szöveg

A képek alt szövege nyelvenként a médián van (`MediaTranslation::alt`), így egyszer kell megadni, nem minden beillesztésnél.

- **Hol szerkeszthető:** a média adatlapján és a feltöltő űrlapon, nyelvi füleken, a Képek mappa (`internalName = imageroot`) és almappái képeinél. A húzd-és-ejtsd és a tömeges feltöltésnél utólag.
- **Twig:** `media.alt` az aktuális nyelv szövege, `media.alt('en')` a megadott nyelvé. Más nyelvből nem vesz át; ha üres, `null`, a sablon dönt a tartalékról: `alt="{{ media.alt|default(page.title) }}"`.
- **Kép pagepart** (`hgabka/pagepart-bundle` ^8.12.6): a saját alt mezője elsőbbséget élvez, ha üres, a médiáé jelenik meg.
- **Duplikátumok összevonásakor** a megtartott kép átveszi a hiányzó nyelveket a törölt példányoktól.

### Javaslat gomb

A bundle maga nem hív AI-t. A gomb akkor jelenik meg, ha van `Hgabka\MediaBundle\AltText\AltTextGeneratorInterface` megvalósítás, amelyik elérhető; ezt a [`hgabka/ai-bundle`](https://github.com/hgabka/ai-bundle) adja Claude-dal vagy OpenAI-jal (a kliens és a kulcs beállítása ott). Saját megvalósítás is írható, az interfész szolgáltatásnevére kell aliasként kötni. A védett média soha nem megy ki a szolgáltatóhoz.

Telepítés vagy frissítés után: migráció (`hg_media_media_translation.alt`) és `bin/console assets:install`.

## 8.17.0

- Új: a képeknek nyelvenként megadható alt szövege van (`MediaTranslation::alt`), a média űrlapján a Képek mappa (`internalName = imageroot`) és almappái képeinél, utolsó mezőként, nyelvi füleken. A duplikátumok összevonásakor a megtartott kép átveszi a törölt példányoktól azokat a nyelveket, amelyeken neki nincs alt szövege. Twigben `media.alt` az aktuális nyelv értéke; más nyelvből nem vesz át. A `hgabka/pagepart-bundle` kép pagepartja ezt használja, ha a saját alt mezője üres.
- **Migráció kell** (`hg_media_media_translation.alt`).
- Új: „Javaslat” gomb az alt szöveg mellett, ha van `AltTextGeneratorInterface` megvalósítás (a `hgabka/ai-bundle` adja). A kép kicsinyítve megy ki (hosszabb oldala legfeljebb 1024 px), a védett média soha. A javaslat a mezőbe kerül, menteni a szerkesztőnek kell.

## Headless JSON API

Opt-in: az útvonalakat a kívánt prefixszel kell importálni.

```yaml
hgabka_media_api:
    resource: '@HgabkaMediaBundle/Resources/config/routing_api.yaml'
    prefix: /api/v1
```

| Végpont | Válasz |
| --- | --- |
| `GET /media/folders/{name}/{locale}?limit=&offset=` | `{folder, locale, total, limit, offset, items}`; `limit` 1–200 |
| `GET /media/{id}/{locale}` | egy média: `{id, name, alt, description, copyright, url, contentType, width, height, focusPoint}` |

```yaml
hgabka_media:
    api:
        folders: ['gallery']   # a mappák belső nevei; alapból üres, az almappák sem publikusak maguktól
```

Védett és törölt média soha nem jön vissza.

Ha a node-bundle (8.24) is telepítve van, a végpontok bekerülnek a `GET /openapi.json` leírásba, a hibák JSON-ok és a válaszok sütimentesek.
