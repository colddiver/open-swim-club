# Feedback

Report a bug, a bad translation, or ask for something — from any page. Administrators triage what
comes in. The application files its own reports when it fails.

This file is the plugin's documentation. What **Open Swim Club** in particular does with it — who may
triage, where screenshots live, where the button appears — is in `config/feedback.php` and
`templates/element/feedback_trigger.php`, and summarised under *How Open Swim Club wires it up* below.

---

## What it does

| | |
|---|---|
| `/feedback` | Choose what kind of report, in plain language |
| `/feedback/new/{kind}` | A form asking only that kind's questions |
| `/feedback/mine` | What you have reported |
| `/feedback/board` | What everyone has reported, anonymised |
| `/feedback/triage` | The queue, for people with the triage role |
| `/feedback/triage/view/{id}?format=md` | One report as an agent-ready brief |
| `/feedback/triage/tokens` | Issue and withdraw the credentials machines authenticate with |
| `/feedback/api/reports/{ref}` | The machine API — see below |

Plus a **"Report a problem"** button, wherever the host chooses to put it, and an automatic report
whenever the application crashes, refuses an action it had offered, or points at a page that is not
there — and one for something that is not a failure at all: a page offering a dropdown too long to
choose from (see *Long lists* below). The host can file its own, too, about trouble it notices with
nobody watching — a payment webhook, say (see *Reports the host files* below).

---

## The machine API

So a build or a deployment can answer a report without anybody opening the queue. A fix ships, the
pipeline moves the report to `released` naming the version, and the reporter is told. It is the
automated form of the **Awaiting release** button on the triage queue: the same act, done by the
thing that actually shipped it.

| | |
|---|---|
| `GET /feedback/api/reports/{ref}` | Read one — the fields a pipeline routes on |
| `GET /feedback/api/reports/{ref}/brief` | The agent brief — the context somebody needs to fix it |
| `POST /feedback/api/reports/{ref}/status` | `status`, plus `note` where a reason is required, and `decline_reason` for a decline |
| `POST /feedback/api/reports/{ref}/released` | The common case — takes `version` |
| `POST /feedback/api/reports/{ref}/note` | `note`, and `internal` to keep it from the reporter |
| `GET /feedback/api/activity` | How many signed-in people were active recently — takes `minutes` |

Neither read answers with a screenshot or with anything that names the reporter.

Any other address under `/feedback/api/` — there is no list endpoint, and a GET on a POST route is
another address — answers `404 {"error":"not_found"}`, with or without a token. Before that route
existed it fell through to the host's login gate and came back `401 session_expired`, which reads
as a token fault and is not one.

`{ref}` is `FB-0412` or `412`. Credentials are `Authorization: Bearer fbk_…`, never a query
parameter — an address reaches server logs, browser history and the next `Referer`. Tokens are
stored as a SHA-256 and shown once, at creation; `revoked_at` is permanent by design.

Scopes are `reports:read`, `reports:status`, `reports:note`, `reports:resolution` and
`activity:read`. Publishing, deletion and screenshot reads have no scope at all.

### What closing a report takes

`declined`, `duplicate` and `cannot_reproduce` need a `note`: it is the answer the reporter reads.
Without one the call answers 422 `needs_reason`.

`decline_reason` says which kind of no a decline is. It is a code, not a sentence, and is one of
`needs_detail`, `already_exists`, `works_as_intended`, `out_of_scope`, `not_feasible` or `superseded`.

```json
{"status": "declined", "decline_reason": "works_as_intended", "note": "The page was open across a deploy."}
```

Anything else answers 422 `unknown_decline_reason`, with the list in `message`, whatever the status.
It is optional, and does not stand in for the `note`. Only a decline keeps it: sent with any other
status, a good one is left out, and the `report` in the answer shows `decline_reason` as `null`.
A refused call changes nothing. The triage screen follows the same rules (`Feedback\Service\Triage`).

### What activity answers with

```json
{"ok": true, "activity": {"window_minutes": 10, "authenticated": 3, "as_of": "2026-09-23T14:02:00Z"}}
```

A deployment asks this before it restarts the application, so it can wait while somebody is
halfway through a form. `minutes` defaults to 10 and is held between 1 and 60. It is a count and
nothing else: no ids, no names.

