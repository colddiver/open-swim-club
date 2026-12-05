# Plugin audit — October 2026

Scope: `plugins/Proffer`, `plugins/Feedback`, `plugins/HereGeocoding`, and how the host uses
each. Prompted by a sibling project's MediaManager audit (its commits b5ebdbb9, 84858e16, 06d15e20,
849fa1d5, 774251a8, 94615e83, 1424eed7, 84140374), whose defect classes were used as the
checklist. Open Swim Club has no MediaManager; Proffer is its upload plugin.

**Status:** the critical section (P-H1 to P-H4, F-H1), with P-M2, P-M4 and the Proffer half of
P-M5, is fixed on `fix/upload-paths`, as are F-M5 and G-M5 (the i18n gate reads every plugin
domain, and the address widget is translated) and the Low "plugin outside PHPStan" (every gate
covers `plugins/` now). `fix/plugin-audit-mediums` closes every remaining Medium: P-M1, P-M3,
the rest of P-M5, F-M1 to F-M4, G-M1 to G-M4 and G-M6 to G-M8, with the Lows that sat in the same
code (manual-address double saves, failed geocoder saves now logged, the store wizard's fragment
sentence, the geocoder's English 'Missing here_id'). `fix/plugin-audit-lows` closes the Lows, except
two left as they are on purpose: token revocation's `confirm()` is the app's `postLink` convention,
and the console snapshot is re-read by key when the report form redisplays, so forgetting it on
read would lose it. It does expire in an hour now (`fix/feedback-snapshot-expiry`): pruning ran
only on the next click of the report link, and reading did not check age. Meet-package orphans are cleared by
`bin/cake proffer cleanup Meets`, which runs again. **Verified** means the code path was traced or run;
**plausible** means reasoned but not reproduced.

## Critical — fix first

### P-H1. Remote code execution through `photo_dir` (any signed-in member) — verified
- `UsersController::completeProfile` passes `photo` and `photo_dir` from the POST
  (`src/Controller/UsersController.php:1229-1230`); `User::$_accessible` allows both
  (`src/Model/Entity/User.php:100-101`); `templates/element/photo_upload.php:104` round-trips the
  directory as a hidden field.
- `ProfferPath::generateSeed()` returns any non-empty seed unchanged
  (`plugins/Proffer/src/Lib/ProfferPath.php:202-209`); `getFolder()` concatenates it; the filename
  is the client's; no extension or content check anywhere (`UsersTable` only `allowEmptyString`).
- `photo=shell.php`, `photo_dir=../../evil` → `webroot/files/evil/shell.php`. nginx makes only
  `^/files/(users|practice_photos|clubassets)/` internal; anything else ending `.php` reaches
  `location ~ \.php$` (`docker/nginx.conf:99`) and runs as www-data.
- `completeProfile` is allowed for every role (`config/permissions.php:223`); registration is open.

### P-H2. Arbitrary directory emptying through `photo_dir` — traced
`PhotoCleanupBehavior` (`src/Model/Behavior/PhotoCleanupBehavior.php:45-55`) and
`ProfferBehavior::afterDelete` → `ProfferPath::deleteFiles()` glob-unlink and `rmdir` whatever
folder `photo_dir` names. Save `photo_dir=../../../media/img`, then `remove_photo=1` → CMS and
branding images gone (or `logs`, `feedback_uploads`, `tmp`). Pointing `photo_dir` at
`../../../practice_photos/<id>` also lets the public `/image/coach/<id>` serve members-only
practice photos: `MediaController::_serve` confines to `webroot/files`, not to the subfolder.

### P-H3. Meet package upload accepts any extension into a public, PHP-executing path — verified
`Admin/Meet/MeetsController::wizardUploadPackage` (`:1122-1160`): the sanitiser keeps dots
(`shell.php` survives), there is no allow-list (`accept=` is client-side only), the file lands in
`webroot/files/meets/…` which is public, and the response returns its path. Executive role →
code execution; `.html` → script on the site's origin against a superuser.

### P-H4. Meet package folder from the client: deleting a meet wipes any directory — traced
`meet_package_dir` comes from the step-1 POST's `_pkg_dir` (`MeetsController.php:630-631`,
`:1597-1598`, hidden field `templates/element/meet_wizard/step1.php:266`); deleting the meet runs
Proffer's `afterDelete` on it. Another meet's uuid deletes that meet's package.

