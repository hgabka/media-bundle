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
    trash_purge_role: ROLE_SUPER_ADMIN # ki törölhet véglegesen a lomtárból
    deleted_media_retention_days: 30   # a törölt média fájlja ennyi nap után törlődik, 0: soha
    strip_metadata: false              # a feltöltött képek metaadatának törlése (lásd 8.20.0)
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
| `hgabka:media:restore [id] [--folder=id]` | törölt média visszaállítása a mappáival együtt (id nélkül: lista) |
| `hgabka:media:restore-folder [id] [--all]` | törölt mappa visszaállítása azzal, ami vele törlődött (`--all`: minden törölt elemével) |
| `hgabka:media:clean-deleted-media` | a megőrzési időnél régebben törölt médiák fájljainak törlése (cron feladat, naponta 3:50) |
| `hgabka:media:migrate-storage` | a fájlok átvitele a helyi tárhely és a GCS között (lásd [Google Cloud Storage](#google-cloud-storage)) |
| `hgabka:media:publish-build` | a lefordított assetek (`public/build`) feltöltése a publikus bucketbe |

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

## Google Cloud Storage

A médiafájlok, a Liip bélyegképek és a lefordított assetek (`public/build`) Google Cloud Storage-ban (GCS) is tárolhatók. A funkció opcionális: beállítás nélkül minden a helyi fájlrendszeren marad.

```bash
composer require google/cloud-storage
```

### Hogyan működik

- Minden média a saját helyét jegyzi meg (`Media::getLocation()`: `local` vagy `gcs`). A `storage.default` csak azt dönti el, hova kerülnek az **új** fájlok, a régiek onnan olvasódnak, ahol vannak.
- `Media::getUrl()` a bucketes publikus fájlnál teljes URL-t ad, egyébként a relatív útvonalat. A tárolt útvonalat `Media::getPath()` adja. A CKEditorba a `getUrl()` kerül, tehát GCS-nél teljes URL.
- A védett média külön, privát bucketbe kerül, és továbbra is az alkalmazás adja ki, a jogosultság ellenőrzése után.
- A bélyegképek helye (`storage.image_cache`) független a forrásétól: helyi képből is készülhet bélyegkép a bucketbe, és fordítva. A Liip konfigurációt nem kell módosítani.

### 1. Google Cloud projekt és számlázás

1. https://console.cloud.google.com → projektválasztó → **New project**. Érdemes külön projektet használni: a költsége elkülönül, és egyben törölhető.
2. **Billing** → **Link a billing account**. Számlázás nélkül nem hozható létre bucket.

Egy számlázási fiókhoz korlátozott számú projekt kapcsolható. Ha az új projekt nem köthető be, használj meglévőt, de akkor **a projektet később ne töröld**, csak a bucketeket és a szolgáltatásfiókot.

### 2. Költségkeret-riasztás

**Billing** → **Budgets & alerts** → **Create budget**

- Típus: **csak riasztás** (alerts only). A *spend cap* típus a Cloud Storage-ra nem használható.
- Scope: a projekt; ha abban más is fut, a *Services* mezőben Cloud Storage. Próbakredites fióknál a **Promotions and others** jelölőt vedd ki, különben a riasztás nem szól.
- Küszöbök: pl. 50, 90, 100% (*Actual*).

A riasztás csak e-mailt küld, a költést nem állítja le.

**Ingyenes keret** (változhat, lásd a [hivatalos árlistát](https://cloud.google.com/storage/pricing)): csak az `us-central1`, `us-east1` és `us-west1` régióban, számlázási fiókonként havonta 5000 *Class A* (írás, listázás) és 50 000 *Class B* (olvasás) művelet; a törlés ingyenes. Tesztre ezek a régiók valók, éles oldalhoz a látogatókhoz közeli (pl. `europe-west3`).

### 3. Bucketek

**Cloud Storage** → **Buckets** → **Create**, kétszer. A nevek globálisan egyediek.

| Beállítás | Publikus (pl. `projekt-media`) | Védett (pl. `projekt-protected`) |
|---|---|---|
| Location type | Region | Region |
| Storage class | Standard | Standard |
| Enforce public access prevention | **kikapcsolva** | **bekapcsolva** |
| Access control | Uniform | Uniform |
| Soft delete | kikapcsolva* | igény szerint |
| Data encryption | Google-managed (alapértelmezett) | Google-managed |

\* A soft delete a törölt és felülírt fájlokat napokig megtartja, és ez tárhelynek számít. Éles bucketnél mentésként hasznos lehet, de a törölt publikus fájl addig megmarad.

A két bucket nem lehet ugyanaz; a bundle ezt visszautasítja.

### 4. Publikus olvasás

A **publikus** bucket → **Permissions** → **Grant access**:

- New principals: `allUsers`
- Role: **Storage Legacy Object Reader**

Ezzel a fájlok URL alapján olvashatók, de a bucket nem listázható (a *Storage Object Viewer* a listázást is engedné). A védett bucketre `allUsers` **nem** kerülhet.

### 5. Szolgáltatásfiók és kulcs

1. **IAM & Admin** → **Service Accounts** → **Create service account** (pl. `media`). Projektszintű szerepkört ne adj neki.
2. **Mindkét** bucketnél: **Permissions** → **Grant access** → a fiók e-mail címe, szerepkör: **Storage Object Admin**.
3. A szolgáltatásfiókon: **Keys** → **Add key** → **Create new key** → **JSON**.

A kulcsfájl jelszó értékű: **ne kerüljön a repóba** és a `public/` alá. A szerveren a webes és a cron felhasználó olvashassa, más ne (`chmod 600`/`640`). Ha kikerült, a *Keys* fülön töröld, és készíts újat. Ha az alkalmazás Google Cloudon fut, kulcs nem kell (`key_file` üresen, alapértelmezett hitelesítés).

Ha a kulcs létrehozása tiltott (`disableServiceAccountKeyCreation`) vagy az `allUsers` nem adható hozzá, az szervezeti szabály (jellemzően céges Google fióknál), a szervezet adminisztrátora tudja feloldani.

### 6. CORS

A képszerkesztőhöz és a bucketből töltött webfontokhoz kell. A konzol felületén nem állítható: nyisd meg a **Cloud Shell**-t (`>_` ikon), és az oldal(ak) összes címét add meg:

```bash
cat > cors.json <<'JSON'
[{"origin": ["https://www.example.com", "https://projekt.ddev.site"], "method": ["GET", "HEAD"], "responseHeader": ["Content-Type"], "maxAgeSeconds": 3600}]
JSON
gcloud storage buckets update gs://projekt-media --cors-file=cors.json
```

### A 3–6. lépés parancssorból

A konzol helyett Cloud Shellben vagy `gcloud`-dal:

```bash
PROJECT=projekt-id; REGION=europe-west3; PUBLIC=projekt-media; PROTECTED=projekt-protected
SA=media@$PROJECT.iam.gserviceaccount.com

gcloud storage buckets create gs://$PUBLIC --project=$PROJECT --location=$REGION --uniform-bucket-level-access --no-public-access-prevention --soft-delete-duration=0
gcloud storage buckets create gs://$PROTECTED --project=$PROJECT --location=$REGION --uniform-bucket-level-access --public-access-prevention
gcloud storage buckets add-iam-policy-binding gs://$PUBLIC --member=allUsers --role=roles/storage.legacyObjectReader

gcloud iam service-accounts create media --project=$PROJECT
for b in $PUBLIC $PROTECTED; do
  gcloud storage buckets add-iam-policy-binding gs://$b --member=serviceAccount:$SA --role=roles/storage.objectAdmin
done
gcloud iam service-accounts keys create media-key.json --iam-account=$SA
# + a CORS szabály (6. lépés)
```

### 7. Az alkalmazás beállítása

```yaml
# config/packages/hgabka_media.yaml
hgabka_media:
    storage:
        default: '%env(default::MEDIA_STORAGE)%'          # local (üresen is) | gcs: az új fájlok helye
        image_cache: '%env(default::MEDIA_IMAGE_CACHE)%'  # local (üresen is) | gcs: a bélyegképek helye
        gcs:
            bucket: '%env(default::GCS_BUCKET)%'
            protected_bucket: '%env(default::GCS_PROTECTED_BUCKET)%'
            key_file: '%env(default::GCS_KEY_FILE)%'
            public_url: ~        # saját domain/CDN a publikus buckethez; nélküle https://storage.googleapis.com/<bucket>
            api_endpoint: ~      # csak emulátorhoz
```

```dotenv
# .env.local (környezetenként más; ahol nincs megadva, ott minden helyi marad)
MEDIA_STORAGE=gcs
MEDIA_IMAGE_CACHE=gcs
GCS_BUCKET=projekt-media
GCS_PROTECTED_BUCKET=projekt-protected
GCS_KEY_FILE=/etc/gcs/media-key.json
```

DDEV alatt a kulcsot a konténerbe kell csatolni, majd `ddev restart` (a `GCS_KEY_FILE` ekkor `/mnt/gcs/media-key.json`):

```yaml
# .ddev/docker-compose.gcs.yaml
services:
  web:
    volumes:
      - ${HOME}/.config/gcs:/mnt/gcs:ro
```

**Környezetek:** minden környezetnek saját bucketje legyen; fejlesztői gép ne kapjon írási jogot az éles bucketre. Éles adatbázis másolatánál a `gcs` helyű médiák a helyi beállítás bucketjét keresik: a bucket tartalmát is másolni kell (`gcloud storage rsync -r gs://eles-media gs://teszt-media`).

### 8. Meglévő fájlok áttöltése

```bash
bin/console hgabka:media:migrate-storage --to=gcs --dry-run    # mit vinne át
bin/console hgabka:media:migrate-storage --to=gcs              # másol, a forrás megmarad
bin/console hgabka:media:migrate-storage --to=gcs --delete-source
bin/console hgabka:media:migrate-storage --to=local            # vissza
```

Előtte készíts adatbázis-mentést: a parancs a szöveges mezőkben lévő hivatkozásokat is átírja (kikapcsolható: `--no-rewrite`). A másolat méretét ellenőrzi, a hibás fájlokat kiírja és kihagyja, újra futtatható. Az áttöltés nem állítja át, hova kerülnek az új fájlok, ahhoz a `MEDIA_STORAGE` kell. A `--delete-source` nélkül átvitt fájlokat egy későbbi futtatás már nem törli.

### 9. Webpack build

```js
// webpack.config.js
.setPublicPath(process.env.ASSET_PUBLIC_URL ? process.env.ASSET_PUBLIC_URL + '/build' : '/build')
.setManifestKeyPrefix('build/')
.enableVersioning(true)
```

```bash
ASSET_PUBLIC_URL=https://storage.googleapis.com/projekt-media yarn prod
bin/console hgabka:media:publish-build
```

A `manifest.json` és az `entrypoints.json` helyben marad, a Twig `asset()` és az Encore függvények ezekből veszik a teljes URL-t, sablont nem kell módosítani. A parancs csak a változott fájlokat tölti fel, és nem töröl, így az előző kiadás oldalai is működnek. Deploynál a build után, az új verzió élesítése **előtt** fusson. A `publish-build` a `storage.gcs.bucket` bucketbe tölt, a `MEDIA_STORAGE` értékétől függetlenül.

### Tudnivalók

- **CSP:** ha van Content-Security-Policy, az `img-src`, `script-src`, `style-src`, `font-src`, `media-src` direktívákba kell a bucket hosztja.
- **Bélyegkép-cache:** a bundle az alkalmazás cache-ében (`cache.app`) jegyzi meg, mely bélyegképek léteznek. Ha kézzel törölsz a bucketből, futtasd: `bin/console cache:pool:clear cache.app`.
- **Gyorsítótár:** a publikus médiafájl 1 óráig, a bélyegkép 1 napig cache-elhető, törlés vagy csere után ennyi ideig még látszhat.
- **Saját kód:** a `$host . $media->getUrl()` jellegű összefűzés bucketes médiánál hibás URL-t ad. Szerveren futó kód a fájlt `MediaManager::getMediaContent()` vagy `getMediaPath()` (ideiglenes másolat) segítségével olvassa, ne a `public/` alól.
- **Megszüntetés:** előbb `migrate-storage --to=local`, utána törölhetők a bucketek és a szolgáltatásfiók.

## Alt szöveg

A képek alt szövege nyelvenként a médián van (`MediaTranslation::alt`), így egyszer kell megadni, nem minden beillesztésnél.

- **Hol szerkeszthető:** a média adatlapján és a feltöltő űrlapon, nyelvi füleken, a Képek mappa (`internalName = imageroot`) és almappái képeinél. A húzd-és-ejtsd és a tömeges feltöltésnél utólag.
- **Twig:** `media.alt` az aktuális nyelv szövege, `media.alt('en')` a megadott nyelvé. Más nyelvből nem vesz át; ha üres, `null`, a sablon dönt a tartalékról: `alt="{{ media.alt|default(page.title) }}"`.
- **Kép pagepart** (`hgabka/pagepart-bundle` ^8.12.6): a saját alt mezője elsőbbséget élvez, ha üres, a médiáé jelenik meg.
- **Duplikátumok összevonásakor** a megtartott kép átveszi a hiányzó nyelveket a törölt példányoktól.

### Javaslat gomb

A bundle maga nem hív AI-t. A gomb akkor jelenik meg, ha van `Hgabka\MediaBundle\AltText\AltTextGeneratorInterface` megvalósítás, amelyik elérhető; ezt a [`hgabka/ai-bundle`](https://github.com/hgabka/ai-bundle) adja Claude-dal vagy OpenAI-jal (a kliens és a kulcs beállítása ott). Saját megvalósítás is írható, az interfész szolgáltatásnevére kell aliasként kötni. A védett média soha nem megy ki a szolgáltatóhoz.

Telepítés vagy frissítés után: migráció (`hg_media_media_translation.alt`) és `bin/console assets:install`.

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

## Tesztek

A `require-dev` tartalmazza a szükséges csomagokat, a hgabka bundle-ök repóit a `composer.json` `repositories` szekciója adja, így a bundle önmagában is telepíthető és tesztelhető (a `git@github.com:...` url-ekhez SSH kulcs kell, kulcs nélkül cseréld őket `https://github.com/...`-ra):

```bash
composer install
vendor/bin/phpunit
```

A GCS-tesztek emulátoron futnak, nélküle kimaradnak:

```bash
docker run -d -p 127.0.0.1:4443:4443 fsouza/fake-gcs-server -scheme http -public-host 127.0.0.1:4443 -external-url http://127.0.0.1:4443
for b in t-media t-protected; do curl -X POST -H "Content-Type: application/json" -d "{\"name\":\"$b\"}" "http://127.0.0.1:4443/storage/v1/b?project=test"; done
HG_GCS_EMULATOR=http://127.0.0.1:4443 vendor/bin/phpunit
```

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
- Új: összevonás a duplikátumlistán (törlési jog kell). A kiválasztott példány marad; a többire mutató kapcsolatok, `[M12]` linkek és szövegbeli útvonalak átíródnak rá, majd a többi törlődik, ugyanúgy, mint bármely média törlésekor: a fájl véletlen néven a lemezen marad (a megőrzési idő lejártáig, lásd 8.21.0), a **régi címe viszont nem működik tovább**. A hivatkozások átírása egy tranzakció; a törlés csak a sikeres mentés után történik. Amit a használat-kereső nem lát (sablonba írt cím, külső hivatkozás), az nem íródik át. Védett és nyilvános fájl nem vonható össze.
- **Migráció kell** (`hg_media_media.content_hash` + index): `bin/console make:migration`, `doctrine:migrations:migrate` (a teszt adatbázison is).
- Utána egyszer: `bin/console hgabka:media:hash` a meglévő fájlokra (`-v` kiírja, amit nem tud olvasni).

## 8.17.0

- Új: a képeknek nyelvenként megadható alt szövege van (`MediaTranslation::alt`), a média űrlapján a Képek mappa (`internalName = imageroot`) és almappái képeinél, utolsó mezőként, nyelvi füleken. A duplikátumok összevonásakor a megtartott kép átveszi a törölt példányoktól azokat a nyelveket, amelyeken neki nincs alt szövege. Twigben `media.alt` az aktuális nyelv értéke; más nyelvből nem vesz át. A `hgabka/pagepart-bundle` kép pagepartja ezt használja, ha a saját alt mezője üres.
- **Migráció kell** (`hg_media_media_translation.alt`).
- Új: „Javaslat” gomb az alt szöveg mellett, ha van `AltTextGeneratorInterface` megvalósítás (a `hgabka/ai-bundle` adja). A kép kicsinyítve megy ki (hosszabb oldala legfeljebb 1024 px), a védett média soha. A javaslat a mezőbe kerül, menteni a szerkesztőnek kell.

## 8.19.0

- Új: **Google Cloud Storage**: a média, a Liip bélyegképek és a `public/build` GCS-ben is tárolhatók, környezetenként kapcsolhatóan (lásd [Google Cloud Storage](#google-cloud-storage)). Beállítás nélkül minden marad a régiben, migráció nem kell.
- Új parancsok: `hgabka:media:migrate-storage`, `hgabka:media:publish-build`.
- Új: `Media::getPath()` (a tárolt útvonal) és `Media::isStoredFile()`; a `getUrl()` bucketes publikus fájlnál teljes URL-t ad. A `Media::getLocation()` értéke `gcs` is lehet: a saját kódban a `'local' === getLocation()` ellenőrzés helyett `isStoredFile()` való.

## 8.20.0

- Új, alapból kikapcsolt beállítás: `hgabka_media.strip_metadata`. Bekapcsolva a feltöltött JPEG és PNG fájlok metaadata (XMP, Photoshop, EXIF, megjegyzés) tárolás előtt törlődik, **újratömörítés nélkül**: a képpontok nem változnak, a színprofil és a tájolás megmarad. A forrásfájl nem módosul, a `filesize` és a tartalom-hash a tárolt tartalomból készül. Helyi és GCS tárolásnál is működik.
- Új parancs a meglévő képekre: `hgabka:media:strip-metadata` (alapból csak számol; a `--force` mellé kötelező a `--backup-dir`, ahová az eredetik kerülnek).

## 8.21.0

**Migráció szükséges** (új `hg_media_media.deleted_at` és `hg_media_folders.deleted_at` oszlop): `bin/console doctrine:migrations:diff`, majd `migrate`.

- Javítás: a `hgabka:media:clean-deleted-media` nem törölte a fájlt (az eredeti néven kereste, holott a törlés átnevezi), de eltávolítottnak jelölte.
- Új: `hgabka:media:restore` és `hgabka:media:restore-folder`. A már véglegesen törölt fájl nem állítható vissza; a korábban törölt mappáknál a törlés ideje nem ismert, a tartalmuk `--all` kapcsolóval jön vissza.
- Javítás: mappa törlésekor (és ürítéskor, ha az almappák is törlődnek) a belső mappák tartalma is törlődött. Most a belső mappa a teljes tartalmával a törölt mappa mellé kerül (ürítéskor közvetlenül a kiürített mappa alá). A `FolderRepository::delete()` és `emptyFolder()` az átkötött mappák listáját adja vissza.
- Javítás: a visszaállított (`setDeleted(false)`) média fájlja dupla kiterjesztést kapott (`kep.jpg.jpg`); most a feltöltéskori útvonalára kerül vissza (ha azt közben más fájl foglalta el, a törléskor kapott néven marad).
- Csak a `hgabka_media.deleted_media_retention_days` napnál (alap: **30**) régebben törölt médiák fájlja törlődik; `0` esetén soha. A törlés végleges.
- A korábban törölt médiáknál (a hibás futás által jelölteknél is) az idő az első futáskor indul, a fájljuk ennyi nap múlva törlődik.
- A parancs cron feladat (`#[AsCronJob]`, naponta 3:50): a `hgabka/cron-bundle` futtatja, ha telepítve van. Kézzel `--force` nélkül rákérdez.
- Szükséges: `hgabka/utils-bundle` 8.23.

## 8.22.0

**Migráció szükséges** (`deleted_by` a médián és a mappán, `purged` a mappán): `bin/console doctrine:migrations:diff`, majd `migrate`.

- Új: **Lomtár** a médiatárban (`/media/trash`): a törölt médiák és mappák listája (ki, mikor, hátralévő napok, hol van használva), visszaállítás a törlési joggal.
- Végleges törlés egyenként, tömegesen vagy „Lomtár ürítése”: alapból csak `ROLE_SUPER_ADMIN` (`hgabka_media.trash_purge_role`). A fájl és a bélyegképei törlődnek, a média rekordja rejtve megmarad.
- A visszaállítás és a végleges törlés bekerül az audit naplóba, ha a logger-bundle telepítve van.

## 8.22.1

- Lomtár: Műveletek oszlop a sorokban, Sonata-szerű tömeges műveletek, információs sáv, „Média lomtár” cím.
- A „Törölve” oszlopban a felhasználó neve áll (név nélkül a felhasználóneve).
- Javítás: tömeges visszaállításnál a mappák kerülnek előbb sorra, így egy korábban törölt fájl vele együtt kijelölve nem hagyja törölve a mappa tartalmát.
- Javítás: a lomtár és a duplikátumlista megjeleníti a visszajelző üzeneteket.

## 8.22.2

- Tesztek a média visszaállítására és a lomtár csoportosítására.

## 8.22.3

- Lomtár: a „Lomtár ürítése” gomb a címsor jobb szélén.

## Licenc

MIT, lásd: [LICENSE](LICENSE).