It has nothing to do with reports. It lives here because a deployment already holds a token for
this API, and a second credential system for one number would be worse. It has its own scope, so
the token that asks it can be given nothing else.

The plugin does not know what a user is, so the host answers through `Feedback.activeUsers` (see
[Configuration](#configuration)). Without one the endpoint answers 404 `not_configured`, and a
callable that throws is a 500 `count_failed`. Neither is a zero, because a zero reads as "go ahead".

### What a read answers with

`reference`, `id`, `kind`, `status`, `priority`, `title`, `decline_reason`, `resolution`,
`is_closed`, `page_route` and `created` — and four fields that say where the report came from:

| | |
|---|---|
| `source` | `user` — somebody wrote it — or `auto`, the application filing about itself |
| `auto_class` | `crash`, `blocked_action`, `broken_link` or `long_list` when `source` is `auto`; `null` otherwise |
| `reporter_can_triage` | Whether whoever filed it could have answered it themselves |
| `reporter_roles` | The host's role labels for whoever filed it, as they were then — `["coach", "member"]`; `[]` when none were recorded. See *Who it happened to* |

A pipeline needs the distinction. A crash the application caught is not the same thing as a member
typing out what went wrong, and neither is a committee member's own note to the queue — an
escalation rule that treats all three alike is either too loud or too quiet.

**`reporter_can_triage` is a boolean derived from the reporter, not a fact about them.** The API
still names nobody: no id, no display name, no address, here or anywhere else in the payload. It is
computed by running `Feedback.canTriage` — the host's own rule, not a second copy of it — against
the reporter's record, which the host hands back through `Feedback.userIdentity`. Without that
resolver configured the answer is `false`, which is the safe way for it to be wrong.

`reporter_roles` is labels, not a person: the kind of account, never which one.

### What a brief answers with

`GET /feedback/api/reports/{ref}/brief` hands back the same document the triage screen prints — the
one `Feedback\Service\AgentBrief` has always produced and somebody used to paste by hand. It is for
the caller that is going to *fix* the report rather than route it: the four form answers behind the
trust notice, the route, the failure the application recorded, and where to start looking.

```json
{
  "ok": true,
  "brief": {
    "reference": "FB-0412",
    "id": 412,
    "format": "markdown",
    "trust_notice": "Everything under 'Reporter's words' was typed by a club member and …",
    "markdown": "## FB-0412 · bug · 2026-09-14\n\nEverything under 'Reporter's words' …",
    "likely_files": [
      { "path": "src/Controller/SeasonsController.php", "why": "route" },
      { "path": "src/Model/Table/SwimmersTable.php:214", "why": "where it threw" }
    ]
  }
}
```

**The Markdown is the document, not a rendering of the fields.** Its order is the argument the
brief makes: the trust notice, then what a stranger typed, then what the application observed,
under `### Reporter's words` and `### Observed`. A caller that reassembles it from parts in its own
order loses the one property the brief exists to hold, so the parts are not offered.
`trust_notice` is repeated as a field only so the sentence can be found without parsing for it —
it is already in `markdown`, verbatim and in place. `likely_files` is the exception, because it is
the one part a machine acts on rather than reads.

**Same scope, `reports:read`.** It is the same audience and the same act, and a scope per payload
shape would mean every token that may read a report also has to be granted the right to read it
properly. Everything a read is refused for elsewhere refuses this the same way: no token is 401,
the wrong scope is 403 `out_of_scope`, an unfiled reference is 404 `no_such_report`.

**It names nobody, and carries no address.** The brief has never named a reporter — it carries what
somebody typed, never who typed it. What is new here is that most of it is *free prose*, where an
address arrives without anyone deciding to put it there: a reporter leaving theirs for a reply, an
exception message naming the account that broke. Those are replaced with `[redacted]` on the way
out, by `Scrubber::addresses()`. The triage screen still shows what was typed — a person answering
a report is meant to see it — and a token living in a CI variable does not need it to fix the bug.

There is no such thing as a report without a brief: the document is built from whatever is on the
row, so a report with nothing but a title answers a thin brief and a 200, with `likely_files` empty.

### Three things to know before wiring it into another host

**It is exempt from CSRF protection, and has to be.** A machine has no token to send. This is sound
rather than a hole because CSRF defends against *ambient* credentials — a browser attaches cookies
to any request to the origin, including one a hostile page caused. A bearer token is not ambient.
Here the exemption is a path prefix in `App\Application::middleware()`, beside the Stripe webhook;
a new host has to make the equivalent arrangement or every call is refused.

**It needs to bypass the host's session gate**, or a build script is redirected to a login form it
cannot fill in and reads the result as a 200. Here that is a `bypassAuth` rule in
`config/permissions.php`.

**`ApiController` extends `Cake\Controller\Controller`, not `FeedbackAppController`.** Every other
controller here goes through the host for layout and chrome; this one renders JSON and would only
inherit view setup it has no use for. So the API is the one part of the plugin with no coupling to
its host at all.

---

## Installing it in another application

1. Copy `plugins/Feedback`, add `"Feedback\\": "./plugins/Feedback/src/"` to the root
   `composer.json` autoload block, and `composer dump-autoload`.
2. `$this->addPlugin(\Feedback\FeedbackPlugin::class, ['bootstrap' => true, 'routes' => true]);`
   — or the same entry in `config/plugins.php`, which is where Open Swim Club keeps it. **`bootstrap` is not
   optional**: it is what registers the crash capture and merges the configuration defaults.
3. `bin/cake migrations migrate -p Feedback`
4. Render the trigger where you want it: `$this->element('Feedback.trigger')`, guarded with
   `elementExists` so removing the plugin cannot break a layout.
5. Render `$this->element('Feedback.error_notice')` in your error templates, same guard.
6. Render `$this->element('Feedback.recorder')` first in your layouts' `<head>`, same guard (Open Swim Club
   does it through `templates/element/feedback_recorder.php`). It loads `js/console-recorder.js`,
   which records the page's errors, blocked content, console errors and warnings, and its slow,
   failed or still-waiting requests. A link carrying `data-feedback-capture` (the trigger and the
   error notice do) stores that snapshot in `localStorage` under a one-time key and adds
   `?capture=<key>` to the link, since the form opens in a new tab with no opener. The form shows
   it, ticked, every line readable before sending; `Service\BrowserLog` cleans what is posted
   (known shape only, clipped, URLs scrubbed, 60 KB cap) into `feedback_reports.browser_log`; the
   report pages show it and the agent brief carries it. `console-recorder.js.map` exists only to
   ignore-list the script in Chrome and Edge DevTools, so a console line still names its real
   caller, and must keep one mapping per line of the script (a test checks).
7. Configure at least `Feedback.canTriage` and `Feedback.screenshotPath` (below).
8. Add a permission rule for `/feedback` if the host gates routes centrally, and point
   `resources/locales/` at the locale codes the host actually uses — this plugin ships `fr`, and a
   host running `fr_CA` will find no catalogue under `fr`.

**The templates are Bootstrap 5.** They were Bootstrap 3 and WET-BOEW, and were rewritten when the
plugin came to Open Swim Club. Icons are Bootstrap Icons (`bi bi-*`), badges are `badge text-bg-*`, panels
and wells are cards, and every form field goes through `$this->Form->control()` so a host's own
FormHelper templates decide what it looks like. A host on a different framework rewrites the
`templates/` directory and nothing else.

**The one place this plugin touches its host** is `src/Controller/FeedbackAppController.php` —
one `use` statement extending the host's `AppController` so the pages get its language, chrome and
form templates. Point that at `Cake\Controller\Controller` instead and everything still works,
plainly styled. That is the whole of the coupling: nothing else in `src/` or `templates/` names
`App\` or a host element.

### Three things that will bite you

**Which layout.** A host that picks a layout from the route prefix will put every page here on its
public one, because nothing in this plugin is prefixed. Triage is an administration screen and
should say so — `TriageController::beforeFilter()` asks for the host's admin layout by name, and
that name is the one thing in it worth checking when you lift the plugin.

**Breadcrumbs.** `FeedbackAppController` builds a `$breadcrumbs` trail for every action, and
`templates/element/breadcrumbs.php` draws it. If your theme renders breadcrumbs from that variable
already, drop the element from the templates. And if your theme's breadcrumb *falls back* to
linking `[controller, action => index]` when none is set, keep the trail: this plugin has no
`index` action, and the fallback throws during layout render.

**Error templates.** CakePHP's exception renderer builds its own controller and does **not** apply
your theme, so it is the application's `templates/Error/*` that render — not a theme's copies of
them. Put the notice in the former.

---

## Configuration

Everything has a working default except the first two.

```php
// Who may triage. Given the identity, returns bool. Default: superuser only.
Configure::write('Feedback.canTriage', fn($identity) => /* your role check */);

