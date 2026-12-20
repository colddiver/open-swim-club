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

`bin/check` runs, in order: a scan for secrets → changed-line coding standard (against the main branch, and
against the last release, which is what GitHub compares) → PHPStan → PHPUnit → a
deprecation filter → the five audits → `smoke_test --debug`. Cheapest first, so a broken push fails fast.

**A made-up token or password in a test must not look like a real one.** `bin/check-secrets` (gitleaks)
reads the last commit, and the publish job refuses a release over the same finding: write
`'the-link-in-the-email'`, not 32 hex characters.

**The templates are analysed too,** by `phpstan-templates.neon` (`composer stan` runs both): a class with
no `use` line, or a method that is not there, fails the gate. **The smoke test opens the pages outside
`/admin` as a superuser, a member (in French), a coach and a visitor, and fails on any PHP warning** as
well as on a 500. It can only draw what there is a record of, so a new kind of record gets a row in the
reference data. It never posts a form: what a form does with odd values needs a test.

**Test baseline: 2,340 tests, ~11,060 assertions, no failures, no errors and no risky tests.** A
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
~710 findings at level 5; `bin/cs-changed` filters phpcs to your diff because a full run is
~5,500 findings across 364 files. Leave the files you touch clean; never run `phpcbf` across the
codebase.

- **Never add to the PHPStan baseline.** Fix the finding, or say in the commit why it is a false
  positive. Shrinking it is welcome: when a fix removes entries, regenerate with
  `composer stan-baseline` and commit the smaller file.
