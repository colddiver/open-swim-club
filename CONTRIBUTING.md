# Contributing to Open Swim Club

`README.md` is the long-form manual: setup, environment, deployment. This file is the short version
for working on the code, plus the things that are easy to get wrong.

## How contributions work

Open Swim Club is developed in another repository and published here at each release, so a pull
request is not merged on GitHub. When one is accepted, the change is applied to the main repository
with you credited as co-author (`Co-authored-by`), it ships in the next release, and the pull request
is closed with a link to that release. Issues are welcome here as usual.

Contributions are accepted under the project's license, GPL-2.0-or-later (`LICENSE`). Before you
open a pull request, `composer check` must pass (below), and a change in behaviour comes with tests.

## What this is

Open Swim Club is a swim-club management application: memberships, seasons, practices and attendance, meets
and their registration wizards, a store, payments, CMS pages and in-app help — bilingual
(English/French) throughout. **Stack:** CakePHP 5.4 on PHP 8.5, MariaDB, Bootstrap 5 (public) and
AdminLTE 4 (admin). Runs in Docker; the same `Dockerfile` builds the dev, CI and shipping images.

**Key dependencies:** `cakedc/users` (authentication, TOTP), `cakephp/migrations`,
`dereuromark/cakephp-audit-stash`, `stripe/stripe-php`, `anthropic-ai/sdk` (AI assistance, optional at run time; `Docs/ai-assistance.md`), `symfony/html-sanitizer`,
`dompdf`/`mpdf`. First-party plugins live in `plugins/` (`Feedback`, `HereGeocoding`, `Proffer`).

## Layout

- `src/` — `Controller` (`Admin/` prefix for admin screens), `Model`, `Service` (logic that
  belongs to no one table), `Command`, `Auth`, `Middleware`, `Mailer`, `View`.
- `templates/` — by domain, mirroring the controllers; `templates/Admin/**` for the admin panel,
  `templates/element/` for shared partials.
- `config/` — `permissions.php` (SimpleRbac), `users.php` (CakeDC), `bootstrap.php` (timezone and
  per-column datetime types), `form_templates.php`. Also `resources/locales/` (gettext catalogues),
  `resources/reference-data/` and `Docs/` (design and audit documents).

## Commands

Composer scripts are the interface; `bin/check` is the gate.

```
composer check          # everything that must pass before a push (see below)
composer test           # PHPUnit
composer stan           # PHPStan level 5, with baseline
composer cs-changed     # phpcs, limited to the lines in your diff
composer smoke          # bin/cake smoke_test --debug
composer audit:all      # associations, entity fields, translations, help coverage, i18n gaps
```

CakePHP CLI runs inside the app container (`bin/cake migrations migrate`, `cache clear_all`,
`osc_bake`, …). `bin/check` itself runs **from the host**: its lint step needs `git`, absent from the
app image, and the rest needs PHP 8.5 and the test database, absent from the host.

## Before you push

`bin/check` runs, in order: changed-line coding standard → PHPStan → PHPUnit → a deprecation
filter → the five audits → `smoke_test --debug`. Cheapest first, so a broken push fails fast.

**Test baseline: 1,170 tests, ~5,550 assertions, no failures, no errors and no risky tests.** A
"did not remove its own error handlers" notice means something installed a process-wide handler and
left it there; scope it to the call that needs it, as `StripeService::sdk()` does. Anything beyond
the baseline is yours.