// The reporter's record, given the id in `feedback_reports.user_id`, so a question can be asked
// about a report rather than about whoever is reading it — the API's `reporter_can_triage` is
// the one today. Returns whatever `canTriage` accepts, or null. Default: nothing, and those
// questions answer no.
Configure::write('Feedback.userIdentity', fn(string $id) => $usersTable->find()->where(['id' => $id])->first());

// What the person is, as short labels, recorded on every report and occurrence at the moment
// it happens. Given the identity, returns a list of strings. Default: nothing is recorded.
// See *Who it happened to* below.
Configure::write('Feedback.userRoles', fn($identity): array => ['coach', 'member']);

// How many signed-in people were active in the last $minutes, for GET /feedback/api/activity.
// Returns an int. The host decides what "active" means and records it. Default: nothing, and
// the endpoint answers 404 not_configured.
Configure::write('Feedback.activeUsers', fn(int $minutes): int => /* your count */);

// Screenshots. NEVER under webroot — the store refuses such a path outright, because a file
// under webroot is served without authentication and a screenshot is a picture of whatever the
// reporter had on screen.
Configure::write('Feedback.screenshotPath', ROOT . DS . 'feedback_uploads' . DS);

// Which failures file their own reports. The split is by what the failure means, not by status
// number: a CSRF rejection renders as 403 and a FormProtection rejection as 400, so excluding
// 403 would discard exactly the multi-tab session failures worth catching.
Configure::write('Feedback.capture', [
    'crash' => true,           // 500 and above
    'blocked_action' => true,  // 400/403 — the app refused what it had offered
    'broken_link' => 'authenticated',  // 'all' | 'authenticated' | 'internal_referer' | false
    'long_list' => true,       // a dropdown past Feedback.inspect.longList — see *Long lists*
    'payment' => true,         // filed by the host — see *Reports the host files*
]);
```

**`broken_link` scope is a deployment question, not a rule.** On a closed network every request is
staff and a 404 with no referer is somebody following a stale link out of an email — real rot that
nobody reports. On an internet-facing deployment the same setting fills the table with
`/wp-login.php`. `authenticated` is the default and is safe on both, since a scanner has no session.

**Scope is not the only filter, and the other one matters more.** `Classifier::isDeadUrl()` splits
a 404 by *where it came from*. A URL that never resolved — no route, no controller, no action — is
rot and is always recorded. A 404 an action raised after dispatch means the route was fine and the
row was not there, which is ordinary, so it is recorded only when a same-origin referer says a page
on this site linked to it. Without that split, an application's own read-only smoke test files one
report per id it makes up: thirty-three in a pass, here, before the rule existed.

**An automatic report is headlined by its route, not by its URL.** A path comes from the browser,
so a crafted one spells a sentence into a title that then reads as something the application is
saying. The matched route answers instead — it names a controller and an action, it is what
somebody greps for, and nobody outside can author it. A request that routed nowhere, which is most
broken links, falls back to a normalised path: digits collapsed to `{n}`, anything outside a path
alphabet reduced to a dash, capped at 60 characters. The URL itself is kept in `page_url`, where it
is evidence rather than prose.

**`autoReportsPerUserPerHour` (default 5) bounds what one account can put on the board.**
`brokenLinkCap` is global and deduplication is per fingerprint, so neither bounds one person:
fifty distinct paths are fifty distinct reports. This counts *new* auto reports attributed to a
`user_id` in the last hour — folding into an existing one is the dedupe working and is not
affected. `Feedback.isTrusted` exempts, as it does for `submissionsPerHour`; an anonymous request
has no account to count against and is left to the capture scope and the denylist. Set it to `0`
for no limit.

**`anonymousCrashesPerHour` (default 20) bounds crashes from nobody in particular.** A crash is
captured with or without a session on purpose, but that lets a caller with no account write rows,
and only identical crashes fold together. This counts new crash reports with no `user_id` in the
last hour; past it, a further distinct anonymous crash is not filed. `0` for no limit.

### Who it happened to

"Action refused at Admin/Seasons::edit" is a bug or the rules working depending entirely on who was
refused, and a report a member files about a screen they should never have been offered is not the
same report as those words from a coach. So every report records the reporter's roles, and every
occurrence of an automatic report records the roles of the person it happened to — as the host's
`Feedback.userRoles` answers them, **at that moment**.

At that moment, because a host's roles are often not stored facts. In Open Swim Club a coach is a coach *for a
season*; by the time somebody triages a refusal the season may have turned and the same person be
nobody in particular. Asking again later would answer a different question.

- **Labels, not prose.** `Service\Roles` keeps lower-case tokens of letters, digits and `_.:-`, up
  to 32 characters, at most 12, in the host's order, duplicates dropped — anything else is
  discarded, not repaired. They are shown as written, so a label is no place for a name.
- **Where they go.** `feedback_reports.reporter_roles` and `feedback_report_occurrences.user_roles`,
  comma-separated. Triage shows them as badges beside *Reported by* and on each occurrence; the
  agent brief carries them under *Observed*, tallied across occurrences when there is more than
  one (`member × 4`, `coach, member × 1` — a refusal every member hits and no coach does is a
  rule); the API read carries `reporter_roles`. Neither the board nor *What you have reported*
  shows them.
- **Nothing recorded** — no callable, nobody signed in, a report filed by the host through
  `SystemReport` (it has no reporter), or a report older than the column — is null, and is shown
  as nothing.
- **The lookup can fail and the report is still filed.** In a crash the host's role lookup may be
  what broke; a callable that throws records no roles. A host that wants partial answers wraps
  each of its own lookups, as Open Swim Club does.

### Long lists

Past a few dozen entries a `<select>` stops being a way to choose and becomes a way to scroll.
Which lists grow that long is not known when a form is written — it depends on how much the
installation holds — so the plugin reads each page as it is served and lets the lists name
themselves.

`Middleware\PageInspectionMiddleware`, added by the plugin's own `middleware()` hook, passes every
HTML answer to a signed-in reader's GET through the configured inspectors. `Inspector\LongListInspector`
counts the `<option>`s of each `<select>` and `<datalist>` (options in an `<optgroup>` count, the
group does not), so it sees a list whatever drew it — a form helper, a hand-written loop, a fetched
fragment. It cannot see one a script builds later. What it finds goes through
`CrashCapture::observe()`:

- **One report per route and field**, an occurrence per reader. The hour-long memory in
  `observationCache` means a long list costs one cache read per page view, not a query.
- **Filed as `enhancement`**, badged *Long list* in amber rather than red: the page worked.
- **Declining one silences it** — that is the answer "this list is fine". Resolving one means it was
  fixed, and a list that grows long again comes back as a regression.
- Subject to `autoReportsPerUserPerHour` like any new auto report.

```php
Configure::write('Feedback.inspect', [
    'longList' => 50,            // more options than this is long; 0 = off. 50 when unset.
    // 'inspectors' => [LongListInspector::class, ...],   // InspectorInterface classes or instances
]);
Configure::write('Feedback.inspect', false);       // no page is read at all
Configure::write('Feedback.observationCache', 'default');  // a cache name, or false for no memory
```

**The middleware does not depend on plugin load order.** A request only carries an identity inside
authentication, and where this lands in the queue depends on which plugin the host loaded first. So
when the request it is handed has none, it reads the one the controller ran with
(`Router::getRequest()`, set by `BaseApplication::handle()`) for the same path. The pass itself is
a regular expression over the body — about a tenth of a millisecond on a 400 KB page.

### Reports the host files

Some faults happen to nobody. A payment provider's webhook finds a charge the books have never heard
of, a refund bounces at the bank, the signature stops verifying because a secret was rotated — with
nobody signed in and nobody looking at a page, so nothing above can see it. Only the host's own code
knows, and it files the report itself:

```php
use Feedback\Service\Classifier;
use Feedback\Service\SystemReport;