**Minimum fix for all four:** never take `photo`, `photo_dir` or `_pkg_dir` from a request (drop
from `$_accessible`, hidden fields and field lists); in `ProfferPath`, accept a seed only if it
is a UUID and `basename()` the filename; `realpath`-confine `deleteFiles`, `PhotoCleanupBehavior`
and `MediaController::_serve` to `root/<table>/<field>/`; allow-list extensions with content
sniffing and store under a server-chosen name (`ContentPhotosController` already does this —
`ServableImage::extensionOfFile`); and in nginx refuse `.php` anywhere under `/files/`.

### F-H1. Stored XSS on the triage screen via `page_url` — traced
`PageContext::fromTrigger()` takes `?from=` and `Scrubber::url()` only redacts query keys, so
`javascript:…` is stored; `Triage/view.php:301` and `Reports/view.php:135` render it with
`Html->link()`, which passes `javascript:` URLs through. A member files a report from
`/feedback/new/bug?from=javascript:…`; a triager clicks "Where" and the script runs as an admin.
Fix: accept `from` only if it starts with `/` and not `//`; link it only under the same test.

## Medium

### Proffer / host uploads
- **P-M1. Both `bin/cake proffer` commands crash on start** (verified, run):
  `addOption('verbose', ['short' => 'v'])` collides with Cake's `-v`. Behind it,
  `loadAndValidateTable` iterates the `className` entry Cake adds and would reject every table.
  Cleanup also ignores `root`; generate has no per-record try/catch.
- **P-M2. Club-asset photos always fail validation** (verified): `ClubAssetsTable.php:116-119`
  applies `scalar`/`maxLength` to an `UploadedFile`. Same pattern on
  `MeetsTable.php:238-240` (dormant).
- **P-M3. Store product wizard 500s when a photo is chosen** (traced):
  `Admin/Store/ProductsController.php:270-283` sets an `UploadedFile` on `store_products.photo`
  "so Proffer processes it", but Proffer left that table in ace80647; `StringType` throws.
- **P-M4. Arbitrary unlink via `_tmp_photo`** (traced, executive): `ProductsController.php:216-217`
  unlinks a session path that the step-1 POST can set.
- **P-M5. Decode bomb** (plausible): `ProfferBehavior::createThumbnails` decodes after only
  `getimagesize() !== false`; a 30000×30000 PNG is a fatal OOM after the file is moved and after
  `PhotoCleanup` deleted the old photo. Nothing reads the thumbnails (no `square_`/`portrait_`/
  `mobile_` references), so removing `thumbnailSizes` removes the risk outright.