- **What is left in it is mostly not bugs.** Most are entities PHPStan cannot type because they come
  out of a `find()` (CakePHP's query results are untyped), the rest mainly `?->`/`??` redundancy lint.
  Reading the rest found four real defects in 2,700 findings (see the October 2026 commits), so the
  remainder is worth a look when you are in the file, not a sweep.
- **Model docblocks are generated, not hand-kept.** Table and entity `@property`/`@method`
  annotations follow the runtime model (bake's format, CakePHP 5 signatures). After adding a
  column or an association, update them — a stale annotation is how the baseline grew.
  `audit_entity_fields` fails on an entity `@property` that names nothing real.

## Conventions

- **A card payment goes through `CardCheckouts`.** `start()` asks for it and keeps what it is for in
  `card_checkouts`: the lines at the price agreed, which are held on the shelf for 15 minutes.
  `settle()` delivers it, once, in one transaction, and is called by both the browser that comes back
  and the webhook, since either may be the only one to arrive. So nothing about a purchase may live
  only in the session, and what delivers it is a `Purchase` in `src/Service/Checkout`, not a
  controller: it says what is due now, and throws rather than log and carry on. `settle()` calls
  `PaymentReturn::check()` first; the id in the return address is the visitor's to write. (Club
  entries paid by link have their own, `ClubEntryPayments`.)
- **A rehearsal is paid on `SandboxStripe`, which is `StripeService` on test keys.** So every call in
  `StripeService` goes through its own client, never the SDK's static resource calls, which use the
  live key. Whether a checkout is a rehearsal is decided when it starts (`card_checkouts.is_test`,
  `Purchase::isTest()`) and a payment's account follows `payments.is_test`
  (`RefundService::stripeFor()`). Its events arrive at `/payments/webhook/sandbox`, which acts only on
  rehearsals: Stripe sends every test event of the account there.
- **A card is typed in one form,** `templates/element/stripe_form.php` with `webroot/js/osc-stripe-pay.js`.
  A page gives it the amount and its addresses; what answers the payment address returns
  `complete_url` when nothing is owed.
- **A screen comes back to where it was opened from.** A link to it is `$this->Back->from($url)`, which says
  where in `?redirect=`; its own Back and Cancel are `$this->Back->to($default)`, its delete `->along($url)`,
  and the controller ends with `_safeRedirect($default)`, or `_keepingReturn()` when it stays on the record.
  A wizard remembers it with `_wizardExit()`. An add form opened for a season reads `_seasonAsked()`.
  `BackToTheSeasonManagerTest` follows every link out of the season manager, `BackToTheMeetManagerTest`
  those of a meet's.
- **A screen that adds a thing and one that changes it share their fields,** in an element under
  `templates/element/admin/`. Written twice, one of them ends up short of a field. The index and forms
  `osc_bake` writes are left as it writes them.
- **Look a card payment up with `find('byProcessorId', …)`.** It has two ids at Stripe, the intent's
  and the charge's, and a row may hold either. `payments.provider_payment_intent_id` is unique, so
  one card payment is one row. Tests drive all of it through `FakeStripeTrait`, whose
  `stripeSaysPaid()` is the webhook; none talks to Stripe.
- **Money leaves after it is written down.** A coach's payout (`CoachPayouts`) is recorded as
  `pending`, then sent under the payment's id as its idempotency key, then settled; with no answer it
  stays `pending` until somebody presses *Finish this payment*. Anything else that sends money goes the
  same way round. A refund carries its form's token as the key instead.
  A coach's bank details are the coach's to give: the site emails them (`CoachPayoutSetup`), and they
  do it at `/payout-setup`, signed in, after a step-up. No admin screen opens that form.
- **A figure has one place that works it out.** A season's money, its store and its meets included, is
  `SeasonFinanceService`; a variant's price is `effective_price`, where 0.00 is free; a meet's fees are
  `MeetSignUp::feeLines()`; the charge behind a payment is `StripeService::chargeFor()`; what was given back
  of one is `RefundService::refundsOnBooks()` against `movedMoney()`.
- **The currency is `SiteSettingsTable::currency()`**, for charges and for display. Never write `'cad'`,
  and name it to `Number::currency()` in anything a command can run: there it has no default.
- **Only `StoreStockService::adjust()` changes a count on the shelf.** It locks the row and writes the
  history with it, so the two always agree.
- **Amounts are `decimal` columns, which PHP reads as text.** Cast to `(float)` before testing one:
  `"0.00"` is true.
- **Filing somebody with the governing body goes through `ClubGoverningBodyRegistrationsTable::record()`,**
  and `copyToMemberships()` after it; `season_memberships.is_registered_with_governing_body` is only a
  copy. A form that posts every row it lists posts what each said when it was opened (`was`), and only a
  row that changed is acted on.
- **A row in the books is checked where it is and where it is going** (`LedgerOwnerTrait`), and a season
  whose accounts are closed is not reopened by moving its end (`SeasonsTable::datesReopenAccounts()`).
- **What the database would refuse is said on the form.** Text too long and numbers too big are looked after
  for every table by `App\Model\ColumnLimits`, from the schema. A column that must have a value gets
  `App\Model\Rule\Given` in `buildRules()`, and a foreign key `existsIn()`. `AppController::invokeAction()`
  answers a `delete…` action whose record is still in use with a message, and an admin address without its id with
  a 404; a wizard checks its step with `_stepExists()`.
- **An edit screen updates rows; it does not delete and recreate them.** Other records hang off the id:
  volunteers off a meet's session, attendance off a membership. The database cascades some of those
  deletes, with no ORM event and nothing in Change History. Carry the id through the form, check it
  belongs to the record being edited, and cancel or keep what is in use.
- **Both meet wizards save through `MeetWizardSaver`,** in one transaction, every row checked. What is
  refused throws `MeetWizardRefused` with its step, nothing is saved, and the wizard goes back there with
  what was typed. A new step saves in it too, through its `write()`; never an unchecked `save()`.
- **Both season wizards save through `SeasonWizardSaver`,** the same way: one transaction, and what is
  refused throws `SeasonWizardRefused` with its step. A step removes only what it showed: anything it
  leaves out (the governing body's fees, a coach package's dates) stays as it is. The edit wizard
  remembers what it loaded and will not save over a season changed since.
- **Which packages a swimmer is sold goes by the club's own filing with the governing body** for the season's
  year (`SeasonMembershipPackage::isOpenTo()`): returning ones if they are filed, new ones if not, and all
  of them when the season has no such year. A package's name does not say which it is, so it is shown as
  `labelled_name`, or with `element('package_audience')` where one is chosen.
- **The season a day belongs to is `find('covering', day: …)`** on `SeasonsTable`, which also settles
  seasons that overlap; `currentSeason` uses it. In a query over many rows it is `caseCovering()`. `is_cancelled` is never null.
- **Ids posted by a visitor are looked up within what they belong to.** The events and combos of a
  registration must be in that meet's program and open to the swimmer (`MeetsController::_openTo()`).
- **A public form does not say whether an address has an account.** It answers everybody in the same words
  and lets the email make the difference (`MeetsController::_emailAccessLink()`).
- **Change History is written with the change,** inside its transaction, and undone with it
  (`AuditStash.saveType` in `config/app.php`). A bulk import wraps itself in `AuditTrail::silenced()`.
- **An age at a meet is `Meet::ageOn()`**, by the meet's own age rule, and its group is
  `SwimAgeGroupsTable::groupOf()`: entries, heats, the psych sheet and results must agree. Ages
  elsewhere follow the site's setting, for the season in question
  (`SwimAgeGroupsTable::idForDateOfBirth($born, $season->start_date)`), a practice's times included. What is not known stays null; never
  fall back to the first age group or gender.
- **Recognise a row by its id, code or flag, never by its name**, which is translated and the club's to
  change. A mixed event is `SwimGender::isForEverybody()`; a stroke is its `code`, and a
  gender is `SwimGender::IDS[$letter]`; a course is `SwimCoursesTable::idForLength($metres)`.
- **Names are compared folded,** by `App\Lib\PlainText::fold()` (accents, punctuation and case aside),
  and people's by `PersonName`.
- **A relay is an administrator's to enter,** on the meet's relay page: `MeetsController::_openTo()` offers a
  swimmer none, and a `per_relay` fee is shown there and never charged to a swimmer.
- **What the club knows of its own swimmer is not asked:** `MemberDetails::of()` gives a member's club, code
  and registration number for a meet, and null for a swimmer from elsewhere, who is asked.
- **What a swimmer entered is listed by `EnteredEvents`,** on every screen and in the emails
  (`{{registration.event_list}}`; `{{registration.events}}` is only their number). A table of registrations
  has `meet_entries/events_toggle` in the line and `events_row` under it.
- **Whom the club may enter in a meet is `AdminEntries::mayEnter()`,** and whether a swimmer may correct those
  entries from their payment link is `EntryCorrections::mayCorrect()`: the club's setting, off by default.
- **A meet is run from the meet manager** (`Meet::isManaged()`): one the club hosts, or one another club hosts
  and the club enters, whose manager has only the entries, the relays and the entry file. The rest of such a
  meet, and a meet each swimmer enters with the host, is on `meets/view`.
- **What a club entry costs changes only after `ClubEntryPayments::endIntent()`,** which closes the card
  payment opened for the old amount, or says one is under way and nothing may change.
- **A session of the host's file is found by its events, or its day and time, never by its number**
  (`MeetEventsImport::matchSessions()`): a host may publish a file a day, each with a session 1. The pool is
  each event's, not the header's letters. What a file asks that the meet has no field for is said
  (`MeetEventsImport::conditions()`), not dropped.
- **What a results service has that is new is read by `App\Service\Swim\NewMeets`,** which names the meets it
  could not read; whoever asked is told which.
- **A time from a swim service says which identity brought it** (`swim_time_entries.source_service`,
  `source_external_id`), and removing the identity deletes those and no others
  (`SwimTimeEntriesTable::deleteBroughtBy()`). Linking goes through `UserSwimServicesTable::claim()` and
  `release()`: one identity is one account's. Tests use `FakeSwimService`; none reaches a real service.
- **Only a confirmed registration is an entry.** Heats, psych sheets and relays leave out drafts and
  unpaid ones.
- **Forms:** always `$this->Form->control()`, never raw `<input>`/`<select>`/`<textarea>`.
  `config/form_templates.php` supplies the Bootstrap classes, so don't pass `'class'` or label
  arrays. Narrow exceptions: input groups, JS-driven and compact (`-sm`) fields, radio groups with
  behaviour; there the label still names its field (`for`, or `aria-label` on the field).
- **Dates for people are said by `App\Lib\LocalDate`:** `day()`, `moment()`, `time()`, and
  `parts($date, 'MMMEd')` for a choice of parts, which each language puts in its own order and on its own
  clock. Never PHP `->format()`, which prints English months, nor a pattern like `'MMM d, y'`, which keeps
  the English order in French (`DatePatternTest`). Machine formats (`'Y-m-d'` for input values, SQL, array
  keys) stay `format()`. Text saved for later (a heat sheet) keeps `H:i` and is said by `App\Lib\ClockTime`.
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
  `Staff` disagree about anyone, or if any rule under an admin prefix admits somebody who is not
  staff: what coaches use as well lives outside `/admin` (`AiAssistant`, `MediaUploads`).
- **Who somebody is to the club has one answer.** `Staff::isSuperuser()`, `Staff::is()` (superuser or
  executive) and `Staff::leads()` (a coach as well) take the signed-in identity; never test `is_superuser`
  or a role by hand. For which seasons a coach or an executive counts as one is `App\Auth\ClubRoles`: the
  one running and the next once it is open, and between two seasons the last committee.
- **Who the executives are changes through `App\Service\ExecutiveChanges`,** whatever the screen: a
  superuser's change is made, an executive's becomes a request in `club_executive_requests` that a
  superuser decides. Never save or delete a `ClubExecutives` row that puts somebody on a committee, or
  takes them off it, from anywhere else.
- **An admin action that deletes has a name starting with `delete`,** and is then a superuser's alone.
  The few an executive may use are listed in `config/permissions.php`, and `PermissionRulesTest` lists
  them again.
- **What an account may do is set by code, never by a form.** `role`, `active`, `additional_data` and the
  payout account are closed to mass assignment in `User`, so they are assigned one by one where they are
  decided. Every password goes through `PasswordPolicy`, and a new username through `User::USERNAME_PATTERN`.
- **The site's address and its mail server are superusers' alone** (`SettingsController::isForSuperusers()`):
  every password reset goes through both. A column named `…token`, `…secret` or `…password` is left out of
  Change History by its name.
- **A session or an email is not the person.** Changing a password or an email address asks for the
  current password; turning two-factor on or resetting it asks for a step-up (`_stepUpFirst()`). A
  sign-in link proves the mailbox only, so it never skips the code, and one made for somebody else
  goes in `subject_tokens`, never `tokens`: the dispatcher sends `tokens` to every recipient.
- **What somebody typed is text until a sanitiser says otherwise.** An icon link is
  `'escapeTitle' => false`, never `'escape' => false`, which also leaves the URL, `title` and `confirm`
  raw. A path taken from the request goes through `App\Lib\LocalPath`. Rich text is cleaned on save
  for the fields in `ContentTranslationsTable::RICH_TEXT`, whose tables must name
  `'translationTable' => 'ContentTranslations'`, and printed with `$this->RichText->html()`. A code
  editor saves through `CodeEditorTrait::_codeToStore()`, and `{{tokens}}` are filled in only by
  `SiteTokens::expand()`. A link to a stored address is `WebAddress::safe()`, and its table has the
  `AllowedAddress` rule. In JavaScript, anything put into `innerHTML` goes through `escHtml()`.
- **A token in an email is text**, and `AppMailer::_resolveEmailTokens()` escapes it in the body. One whose
  value is HTML the site built is listed in `EmailTokens::HTML`, and whatever builds it escapes what is in
  it. A dispatch whose `tokens` hold words, dates or amounts passes a closure: it is called once for each
  recipient's language. A link in an email is a path (`Router::url('/seasons/…', true)`), never a route
  array, which takes the prefix of the admin page that sends it and fails from a command.
- **A group email leaves out who asked not to get them** (`email_opt_outs`, by address): send to what
  `RecipientGroups::resolve()` returns. What is about one person goes through `EmailDispatcher` and is
  always sent.
- **What stands around a page is read in `AppController::beforeRender()`, not `initialize()`.** Wording,
  pictures, theme blocks, menus and widgets come from `SiteLayout`, and only when a layout is about to
  be drawn, so an autocomplete pays for none of it. An action that needs the wording itself asks
  `siteStrings()`. `RequestCostTest` counts the queries.
- **Do not look one row up inside a loop over many.** Read them in one query and index the result; a
  list of names is `UsersTable::names()`, which reads nothing else of an account. `QueryLogTrait`
  (`queriesDuring()`, `readsOf()`) lets a test say how many queries something may run.
- **Before asking another site or a model something slow, let go of the session** with
  `HeldSession::release()`, or every other page of that person waits. Put a limit on how long one request
  may spend, and say on the page what was left out.
- **Our scripts and stylesheets are loaded with `$this->Html->script()` and `->css()`,** which add the
  time the file changed (`Asset.timestamp`). A hand-written tag has none, and a browser keeps the old file.
- **Settings are read once per request.** `SiteSettingsTable::remember()` does it as the request begins,
  and saving or deleting one forgets them. Write settings through the table: an `updateAll()` would
  leave the rest of that request with the old value.
- **A check before an insert is not a guard; a unique key is.** Two requests at once both find nothing.
  Put the key in the database, and `OnceOnlyTrait` on the table turns its refusal into an ordinary
  error on the field. A migration that adds one to existing data must survive duplicates: it falls back
  to a plain index and says so, and `bin/cake unique_keys` finishes the job (`IndexesAndUniqueKeys`).
  `season_memberships` has no such key on purpose: who cancels and comes back has two rows.
- **The signed-in account is read again on every request** (`CurrentAccountMiddleware`), so what the
  club gives or takes away counts from the next page. Never decide from the copy in the session
  (`$session->read('Auth')`). `active` false means two things: not confirmed yet, or switched off by
  the club, which `deactivated_at` marks; nothing that is emailed may switch the second back on.
- **An account is not a membership.** Anybody can make an account, start a registration, or say they
  will pay by cheque. What is for members (who swims, who is going where) asks
  `SeasonMembershipsTable::isMemberOf()` for one season or `isMemberNow()` for the club, never whether
  somebody is signed in or has a `season_memberships` row; `is_valid_member` is
  `isMemberOf()` the current season.
- **Whatever checks a password or a code counts the wrong ones**, through `RequestThrottle`
  (`forLogin()`, `forCodes()`, `forConfirmations()`), and stops checking once the tries are used up,
  so that right and wrong get the same answer.
- **No form writes an account through another record.** `patchEntity()` marshals associations by
  default, so an entity keeps its links to users (`user`, `createdBy`) out of `$_accessible`, which
  `AccountsAreNotNestedTest` checks. That does not protect an account already loaded with
  `contain()`: pass `'associated' => []` there.
- **Logging:** `Log::error($msg, ['exception' => $e])` — **never** pass a `'scope'` key. Both
  engines are configured `'scopes' => null`, which means *unscoped only*, so a scoped message is
  silently discarded. CLI writes to `logs/cli-error.log`, web to `logs/error.log`.
- **Strings into JavaScript:** `json_encode(__('…'))`, never `addslashes()`, and never `h(__('…'))` into `textContent` —
  `h()` produces entities that `textContent` will not decode, and French is full of apostrophes.
  Emit whole sentences with `{0}` placeholders; never concatenate fragments.
- **A file in `webroot/js` holds no words of its own.** It asks for each by its English, `T('Clear')`,
  and the page that loads it says them in `templates/element/script_text.php`, where the catalogues see
  them (`ScriptTextTest`). Names of months and days, and the clock, come from the browser's `Intl`.
- **What stands in for a missing language is `App\Service\Cms\Wording`'s to say:** the club's main
  language, then any other. English has no place of its own, so never `$translations['en'] ?? …`.
- **A page loads nothing from another site,** Stripe and the map tiles aside. A library goes in
  `webroot/lib/<name>-<version>/`, only the files that pages load. A new outside address also goes in the
  Content-Security-Policy in `docker/nginx.conf`, which is reported, not enforced, for now.
- **A visitor's address is `RequestThrottle::resolveClientIp()`,** which believes the proxy and nobody else.
- **The registration form carries a calculation for the browser** (`BrowserPuzzle`, `webroot/js/browser-puzzle.js`),
  which stops the bots that post a form without running its scripts. A test that registers sends
  `BrowserPuzzle::solve()`.
- **An address that leads nowhere is a 404 before the permissions are asked** (`UnknownPageMiddleware`). It
  goes by the controller's public methods, so a page that exists still sends a visitor to sign in.
- **A picture somebody uploads loses its metadata or is refused** (`ServableImage::withoutMetadata()`, or
  `ImageTransform::cleanOrRemove()` in Proffer): a phone writes where it was taken. `bin/cake
  clean_pictures` finds those stored before this, and `--fix` cleans them.
- **A script of the page is answered with `_json()` or `_jsonError()`** of `AppController`: a refusal is
  always under `error`.
- **Who saved a row is the WhoDidIt behaviour's to write** (`created_by`, `modified_by`). An action sets it
  by hand only for a table without the behaviour.
- **A folder is emptied with `FolderTree::remove()`,** which removes a link and not what it leads to.
- **A code editor has an *Edit with AI* panel,** `templates/element/ai_code_panel.php`, and its entry in
  `CodeSurfaces`. What a model changes is compared with what was there by `CodeGuards`, whoever asked.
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
  plugin README lists them). Don't add to it. What a plugin uses of the host is listed in its README too
  (a base controller each for Feedback and HereGeocoding), and stays in one place. Host wiring stays in `config/plugins.php`,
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
  - **Raw SQL leaves the behaviours behind, and so do `updateAll()` and `deleteAll()`** — Translate,
    WhoDidIt, Timestamp and the audit trail all hang off the ORM save path, so the change is
    invisible in Change History. What somebody may look for there is saved row by row
    (`saveManyOrFail()`, `deleteManyOrFail()`). Where skipping it is right, a comment just above
    says why and names Change History: `BulkWritesSayWhyTest` fails without one.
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
- **Two kinds of datetime.** The columns named in `App\Model\InstantColumns` (`created`, `modified`,
  `sent_at`…) are instants, stored in UTC. **Every other datetime is club time, the older `*_at`
  columns included** (`fulfilled_at`, `published_at`, `cancelled_at`, `last_login`…): the name does not
  say which it is, the list does. A meet's `start_datetime` reads 09:00 because someone typed nine in the
  morning. Conversion is **per column**; a global `setDatabaseTimezone('UTC')` is the obvious fix and
  would move every meet in the club's history. A new column that records a moment is UTC: add its name to
  the list in the same commit. The day an instant falls on is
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