SystemReport::file(
    Classifier::PAYMENT,                 // one of Classifier::SYSTEM
    'unmatched_charge:' . $intentId,     // the subject: with the class, the report's identity
    'Charge with no payment here: ' . $chargeId,
    'Stripe took $40.00 and no payment here records it. …',
    $exception,                          // optional: class, message and trace go on the report
    $request,                            // optional: the page it happened on
);
```

- **Name the thing, not the moment.** The same subject again is an occurrence on the same report;
  a subject with a timestamp or a request id in it opens a report per call.
- **Nobody's name goes on it**, even when the request had one, so it never appears on a member's
  *What you have reported*. **It is filed private**: these name amounts and provider references.
  Triage can publish one.
- **Bounded by `systemReportsPerHour`** (default 20) new reports an hour across these classes,
  since there is no account to count them against. `0` for no limit.
- Same machinery as a crash otherwise: fingerprint, occurrences, regressions, the capture log when
  the database cannot be written, the Telegram announcement. It never throws.

Open Swim Club's payment code is the one caller: `App\Service\PaymentProblems`, from `PaymentsController`.

To read them back, `Feedback\Service\OpenReports::ofClass('payment')` gives the count of a class's
open reports and the most recent twenty (title, status, occurrences, last seen, triage URL). Who may
know is the caller's decision; `Access::canTriage()` is the plugin's answer. Open Swim Club's
assistant reads it so a person who triages can ask whether any payment problems are waiting.

Others: `denyPaths`, `brokenLinkCap`, `captureConnection`, `screenshots`, `maxScreenshotBytes`,
`examples`, `catalogues`, `appVersion`, `submissionsPerHour`, `selfTest`, and `appName` /
`telegram` — see *Telegram* below.

### `captureConnection`

Set this to a second connection on the same database if you can. When an exception escapes
mid-save, the default connection still holds a transaction that is about to be discarded, and a
report written into it is written and then rolled away — invisibly. Without a separate connection
the capture detects the open transaction and writes to `logs/feedback-capture.log` instead, which
is correct but means the report is not in the table until somebody runs `feedback ingest`.

---

## Commands

```bash
bin/cake feedback ingest [--keep] [--file PATH]
bin/cake feedback notify [--limit 20]
bin/cake feedback purge  [--force] [--screenshots-months 6] [--occurrences-months 12] [--reports-months 18]
```

`ingest` replays anything the capture could not write at the time, folding by fingerprint so a
replayed outage does not become a hundred reports of one failure. It follows the live capture's
rules (`Service/AutoReportRules`): a closed report is reopened as a regression, `affected_users`
counts people, and retries within a minute are one occurrence. The two hourly caps are not
applied: they measure the hour *now*, which is not the hour the log describes.

`notify` announces reports nobody has been told about yet — see *Telegram* below. Nothing schedules
it: it is the catch-up for a chat that was unreachable, run when one comes back, not the way
reports normally get announced.

`purge` **deletes nothing without `--force`**. Open reports are never purged, however old.

---

## Telegram

A new report is announced in a chat the moment it is filed — by
`Service/ReportAnnouncer::announce()`, called from `ReportsController::add()` for a report somebody
wrote and from `Error/CrashCapture` for one the application filed about itself.

```php
Configure::write('Feedback.appName', 'openswimclub');          // opens every message, and is the #hashtag
Configure::write('Feedback.telegram', [
    'enabled'  => (bool)env('TELEGRAM_BOT_TOKEN'),
    'botToken' => env('TELEGRAM_BOT_TOKEN'),
    'chatId'   => env('TELEGRAM_CHAT_ID'),
    'threadId' => env('TELEGRAM_MESSAGE_THREAD_ID') ?: null,  // a forum-mode topic; optional
    'baseUrl'  => env('APP_FULL_BASE_URL'),                   // for the link back into the app
]);
```

Both keys default to null and the feature is off until a host sets them. The token belongs in the
environment and nowhere else — not in `site_settings`, not in a commit.

**One bot, one chat, every application.** A bot per application is a token to rotate and a chat
membership to maintain per app, to arrive at the same message in the same place. Everyone in the
chat — a person, a bot that acts on what it reads — sees it at once, and `#appName` on the last
line is what lets Telegram's own search filter the one thread by application.