### Feedback
- **F-M1. Decode bomb in screenshots** (verified, run): `ScreenshotStore.php:54-59` — a 74-byte PNG
  declaring 15000×15000 is a fatal OOM; it runs after the report is saved, so retries duplicate.
  Fix: refuse `w*h > 40_000_000` before decoding (the sibling project's ceiling).
- **F-M2. Reporter title unescaped**: `Reports/view.php:64` passes `$report->title` raw into `__d`.
  Fix: `h($report->title)`.
- **F-M3. Reporter history shows raw English codes**: `Reports/view.php:113,117` print
  `in_progress`, `cannot_reproduce`, `priority`… to French readers. Also `Triage/view.php:192-195`.
- **F-M4. Automatic report titles are English and public**: `CrashCapture.php:646-650`,
  `LongListInspector.php:59` build titles with `sprintf` and set `is_public = 1`.
- **F-M5. `i18n_gaps` never checks plugin domains** (`src/Command/I18nGapsCommand.php:73,161-169`).
  The `feedback` catalogue is complete today (301 msgids, `.mo` byte-identical to a fresh compile),
  but nothing would catch the next gap — and it already misses HereGeocoding's (G-M5).

### HereGeocoding
- **G-M1. Any member can read any stored address**: self-service accepts any `location_id`
  (`UsersController.php:960`, `completeProfile` too; no `existsIn`/ownership in `UsersTable`).
  The profile then shows that location; stepping ids lists every family's address.
- **G-M2. `save` trusts client data and lets the first writer own a real `here_id`**
  (`HereGeocoderService.php:185-223`): a forged `default_data` for a real id is what everyone who
  later picks that address gets. Fix: take only `here_id`, always `lookup()` server-side.
- **G-M3. `lookup()` keeps HERE error bodies** (`HereGeocoderService.php:150-152`, no `isOk()`):
  a 429 is saved as an address with nulls; admin refetch reports an all-null diff as success.
- **G-M4. Widget keeps the old `location_id` when the text changes, and save failures are silent**
  (`geocoder_scripts.php:26-31,173-185`): the form saves address A while showing B.
- **G-M5. Strings reach French readers in English**: eight element strings ("Start typing to
  search…", "Apartment / Unit", "Use this address", "Can't find your address? Enter it
  manually", …) are not in `fr/default.po`; three JS messages are hard-coded English
  (`geocoder_scripts.php:198,220,240`); the controller's "Enter at least a street or city." is
  untranslated (`LocationsController.php:134`).
- **G-M6. Titles double-escaped in every edit form**: callers pass `hd(title)` and
  `autocomplete.php:67` does `h()` again — "d'Orléans" shows as `d&#039;Orléans` (run).
- **G-M7. Rolling back the plugin's migrations drops the host's `locations` table**: since
  4b068040 `up()` only records itself where the table exists, but `down()` still drops it.
- **G-M8. Admin delete checks Places but not Users** (`Admin/LocationsController.php:150`):
  members' `location_id` left dangling.

## Low

**Proffer/host:**
- Upload errors other than "no file" leave an `UploadedFile` on the entity → 500.
- Old photo deleted in `beforeSave`, before the save is known to succeed.
- Meet-package folders orphaned by abandoned wizards, `pkgClear()` and replacements.
- Package filename regex lacks `/u`, so `compétition` becomes `comp__tition`.
- Upload-failure and "Photo selected" messages concatenated instead of `{0}`
  (`step1.php:461`, `Admin/Store/Products/wizard.php:72-73`).
- EXIF/GPS kept on originals posted without the cropper.
- Plugin nits: wrong class named in the error, unchecked `mkdir`/`unlink`, `0777`, `jpeg_quality`
  100, an empty `/proffer` fallback scope.

**Feedback:**
- Per-member rate limit compares `date()` club time with UTC `created`
  (`ReportsController.php:472`), so "per hour" is really 4–5 hours.
- Purge has the same mixing (`FeedbackPurgeCommand.php:56-59`), and it orphans screenshot files
  because there is no `contain` (`:104-108`).
- `revoked_at`, `last_used_at` and `expires_at` are missing from `InstantColumns`.
- No cap on anonymous crash reports (the sibling project added 20/h).
- API "released" note is frozen in English (`ApiController.php:164-165`).
- An image the browser cannot decode (HEIC) is dropped without a word (`screenshot_field.php:186,196`).
- `release()` drops the `auto_class`/`priority` filters.
- Token revoke uses `window.confirm`.
- `number_format()` in `browser_log.php:38`.
- The console snapshot is never `forget()`-ed.
- `loadOwnTranslations()` registers nothing; fallback loading still works.

**HereGeocoding:**
- The "once per page" `static` guard never holds; the same pattern in `location_map.php` would
  give every map id `lmap-1`.
- `?lang=` on each autocomplete keystroke rewrites the session language.
- Hard-coded `/here-geocoding/…` URLs.
- `type` option is ignored.
- No server-side throttle on the metered proxy.
- Double-click makes duplicate rows or a unique-index 500.
- No `validationDefault`.
- Failed saves are not logged.
- `probe()` detail is in English.
- Plugin is outside `phpstan.neon` paths and has no tests.
- README is CakePHP 3-era.
- CONTRIBUTING.md's "exactly one crossing" is not true: `fetchTable('HereGeocoding.Locations')`
  appears in three host classes, plus the associations and the component.

## Checked and clean

- **Feedback screenshots:** server-sniffed allow-list without SVG, GD re-encoding, generated
  names, store outside webroot, served behind the report's access rule.
- **Feedback catalogue:** complete, `.mo` current, JS strings via `json_encode`, `i18nFormat`
  throughout.
- **Listeners:** bound once in Feedback and in HereGeocoding.
- **Routes:** every parameterised one has `setPass`.
- **Plugin classes:** all three are named `XxxPlugin`.
- **Logging:** no `'scope'` keys.
- **SQL:** no raw SQL strings in the plugins.
- **nginx `internal`:** covers member, practice and club-asset photos, as the sibling project's fix does
  credited (holed only by P-H2).
- **GD:** built with jpeg and webp.
- **Proffer events:** no listener return-value regression of 50d7f002.
- **HereGeocoding:** suggestion labels escaped, API key never reaches the browser or logs, CSRF
  enforced, anonymous callers denied.

**Sibling-project fixes not applicable:**
- **Geocoder:** c3f538b9, 38182e0d, dd50b590, d58cb6be, 5c07d743 and 7b5c4cbd.
- **Feedback:**
  - 7142aa2c is already covered by `.map` in `denyPaths`.
  - 11335d39 is a feature Open Swim Club does not have.
  - 8ad16f0d doesn't apply because uploads travel as data URLs.