**Every gate covers `plugins/` as well as the app, and so does every audit.** Anything in
`plugins/` is ours to fix, Proffer included; `vendor/` is not. PHPStan, phpcs, PHPUnit and
`i18n_gaps` (which checks each plugin's own domain against its own catalogue) read all three
plugins. Two security audits once stopped at `src/` and missed members writing PHP into webroot
through Proffer's folder field (`Docs/plugin-audit-2026-10.md`). A new plugin goes into
`phpstan.neon` and `phpcs.xml` when it arrives.

**Both lint ratchets are deliberate, and they only turn one way.** `phpstan-baseline.neon` holds
~1,300 findings at level 5; `bin/cs-changed` filters phpcs to your diff because a full run is
~5,500 findings across 364 files. Leave the files you touch clean; never run `phpcbf` across the
codebase.

- **Never add to the PHPStan baseline.** Fix the finding, or say in the commit why it is a false
  positive. Shrinking it is welcome: when a fix removes entries, regenerate with
  `composer stan-baseline` and commit the smaller file.
- **What is left in it is mostly not bugs.** ~920 are entities PHPStan cannot type because they come
  out of a `find()` (CakePHP's query results are untyped), ~350 are `?->`/`??` redundancy lint.
  Reading the rest found four real defects in 2,700 findings (see the October 2026 commits), so the
  remainder is worth a look when you are in the file, not a sweep.
- **Model docblocks are generated, not hand-kept.** Table and entity `@property`/`@method`
  annotations follow the runtime model (bake's format, CakePHP 5 signatures). After adding a
  column or an association, update them — a stale annotation is how the baseline grew.
  `audit_entity_fields` fails on an entity `@property` that names nothing real.

## Conventions

- **Forms:** always `$this->Form->control()`, never raw `<input>`/`<select>`/`<textarea>`.
  `config/form_templates.php` supplies the Bootstrap classes, so don't pass `'class'` or label
  arrays. Narrow exceptions: input groups, JS-driven fields, radio groups with behaviour.
- **Dates for people:** `->i18nFormat()` with `IntlDateFormatter` constants, never PHP `->format()`
  — the latter is not locale-aware and prints English months in French. Machine formats
  (`'Y-m-d'` for input values, SQL, array keys) stay `format()`.
- **Auth:** favour CakeDC/Users defaults. Extend `UsersTable`/`UsersController` and the `users`
  schema; add no `AuthenticationMiddleware` and no service-provider interfaces on `Application`.
  Custom middleware slots in via `pluginMiddleware()` and `insertAfter(AuthenticationMiddleware…)`.
- **Anyone who can reach `/admin` must use two-factor.** No exceptions, whatever the role or
  however they got in. Today that is superusers and the club's current executives; there is no
  admin role (retired in December 2026), and access otherwise follows club data. `App\Auth\Staff`
  is the one definition of who that is: `TwoFactorRequirement` demands a code of them, the
  remember-me cookie is refused to them, and the screens explain it from it. So a change that
  opens the admin area to anybody new (a rule in `config/permissions.php`, a new earned role)
  changes `Staff` in the same commit. `PermissionRulesTest` fails if the admin-prefix rule and
  `Staff` disagree about anyone.
- **Logging:** `Log::error($msg, ['exception' => $e])` — **never** pass a `'scope'` key. Both
  engines are configured `'scopes' => null`, which means *unscoped only*, so a scoped message is
  silently discarded. CLI writes to `logs/cli-error.log`, web to `logs/error.log`.
- **Strings into JavaScript:** `json_encode(__('…'))`, never `h(__('…'))` into `textContent` —
  `h()` produces entities that `textContent` will not decode, and French is full of apostrophes.
  Emit whole sentences with `{0}` placeholders; never concatenate fragments.
- **A press that waits on a model shows a spinner.** Call `oscBusy.button(button, true)` and
  `oscBusy.status(line, text)` from `webroot/js/osc-busy.js` (every layout loads it), and give the
  button back with `oscBusy.button(button, false)`. A link or submit button that leaves the page
  needs only `data-osc-busy`. A line of text alone under the button reads as nothing happening.
- **Card headers with a button:** `d-flex align-items-center` on the header, title in a `<span>`,
  `ms-auto` on the button. Not `float-end`, not `justify-content-between`.
- **A dropdown past 50 options files a *Long list* feedback report.** The Feedback plugin reads
  every page served to a signed-in reader and counts each `<select>`/`<datalist>`, so a list that
  grows with the club's data names itself in triage. The fix is a search in its place; decline the
  report if the list is right as it is (`Feedback.inspect.longList` in `config/feedback.php`).
- **Widgets and theme blocks are generated, not written.** A block with a `builder` has its HTML
  rendered from `config` by a class in `src/Service/Cms/Builder/` through
  `templates/element/blocks/`; change the markup there, never in stored HTML (the next save in the
  visual editor would replace it). Its wording is in tokens it owns (`cms_tokens.owner`), named by
  id. `Docs/Widgets.md` has the model; `bin/cake cms_adopt_builders` takes older blocks over.
- **Entity field names:** every app entity extends `App\Model\Entity\AppEntity`. Plugin entities
  do not (a plugin depends on nothing in `src/`), so only the audit covers them. A name is real when it is a column, an association's property, a
  translated or virtual field, or has an accessor; `KnownFields` holds that list. Two checks hold
  the code to it:
  - **`bin/cake audit_entity_fields`** (in the gate) reads the declarations — `$_accessible`,
    validators, `@property` lines, the entity's own `$this->get('…')` reads — and every template:
    property chains on a variable whose `@var` names an entity class (followed through
    `belongsTo`/`hasOne`), `Form->control()` names inside `Form->create($entity)`, and the columns
    handed to `List->index()`. A template variable with no `@var` is not checked, so give it one.
  - **While debug is on**, reading a name that is not real raises a warning saying where, and
    which real name it probably meant. PHPUnit fails on it, and so does `smoke_test --debug`,
    which renders every page.

  A value that travels on the entity without being stored — a form's `password_confirm`, a count
  a query selects alongside each row — is declared in the entity's `TRANSIENT` constant, with a
  line saying who reads it. A finding in screens set aside on purpose goes in
  `config/audit_ignore.php`, with the reason.
- **Schema discovery:** read `src/Model/Table/XxxTable.php` first — `DESCRIBE` omits
  TranslateBehavior fields, which live in `content_translations`. Query the database for data,
  not for schema.
- **Migrations:** `BaseMigration` has no `hasColumn()`, but the table it hands you does:
  `$this->table('t')->exists()`, `hasColumn()`, `hasIndexByName()`, `getColumn()`, and
  `$this->hasTable()`. Probe with those, not `INFORMATION_SCHEMA`.
- **Scaffolding:** `bin/cake osc_bake ModelName --translated-fields=…` bakes the house CRUD pattern
  from `templates/plugin/Bake/` — not `templates/bake/`.
- **Plugins and app code stay on their own sides of the line.** A plugin owns its tables,
  migrations, routes, templates, translation domain (registered by its own `bootstrap()`, or it
  falls through to the host catalogue) and its own `README.md` — read that rather than re-deriving
  the wiring. App code reaches a plugin through its **public service classes only**
  (`HereGeocoding\Service\HereGeocoderService`), so don't query a plugin's tables from `src/`, and
  never the reverse. One older exception stands: `Users` and `Places` belong to
  `HereGeocoding.Locations`, and the admin's Locations and Places screens read it directly (the
  plugin README lists them). Don't add to it. Host wiring stays in `config/plugins.php`,
  the plugin's own config, `config/permissions.php` and a named element or two; a rule stated on
  both sides drifts (Feedback's triage audience is declared twice, and changing one denies
  everybody). Stripe is the known exception and **not** an oversight: provider-as-plugin was
  parked by decision, fixes belong in `StripeService` / `RefundService`, and the extraction is not
  to be proposed unasked.
- **Use the ORM. Raw SQL only when the ORM cannot express the thing at all.** This means a SQL
  string through a Connection (`execute()`, `query()`, `getDriver()->exec()`), or
  `Connection::insert/update/delete()` standing in for a Table. Write every query with Table
  finders and the query builder. "Clearer as SQL", "one round trip" and "the ORM can't do X" are
  not reasons: the October 2026 audit (`Docs/raw-sql-audit-2026-10.md`) found 98 raw statements,
  and 75 of them could have been written with the builder all along:
  - **Any SQL function:** `$q->func()->DATE_FORMAT(['col' => 'identifier', '%Y-%m' => 'literal'])`.
    The same works for `TIMEDIFF`, `TIME_TO_SEC`, `FIELD`, `TIMESTAMPDIFF` and `NULLIF`.
    `dayOfWeek()`, `extract()` and `dateDiff()` are built in.
  - **Conditional sums:** `func()->sum($q->newExpr()->case()->when([...])->then(...))`.
    `COUNT(DISTINCT x)` is `func()->count($q->newExpr('DISTINCT x'))`.
  - **Subqueries:** `exists()` / `notExists()` with `equalFields()`, correlated or scalar subqueries
    in a select or a where, and a subquery as a join table (`->innerJoin(['ps' => $subquery], …)`).
    Joins take arbitrary, non-equi conditions. `having()`, `union()` and window functions (`over()`)
    all exist.
  - **Plain arrays instead of entities:** `Table::unhydratedFind()` (`disableHydration()` is deprecated).
  - **Writes that should skip the behaviours:** `Table::updateAll()` / `deleteAll()` /
    `insertQuery()`. They skip behaviours exactly as raw SQL does, but with typed binds.
  - **The schema:** `getSchemaCollection()->listTablesWithoutViews()` / `describe()` cover columns
    and primary/unique constraints. Use an uncached `new Schema\Collection($conn)` where a stale
    cache would hide drift. `Driver::version()` replaces `SELECT VERSION()`.

  What genuinely stays raw is short: DDL and session settings (`DROP`, `SET FOREIGN_KEY_CHECKS`,
  `SHOW CREATE TABLE`), whole-database dump, reset and restore, the admin SQL console, sweeps over
  tables discovered at run time that have no Table class, and the Feedback plugin's crash capture.
  The crash capture runs inside exception handling, where a Table's schema describe and global model
  listeners can themselves be what failed. Every one of these carries a comment immediately above
  it saying why. A new one needs the same, and the reason must name what the builder cannot do.
  - **Converting to the builder has two traps.** Results come back typed: a date is a `Date`, and
    `(string)$date` follows the locale and breaks in French (FB-0047), so use `->format('Y-m-d')`.
    Two `Date`s compared with `===` are never identical. And translated tables (`meets`,
    `swim_strokes`, `places`, `seasons`, `club_coaches`, fee and expense types) are joined by table
    name (`->innerJoin(['m' => 'meets'], …)`), never with `innerJoinWith()` through them. Fetch
    their names in a second query (see the Gotchas below).
  - **Raw SQL leaves the behaviours behind** — Translate, WhoDidIt, Timestamp and the audit trail
    all hang off the ORM save path, so a raw `UPDATE` is unrecorded and invisible in Change
    History. Sometimes that is what you want; it should never be an accident.
  - **Bind with explicit column types.** Feedback's auto-capture bound values untyped, a
    `Cake\I18n\DateTime` stringified to locale format, MariaDB refused it, and 1,656 reports fell
    through to a log file that reads like success while the board sat empty.
  - **Never `NOW()`, `CURDATE()` or `date()` against a stored column.** The connection runs in UTC,
    PHP runs in the club's zone, and the columns are of both kinds (see *Two kinds of datetime*).
    Take "now" from PHP, as a `DateTime` in the zone of the column it is compared with, and bind it
    typed. Seven of the audit's twelve bugs were this.

## Reference data

`resources/reference-data/riverbend-reference-data.sql` is a complete fictional club, so nobody
develops against an empty database. Data only, destructive, repeatable, no seeds needed first;
README § *Reference Data* has the commands and the sign-in accounts. Three rules govern it:

- **Everything in it is invented** — `@example.invalid` addresses, 555-01xx phone numbers, email
  triggers shipped off. It is imported onto machines holding real SMTP credentials, so nothing in
  it may be able to reach a person. Never add a real address, a key or a secret.
- **Dates are offsets from `@base` (`CURDATE()`)**, never literals, so a season is always in
  progress and the wizard always works; dates of birth too, so ages stay in their age groups.
- **A migration or a new seed means revisit it.** A renamed column breaks the import outright; a
  new seed leaves it quietly short of rows, which is worse because nothing complains. Prove it by
  importing into a freshly migrated database and running `bin/cake smoke_test --debug`.

## Gotchas

These each cost a debugging session. They are not hypothetical.

- **A "missing" column is usually a translated one — look in `content_translations` first.**
  Translated fields have no column of their own: with `TranslateBehavior` on the EAV strategy and
  `defaultLocale => ''`, every value, English included, is a row in `content_translations`
  (`model`, `foreign_key`, `field`, `locale`, `content`). So `DESCRIBE`, the migrations and
  `INFORMATION_SCHEMA` all say the field does not exist, while the screens, entities and old data
  say it does. Before concluding a field was dropped, adding a column, or deleting code that
  "reads nothing", run `SELECT DISTINCT model, field FROM content_translations` and check the
  table class for `addBehavior('Translate', …)` — and its git history, since a behaviour removed
  by accident leaves the data orphaned rather than gone. This has fooled us more than once:
  `store_product_variants.color` looked dropped for six months because a commit about something
  else removed the behaviour, and the fix first proposed was a migration adding a column that
  would have hidden the real values for good.
- **Don't `innerJoinWith()` through a translated table.** Joining `SwimStrokes` from further away
  (`SwimEvents.SwimEventDefinitions.SwimStrokes`) makes the Translate behaviour turn the join into
  an eager load that fails with "Unable to load `SwimEventDefinitions` association". The practice
  stopwatch failed this way on every save, unnoticed because the reference data has no practice
  times. Join as far as the foreign key and map it (`SwimStrokesTable::codesById()`).
- **Two kinds of datetime.** Instants (`created`, `modified`, `*_at`, stored UTC) and wall-clock
  values (`meets.start_datetime` reads 09:00 because someone typed nine in the morning).
  Conversion is registered **per column** in `config/bootstrap.php`; a global
  `setDatabaseTimezone('UTC')` is the obvious fix and would move every meet in the club's history.
  A new instant column means adding its name to `$instantColumns`. The day an instant falls on is
  the club's day: convert it before comparing it with a date (`DATE(created)` in SQL is the UTC
  day). The database connection's `NOW()` is UTC, and PHP's `date()` is club time, so neither is
  right for both kinds of column.
- **Translations need the `.mo` recompiled.** CakePHP prefers the compiled catalogue, the `.mo`
  files are git-tracked, and there is no build step, so editing `fr/default.po` alone changes
  nothing. Recompile with `msgfmt --no-hash` (without the flag you get ~20 KB of hash-table noise
  in the diff), clear the cache, check with `bin/cake i18n_gaps fr`. That command extracts the
  msgids from `src/` and `templates/` itself on every run, so there is no `default.pot` to keep
  up to date: add each new string to `fr/default.po` and the gate tells you which ones you missed.
  `bin/cake ai_translate_catalogue fr` can draft them, if you have a model connected; it marks
  each draft `#, fuzzy` and the gate fails on it until you have read it and deleted the flag.
  (A tracked `.pot` used to be hand-appended per commit; strings that were not appended went
  unreported and shipped in English.)
  The extract skips a `__()` whose string follows a comment inside the call, and so does the gate:
  put a long sentence on the line with `__(` and its `phpcs:ignore` above the statement.
- **`$_accessible` drops fields in silence.** A stale whitelist after an FK rename means
  `newEntity()` discards the field, the INSERT goes out without the column and everyone gets a
  bare 500 — a whitelist is not a permission check. Guarded fields (`is_superuser`, `created`)
  vanish the same way in any script that mass-assigns. `audit_entity_fields` now fails on a
  whitelisted name that is not a field; a guarded one is still yours to remember.
- **A misspelt field name is not an error, anywhere.** Read, it is null, so a card simply never
  shows (`$event->event_participants`, when the property is `club_event_participants`). Posted,
  it is dropped, so a checkbox never saves (`requiresTravel`, when the column is
  `requires_travel`). Both shipped and stayed for years. Two checks now hold every name to the
  real model (see *Entity field names* under Conventions); renaming a column or an association
  means running `bin/cake audit_entity_fields` and the smoke test before you push.
- **`permissions.php` can be stricter than the screen.** SimpleRbac refuses with a 302 to `/`, not
  a 403, so nothing reaches `error.log` and `fetch` parses the home page instead of JSON. When an
  endpoint "does nothing" for one role, compare `permissions.php` against the service the template
  used to decide whether to render the button.
- **`postLink()` inside another `<form>`** emits a nested form the browser discards; the click
  handler then throws in the console and no request is ever made. Pass `'block' => 'name'` and
  `fetch()` it after the outer `</form>`.
- **Deprecations only fire when debug is on** — `deprecationWarning()` returns early otherwise,
  so the gate runs `smoke_test --debug` and fails on what it sees. Do not turn that off.
- **PHPStan's warm result cache hides memory problems.** Locally it re-analyses almost nothing, so
  a run that would die in CI passes in a second; `phpstan clear-result-cache` shows what CI sees.
- **Seeds ignore `--connection`.** `config/Seeds/*Seed.php` insert through the ORM, which resolves
  the *default* connection, so `seeds run --connection=scratch` reports success while writing to
  the working database. Only `migrations migrate --connection=…` honours the flag.
- **A stripe-php major is an API upgrade.** Each one pins a newer Stripe API, which can refuse
  fields the last accepted; 22.0's would have failed every card payment with the gate green, since
  no test talks to Stripe. `StripeService::API_VERSION` names the version every request and every
  new webhook endpoint uses, and `StripeServiceRequestsTest` fails until it matches the SDK's pin:
  read Stripe's changelog for the new version before moving it, and check the requests in that test.
- **Swim times are centiseconds**, not milliseconds. Read them with `App\Lib\SwimTime::parse()` and
  print them with `SwimTime::format()`; don't write another parser or formatter. Every time
  column now holds them; two that held milliseconds were converted in October 2026, and meet seeds
  had both (the wizard wrote milliseconds into a centisecond column). `bin/cake time_units_report`
  flags any seed that does not read as centiseconds. Browser JS works in the watch's milliseconds;
  convert at the edge.
- **Every redirect is absolute, on `site_settings.full_base_url`.** A session cookie belongs to
  one host, so a visitor on any other name of the site (`www.`) was signed out by the first
  redirect: FB-0046's "login twice". `CanonicalHostMiddleware` moves GET/HEAD to that host
  first; it compares the hostname only, since behind the proxy the app sees http and port 8080.
- **`config/app_local.php` is generated** from the environment by `docker/entrypoint.sh` at every
  container start. A hand edit survives until the next restart; put the value in the entrypoint.
- **CLI and the web server are different users.** Commands run as root write root-owned cache
  files php-fpm cannot refresh, surfacing as a PHP warning glued to the front of a JSON response.
  Every `FileEngine` in `config/app.php` sets `'mask' => 0666` for this — do not remove it. Run
  `bin/cake` as `www-data`, and clear the model cache if you did not.
- **Test-suite specifics:** the test database is MariaDB, not SQLite (the finance services call MariaDB's
  `DATE_FORMAT`/`TIMEDIFF`/`TIME_TO_SEC`). PHPUnit 13 ignores `@dataProvider` — use
  `#[DataProvider]`. Plugin config is not loaded during `setUp()`, so hash passwords directly
  rather than through the CakeDC entity. `IntegrationTestTrait` cannot carry an uploaded file.
  Pick a fresh block of fixture ids per class; they collide otherwise.
  **Extend `App\Test\TestCase\AppTestCase`, not Cake's `TestCase`.** Cake's `setUp()` replaces the
  global EventManager, and the bootstrap runs once per process, so without the base class every test
  silently loses the instant-column UTC typing and the audit trail. The suite runs in
  `America/Halifax`, whatever the machine's database says, so seed instants with `gmdate()` and
  local dates with `date()`.

## The Docker image

The `Dockerfile` has three stages — `base`, `ci`, `app` — and `app` stays last so a plain
`docker build .` still produces the shipping image. There is one extension list, in `base`.
**Do not reintroduce a second one**: installing PHP at run time in CI cost two releases, one to
extension drift and one to an hour-long apt prompt.

The tests run in the `ci` stage. It deliberately omits `docker/php-prod.ini` (it would blind the
deprecation gate) and `APP_ENV` (`prod` turns on secure cookies, which integration tests cannot
satisfy over http). So PHP's 128M default `memory_limit` applies in CI, and a command that needs
more has to say so.

## Releases

A pushed version tag is a release: the maintainer tags, and the release pipeline runs the full
suite, builds the image, checks that it starts, and publishes it. Contributors never tag. Docs and
copy are patch releases however many arrive; the minor digit is for a new capability.