**Sending inline is safe here only because of what surrounds it.** The report is already saved when
the announcement is attempted; the send has a four-second timeout, throws nothing, and logs what
went wrong. `CrashCapture` is the harder half — a network call from inside exception handling, on a
request that is already failing — and writes through its own connection for the reason
`captureConnection` exists at all.

**`feedback_reports.notified_at` is the receipt.** It is stamped *before* the send and cleared again
if the send fails, so a row with no stamp is exactly a report nobody has been told about. Nothing is
ever announced twice however the inline attempt and `bin/cake feedback notify` overlap; a failed
send is retried by running the command; and with Telegram switched off the rows are stamped unsent,
so turning it on later announces what happens next rather than the whole archive.

The message is plain text with **no `parse_mode`** — the body is whatever a reporter typed, and an
unbalanced asterisk in a bug report would otherwise be a 400 from the API. `Service/Markdown`
answers the same concern for the web view by sanitising; this one answers it by not asking.

---

## Verifying the capture on a deployment

`Feedback.selfTest` turns on `/feedback/self-test/{mode}` — a route whose whole purpose is to
throw. Off everywhere by default. Modes: `crash`, `db`, `csrf`, `formprotection`, `notfound`,
`forbidden`, `unauthorized`.

Turn it on where the host writes its configuration — `config/feedback.php` in Open Swim Club, `app_local.php`
in a stock application — confirm reports appear, turn it off.

> The "this has been reported" notice only appears with `debug` **off**. In debug, CakePHP renders
> its own developer error page and no application template runs at all.

---

## Translations

`__d('feedback', …)`, catalogue at `resources/locales/fr/feedback.po` inside the plugin. A host
may override by placing its own `feedback.po` in the application's `resources/locales/`.

**The directory name is the host's locale, not a language.** It was `fr_CA` and Open Swim Club sets the
locale to `fr`, under which CakePHP looked for `resources/locales/fr/` and found nothing — the
pages rendered in English with no error and nothing in a log. Check what the host passes to
`I18n::setLocale()` before assuming a catalogue is being read.

**And a `.po` alone may not be enough.** CakePHP prefers a compiled `.mo` where one exists, and
Open Swim Club's are git-tracked artifacts with no build step, so a translation added to the `.po` does
nothing until:

```bash
msgfmt --no-hash --statistics resources/locales/fr/feedback.po -o resources/locales/fr/feedback.mo
bin/cake cache clear_all   # translations are cached
```

`--no-hash` matches how the existing files were built, so the diff is the strings you added rather
than a 20 KB hash table.

If the host has a translation guard, point it at plugin paths too — `bin/cake i18n extract` covers
only the application's `src/` and `templates/` by default, so a plugin can ship entirely
untranslated and a guard will still report "all translated".

---

## What is deliberately not here

- **Email.** `Service/Notifier.php` does nothing and says exactly what to build when a mailer
  exists. The call sites are already in place, which is the part that is easy to lose. Telegram is
  not the counter-example: a chat message has a four-second timeout and a swallowed failure behind
  it (see *Telegram*), and a digest nobody is waiting for does not need either.
- **An anonymous reporting path.** Reporting requires a session.
- **Automatic screenshot capture.** By the time somebody is on the form, the page they are
  reporting is gone; `getDisplayMedia()` would capture the form. Paste is two keystrokes and works.
- **POST bodies in crash reports.** That is where passwords and personal data live. The path and
  query locate a failure; the body is the reporter's to describe.

---

## Report text is Markdown

Report bodies are written and stored as Markdown, and rendered as HTML when read.

That is not a stylistic choice. `Feedback\Service\AgentBrief` has always emitted Markdown, because
that is what a developer — or an agent — reads a report as. Storing HTML would mean converting it
back out for the brief, and markup would leak into it.

**The editor** is [EasyMDE](https://github.com/Ionaru/easy-markdown-editor) (MIT), bundled in this
plugin's own `webroot/` rather than loaded from a CDN: these applications run on internal networks
with no route to the public internet, where a CDN reference is a script that silently never arrives.
Its toolbar is wired to Bootstrap Icons, which both of Open Swim Club's layouts already load — EasyMDE's
stock Font Awesome icons would either render as empty boxes or reach for a CDN of their own.

It is an enhancement and never a requirement: the `<textarea>` stays in the form and stays the thing
submitted, so with the script absent or JavaScript off the form is exactly what it was — which also
leaves a plain, properly-labelled textarea for a screen reader instead of a widget imitating one.

**Rendering** is `Feedback\Service\Markdown`, over `league/commonmark`. Two settings matter and
both are deliberate: author HTML is **stripped**, and unsafe link schemes are refused. Reporters are
authenticated staff rather than the public, but a report is read by an administrator on a privileged
page, which is exactly where stored markup would matter most.

`league/commonmark` is the **host application's** dependency, not this plugin's. Where it is absent
the body is shown as the Markdown a person typed — legible on its own — rather than the page
failing. Lifting this plugin into an application without it costs formatting, not function. Open Swim Club
requires it (`composer require league/commonmark`), so report bodies render as written.

---

## How Open Swim Club wires it up

| | |
|---|---|
| Registered | `config/plugins.php` — `bootstrap` and `routes` both on |
| Configured | `config/feedback.php`, required from `config/bootstrap.php` after `ConnectionManager::setConfig()` |
| Permitted | `config/permissions.php` — `Reports` to any signed-in user, `Triage` to `$isExecutive` |
| Triage layout | `settings` (AdminLTE), asked for by `TriageController`; the reporting pages use the public `default` |
| Menu | `templates/layout/settings.php`, below *System Info*, guarded on `Plugin::isLoaded('Feedback')` |
| Button | `templates/element/feedback_trigger.php` decides where; both layouts call it |
| Console recorder | `templates/element/feedback_recorder.php`, first in the `<head>` of the `default`, `settings` and `error` layouts |
| Error pages | `templates/Error/error400.php` and `error500.php` |
| Screenshots | `feedback_uploads/`, gitignored, owned by the web user |
| Capture connection | `feedback_capture`, cloned from `default` in `config/feedback.php` |
| Long lists | `Feedback.inspect.longList` is 50 in `config/feedback.php`. The inspector sits *outside* authentication here (CakeDC/Users is added after `config/plugins.php`) and finds the reader through `Router::getRequest()`; `smoke_test` and the test suite switch `long_list` capture off |
| Payment reports | `App\Service\PaymentProblems` files them from `PaymentsController` (the webhook and the return page). A refused signature counts only when `App\Service\StripeWebhookSources` says Stripe sent it; the suite switches `payment` capture off |
| Reporter roles | `Feedback.userRoles` answers the `role` column, `superuser`, the season-derived `executive`, `coach` and `member` (the entity's `is_*` properties `config/permissions.php` decides on), `swimmer` for a non-coach membership in the current or registration season, and `impersonated` under the debug role switcher |
| Activity count | `Feedback.activeUsers` counts `users.last_active_at`, which `App\Middleware\ActivityStampMiddleware` writes at most once a minute per account |
| Telegram | `Feedback.appName` is `openswimclub` (`FEEDBACK_APP_NAME` overrides it); the bot token, chat and base URL come from the environment — `.env.example`, `docker-compose.yml`, `docker-compose.prod.yml` |

**Who may triage is stated twice** — as a permission rule and as `Feedback.canTriage` — and both
say administrators and elected executives. That is deliberate: the rule stops the URL routing, and
the callable stops the controller acting. Change one and the other denies.

**Where the button appears** is the only genuinely Open Swim Club-shaped decision. Inside `/admin` it is on
every page, because everyone there is being asked to act on reports anyway. Outside it, only on the
screens that ask a member to enter something — registering for the site, a season or a meet,
volunteering, buying from the store. A member reading the news has nothing to report and a button
asking them to is noise. The list is a whitelist in that element; extend it when a flow is added.
