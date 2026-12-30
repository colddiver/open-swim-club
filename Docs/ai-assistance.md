# AI assistance — specification

**Status:** draft, 2026-12-13. Phase 1 (1a, 1b, 1c), 2a, 2b (the check before sending and the follow-up of what was sent), 3 (the meet document in the wizard) and 4 (season setup) are built, and 5 (the writing aids, §8); §10 is the build order.

Open Swim Club works without AI and must go on doing so. When an administrator connects a model, it
takes on the slow parts of running a club in two languages: translating, reading a meet package,
setting up a season, and drafting the texts that go to members. **The model proposes; a person
reviews, edits and saves.** Nothing a model produces reaches a record, a member or the public site
without someone pressing the ordinary Save, Create or Send button.

---

## 1. Principles

1. **Off by default.** A new installation calls nothing. Connecting a model is a deliberate act by an
   administrator on the settings screen.
2. **One gateway.** Every feature goes through `App\Service\Ai\AiClient`. It picks the connection for
   the task, checks what may be sent, caps the input, calls the provider, runs the feature's checks
   on the answer, records the run, and turns any failure into one `AiUnavailableException` that the
   page shows calmly. No vendor is named outside `src/Service/Ai/Provider/`.
3. **Two provider types.** *Anthropic* (its own Messages API) and *OpenAI-compatible* (Chat
   Completions), which covers OpenAI, Azure OpenAI's compatible endpoint, OpenRouter, and local or
   self-hosted servers. Nothing else to maintain.
4. **Proposals, not writes.** An answer fills a form, a wizard step or a review list. It is saved by
   the code path the screen already uses, so validation, the Translate behaviour, WhoDidIt,
   timestamps and the audit trail all apply. No feature has a "save what the model said" path.
5. **The wizards are the drafts.** The season and meet wizards already hold their state in the
   session, validate it step by step and write only on *Create*. A model that fills a wizard
   produces exactly what a person could have typed, reviewed the same way. No new draft store is
   needed for setup work.
6. **Code checks what a model cannot be trusted to keep.** Placeholders (`{0}`), tokens
   (`{{membership.payment_url}}`), HTML structure, lengths, dates inside the season, and quotes that
   must exist in the source document. An answer that fails a check is refused, not shown.
7. **Identity is decided by code.** Which place, which event definition, which practice group, which
   member: these are answered by the application's existing lookups and matchers. The model finds
   the phrase; it never chooses the record. It never sees or returns a database id.
8. **Members' personal data stays home** (§3). Most features need none. Swimmers are mostly minors.
9. **Every call is recorded** in `ai_runs`: who, what for, which record, model, tokens, time,
   outcome. Failures too.
10. **What a model returns is data, never instructions.** A meet package written by a stranger can
    at worst spoil a proposal that a person then reads and declines.

---

## 2. The provider layer

Ported from lo-cms, whose author relicenses that code here under GPL-2.0-or-later, and adapted to this
codebase's conventions: settings in `site_settings`, secrets through `EncryptedSetting`, services
under `src/Service/`.

```
src/Service/Ai/
    AiClient.php            the gateway (principle 2): run() for one-shot tasks, chat() for §9
    AiRequest.php           task, category, system, prompt, optional JSON schema, record concerned
    AiResponse.php          text or decoded JSON, tokens, model, run id
    AiSettings.php          connections and categories, read from site_settings
    Connection.php          type, endpoint, key, default model
    Guards.php              the reusable checks (placeholders, tokens, HTML skeleton, quotes)
    AiUnavailableException.php, AiRefusedException.php
    Provider/
        ProviderInterface.php
        AnthropicProvider.php
        OpenAiCompatibleProvider.php
        FixtureProvider.php replays recorded answers: tests, demos, no network
    Task/                   one class per feature: builds the prompt, declares its schema and checks
```

### 2.1 Connections and categories

- **Connections:** up to three, each with a type, an endpoint (blank for Anthropic's default), a key
  and a default model. They exist so tasks can use different models: a cheap fast one for
  translation, a stronger one for reading a meet package, a local one where content must stay
  in-house.
- **Categories:** `translation`, `extraction` (reading documents), `drafting` (writing aids),
  `assistant` (§9). Each points at one connection or is off, may override the model, and has its own
  timeout, input cap and output cap.
- **Structured answers.** Tasks that fill fields ask for JSON against a schema: Anthropic through
  structured output (`output_config.format`, a JSON schema; current models refuse a forced tool
  choice, the older way), OpenAI-compatible through `response_format` with a JSON schema, sent again
  as "JSON only" with the schema in the instructions where an endpoint refuses it. The schema is
  validated in PHP either way.

### 2.2 Settings

A new **AI assistance** screen in the admin menu (`/admin/ai`), superuser only, with the run log
beside it.

| `site_settings` key | Content |
|---|---|
| `ai_connection_{1..3}_type` | `anthropic`, `openai`, or empty |
| `ai_connection_{1..3}_endpoint` | Base URL; empty means the vendor's default |
| `ai_connection_{1..3}_model` | Default model |
| `ai_connection_{1..3}_key` | API key. **Encrypted**: added to `SettingsController::ENCRYPTED_SETTING_KEYS`; blank on save keeps the stored value; never shown back |
| `ai_enabled` | The main switch. `0` turns every AI feature off; absent (settings saved before it existed) is on |
| `ai_category_{name}` | JSON: `enabled` (the task's switch; absent is on), connection number, model override, timeout, input and output caps |
| `ai_send_member_data` | Off by default. See §3 |

**Switches.** A superuser turns AI off for everyone with the main switch, or one kind of task with
its own. Off keeps the connection, model and limits, so on restores them. `AiSettings::isEnabled()`
is the single answer (main switch, task switch, a working connection), and `AiClient::run()` asks it,
so a task switched off fails as *unavailable* exactly as one with no connection: its button, the
help passages that `require` it and the assistant's panel all go with it.

There is no environment fallback: like the Stripe and SMTP credentials, the keys are entered on the
screen. Deployment files therefore do not change. A **Test** button per connection sends a
one-line request and reports the model that answered, as *Test email* and the Stripe probe do.

### 2.3 Who may use it

- Settings: superusers.
- Translation and writing aids: whoever can open the form they sit on (admins, and coaches for
  workouts). The endpoint checks the same `permissions.php` rule as the screen it serves.
- Meet and season setup: the roles that may run those wizards.
- The assistant (§9): superusers, coaches and executives only (`$mayUseAssistant`,
  `Assistant::mayUse()`).
- Calls per user are throttled with the existing `RequestThrottle`, so a stuck button or a script
  cannot loop.
- **Spending is capped at the provider, not here.** Budgets and spending limits are set on the API
  key in the provider's console, where they hold whatever calls it. Open Swim Club keeps no budget
  of its own; `ai_runs` shows what was used, by task and by user, and the `ai-assistance` help
  topic tells the administrator to set a limit on the key.

---

## 3. What may be sent

| Category | Sent | Never sent |
|---|---|---|
| `translation` | The fields being translated, the glossary | Anything else on the record |
| `extraction` | The uploaded document's text (or, for a scanned meet package, its page images), or a campaign's subject and bodies (§5); the club's catalogues by *name* (courses, strokes, age groups, fee types, event types, place names) | Members, recipients, registrations, payments |
| `drafting` | The author's notes, the record's own text, token names | Recipient lists, member names |
| `assistant` | Aggregates and records the tools return (§9) | Member data unless `ai_send_member_data` is on |

`ai_send_member_data` exists for the assistant only. Turning it on shows what it means: member names,
ages and registrations of children leave the server for the configured provider. It stays off
unless a club decides otherwise, under whatever privacy law applies to it (in Quebec, Law 25's rules
on communicating personal information outside the province). A connection to a self-hosted model is
the way to have both.

The prompt of each task is assembled by code from named fields, so "what is sent" is a property of
the task class, testable, and not of whatever happens to be on the page.

---

## 4. Translation (phase 1)

The app is bilingual throughout: 53 tables keep their texts in `content_translations`, the interface
has some 7,000 strings in `resources/locales/fr/default.po`, and there are 37 help topics in both
languages. Translation goes between any two of them: a field is translated from a language in
which it has text, the one the person is using the site in first, then the first configured locale.

### 4.1 Translate a record

`templates/element/translation-row.php` renders every translated field on 87 forms. It gains:

- **A form-level button**, rendered once per form ahead of the first translation row: *Translate
  empty fields*. Each empty field whose row has text in another language is translated from it
  (the person's interface language first, then the reference language), one request to
  `/admin/ai-translations/fill` per language pair, and the empty fields are filled. It never
  overwrites text already there. *(As first built it went from the reference language only, so a
  French writer had to type the English first; December 2026.)*
- **A per-field button** beside every label, which translates that field from the other language
  even when it has text, after a confirmation.
- Filled fields carry a visible *Machine translation: review before saving* marker until edited,
  and the form shows one notice above Save while any remain: *Some fields were translated by AI.
  Read them before you save.* Saving is the form's own Save.
- **The review happens before saving, and only then.** Once saved, a machine translation is an
  ordinary translation: no status is kept on it and nothing flags it later. The person who saved it
  is the one who reviewed it, and the help (`translating-with-ai`) says so plainly.

Field types are taken from the element's `type` (`text`, `textarea`, `rich`, `url`). URLs are not
translated. `rich` fields are HTML: the answer is run through `HtmlSanitizer` like anything typed,
and refused if its tag skeleton differs from the source's.

**Checks on every answer:** the same `{0}`-style placeholders and `{{tokens}}` as the source, the same
tag skeleton for HTML, the field's `maxlength`, and no answer that is just the source back (for a
source of four words or more: a name or a code rightly comes back unchanged).

### 4.2 Keep translations in step

On page load the form remembers every field's value. When one is edited and the same field in
another language is not empty, that field offers *Update French to match this change* (or English,
when the French was edited): it sends the old and new text and the current translation, and the
model changes only what the edit changed, so deliberate wording survives. With no translation yet,
this falls back to §4.1.

### 4.3 Glossary

`ai_glossary_terms` (translated `term` through the Translate behaviour, plus `notes`): the club's
terminology ("meet" → « compétition », "heat sheet", "practice group", the governing body's name in
each language). The terms that occur in a request are sent with it. The reference data ships a
starter set. It is edited under *Site › Translation glossary* by everyone who can use the
translate buttons (admins and executives), not only superusers: a club's terminology is club
knowledge, not configuration. The entry appears once translation is connected; superusers also
reach it from *Settings › AI*.

### 4.4 Interface strings and help topics (development tools)

These run on a developer's machine, not in the app, and their output is reviewed in a diff.

- **`bin/cake ai_translate_catalogue fr`** takes the msgids `i18n_gaps fr` reports missing, drafts
  them in batches and appends them to `fr/default.po` marked `#, fuzzy`. `msgfmt` leaves fuzzy
  entries out of the `.mo`, so nothing ships unreviewed, and **`i18n_gaps` counts a fuzzy entry as a
  gap**: the gate fails until a person reviews the entry and clears the flag. Plugin domains are
  handled with their own catalogues, as `i18n_gaps` already does.
  *As built:* each batch is appended as soon as it comes back, so an interrupted run keeps what it
  drafted, and each string is checked on its own (placeholders, tokens, links, HTML, both plural
  forms): one that fails is listed and left out rather than refusing its batch. Each request
  carries up to fifteen reviewed entries that share words with the batch, so the drafts use the
  catalogue's own vocabulary. `--domain`, `--batch`, `--limit` and `--dry-run` narrow a run.
- **`bin/cake ai_translate_help <topic>`** drafts `resources/help/<topic>/fr.md` from `en.md`,
  keeping Markdown structure and figure references. It refuses to overwrite an existing file
  without `--force`.
  *As built:* a draft is refused unless it keeps the same headings at the same levels, link and
  figure targets, code blocks, number of inline code spans, list items, table rows,
  `<!-- requires -->` markers, tokens and placeholders. Inline code is counted rather than
  compared because an example in it may rightly be localized (`65,3`). Run over the 39
  human-translated topics, these checks pass 38; the other changes a token on purpose.

---

## 5. Email campaigns and the club calendar (phase 2)

### 5.1 The problem

Executives announce club events by email campaign without creating the event. The email goes out,
people come, and the club's own records never hear of it:

- it is not on the public events page or the season's calendar;
- there is no event page to send people to, so no RSVP (`ClubEventsController::participate()`) and
  no ride sharing;
- the next newsletter's `{{period.events}}` leaves it out, because that token reads `club_events`;
- the season manager's events tab, committee objectives and attendance history are incomplete.

A made-up example of the kind of campaign that goes out today, sent the day before the event (a
French version follows the English in the same email):

> Hi swimmers! Just a friendly reminder that our annual holiday gathering is **tomorrow**! We hope to
> see you there to celebrate together before we wrap up our fall season next week.
> 📅 Sunday, December 13 · 📍 Riverside Park Lodge · 🕑 2:00 to 5:00 pm
> Light refreshments will be provided. Bring a $15–$20 gift if you'd like to take part in the gift
> exchange. […] Coach Sam has put together some holiday workouts: you'll find them HERE.

The workflow has three parts. The first makes the right order (event first, then email) the easy
one, and needs no AI. The second catches a campaign about an event that is not in the calendar
before it goes out. The third finds the ones that already went out.

### 5.2 Announce from the event (no AI)

The admin view of a club event gets **Email about this event**. It opens the campaign composer with:

- the season's members as recipients, which the sender can change;
- the subject and body in every configured language, filled from the event's name, date, times,
  place, cost and description;
- a link to the event's public page, where members answer whether they are coming.

With AI on, *Improve wording* (§8) can rework the draft. Once the event exists, the email is quicker
to write from it than from a blank page, which is the point.

### 5.3 Check before sending

The composer's **Send** first posts subject and bodies to `/admin/email/campaigns/check-calendar`
(built in phase 2a for the code-only check; phase 2b adds the model's reading to the same answer).
The answer shows as a panel above the Send confirmation.

**One decision per missing event, then send.** When the model finds an activity of kind
`club_event` with nothing matching in the calendar, *Confirm & Send* waits until that activity has a
decision: *Create the event*, *It is this one* (a candidate), or *Dismiss* with a reason. Dismissing
is one click and always available, so nothing can stop an email from going; what cannot happen is
an email about a missing event going out without anyone having looked. Everything else in the panel
(dates found by code, meets, practice changes, extra practices, events already linked) only informs. With AI off or
unavailable there are no such decisions: the code-only check below cannot tell a party from a
deadline, so it never asks for one.

**What the model reads** (`Task\CampaignEventExtraction`, category `extraction`): the subject, the
text of each language's body (HTML stripped, `{{tokens}}` left as names and not expanded, since
what they produce already comes from the database), the date the campaign is being sent, the club's
event types, meets and the current season's dates, all by name. Not the recipients.

**What it returns:** a list of the activities the email announces or reminds about, each with:

| Field | Note |
|---|---|
| `kind` | `club_event`, `meet`, `extra_practice`, `practice_change`, or nothing. A deadline ("register by January 5") or a season ending is not an activity; an added practice is an `extra_practice`, never a club event |
| `name`, `description` | In each language the email is written in |
| `date`, `start`, `end` | "Tomorrow" is resolved against the send date |
| `place` | As written ("Riverside Park Lodge") |
| `cost` | Only a price to attend. A gift to bring is not a cost and goes in the description |
| `event_type` | One of the club's event types, by name |
| `quote` | For each value, the words it came from |

**Code checks:** each quote occurs in the email; the date lies between a week before the send date
and a year after it; a weekday written beside the date agrees with it ("Sunday, December 13" is a
Sunday in the year chosen); the end comes after the start; the English and French versions agree
on date, time and place. A value that fails is dropped, and a disagreement between the languages is
shown as such.

**Matching is done by code** (principle 7). For a `club_event`, the candidates are the club events
on that date; for a `meet`, the meets whose dates cover it; for an `extra_practice`, the practices
already on that date, one at the very times given counting as in the schedule. The model does not decide that a
candidate is the same event; the person does.

**The panel, per activity:**

- **In the calendar:** "Holiday gathering, Sunday December 13, is in the calendar." Offers *Add a
  link to the event page* to each language's body, so members can say they are coming.
- **Candidates on that date:** "Is it one of these?" with the candidates and *None of these*.
- **Missing:** "This email announces an event that is not in the calendar." **Create the event**
  opens the club event form in a modal, filled from the extraction, with the quotes beside the
  fields:
  - name and description in every language (a language the email lacks is filled by §4 and marked
    for review);
  - date, start and end;
  - place, through the place lookup, with *Add place* when nothing matches the text;
  - event type;
  - season, chosen by code as the season containing the date (between seasons, the person picks);
  - cost.

  The person saves it through the same entity fields and validation as
  `Admin/Club/EventsController::add()`, whose save logic moves into a small service both use. The
  link to the new event page is then offered as above.
- **A meet not in the system:** a link to the meet wizard. Meets are not created from an email.
- **Practice changes** ("no practice Monday", "Thursday's practice starts at 7:00 instead of 6:30",
  "the pool is closed December 22 to January 2"): code finds the season's practices on the dates
  named (narrowed to a practice group when the email names one, matched by code), and the panel
  offers, per practice:
  - **Cancel it**, through the season manager's existing cancel action, so it appears in the
    newsletter's practice changes and on the members' schedule;
  - **Change its time** to the times the email gives (each with its quote), through the practice's
    own edit, which marks it as off its regular time.

  Nothing is changed until the person presses one of these, and a practice already cancelled or
  already at those times is shown as such. A change the email describes for which no practice
  exists is reported ("no practice on Monday, December 21 to cancel"). These are offers, not
  decisions Send waits for.
- **Extra practices** ("extra practice Tuesday at CEPS, 6:30 to 8:00"): a practice at those times
  on that day is shown as in the schedule. Otherwise the practices of the day are listed, each with
  *It is this one*, and **Add the practice** opens the practice form in the modal
  (`Admin/Season/PracticesController::add()`), filled with date, times, season, pool and practice
  group, marked as off the regular schedule. Send does not wait for these: an undecided one stays on
  the follow-up list (§5.4). The finding keeps the practice in `season_practice_id`.
- **Dismiss**, with a reason: *not a club event* (*not an extra practice*), *organized by someone
  else*, *I will create it later*. The reason is kept (§5.4).

**The code-only check** runs when AI is off, and alongside it when it is on, since it costs nothing.
Code finds explicit dates in the subject and bodies (month and weekday names in English and French)
from the send date to a year ahead. For a date with no club event or meet, it says: "This email
mentions Sunday, December 13, and nothing is in the calendar that day," with *Create an event on
that date* opening the empty form with the date filled. It cannot read "tomorrow" or tell a
deadline from a party, so it only informs.

Who may do what does not change: executives and admins may both send campaigns and create events.
For a sender who could not create the event, the panel says who can, and the finding goes into the
follow-up list.

*As built (2b, first half):*

- **The model answers per language**, each value with its quote, and code compares the versions.
  Date and times must agree; places are names that are translated, so they are kept per language
  and not compared. The first language's value is used, and a disagreement is shown in red.
- **Findings are written when Send is pressed**, as `proposed` rows of `ai_suggestions` with no
  email log yet (an email with nothing in it gets one `nothing_found` row). The decisions travel
  with the send form, and the log and decisions are attached when the email goes. A check whose
  email is never sent leaves rows with no log, which the follow-up ignores.
- ***Create the event* opens the events screen's own form** (`Admin/Club/Events/add`) in a frame
  inside the panel (`?suggestion=…&embed=1`, layout `embedded`), rather than a copy of it. The
  save logic therefore did not need to move into a service: the frame's form is the events
  screen's own. The quotes are shown in a box above the form rather than beside each field. A
  place is chosen only when a place for club events has the written name in some language;
  otherwise the box says so and the form's own *Add place* is one click away.
- **Practice offers** go through `Service\Season\PracticeChanges`, which the season manager's
  cancel action now uses too; *Change its time* sets the times and marks the practice off its
  regular time, as the practice edit's checkbox does.
- **The throttle** is the translation endpoint's (`RequestThrottle::forAi()`): over it, the
  code-only dates still come back and the panel says the model did not read the email.

### 5.4 Follow-up of what was sent

- **Links.** When the campaign is sent, the events it was matched to or that were created from it
  are linked to its email log (`email_log_club_events`). The event's admin view shows "Announced by
  email on …"; the email log shows the events.
- **Findings are kept** in `ai_suggestions` (§11): what was found, the decision (created, linked,
  dismissed and why), who decided and when.
- **Campaigns already sent.** `bin/cake campaign_event_scan --since=YYYY-MM-DD [--limit=N]`, and a
  button on the email logs screen, run the same check over sent campaigns (`email_logs.body_html_sent`,
  with `sent_at` as the date "tomorrow" is read against) that have no linked event and no decision.
  Each campaign is read once: a decision or "nothing found" is recorded.
- **The list.** What the scan finds appears as **Announced but not in the calendar** in the season
  manager's events tab, and as a setup issue on the admin dashboard (`AdminSetupChecks`), each with
  *Create the event* (the same prefilled form; a past event may be created, for the record) and
  *Dismiss*.

**Cost.** One small call per campaign sent, plus one per campaign scanned, capped by `--limit`.

*As built (2b, second half):*

- The command takes `--days N` (default 30) rather than `--since`, so a nightly cron line needs no
  date arithmetic; `--limit` defaults to 20. Without a model it says so and exits 0, since cron runs
  it everywhere. The button (*Read sent emails*) reads five at a time from the last six months,
  through the AI throttle.
- The list has its own screen, **Email → Announced but not in the calendar**
  (`Admin/Email/AnnouncedEvents`), linked from the Email Log and the menu when reading documents is
  connected. The season manager's events tab shows the entries dated in that season; the setup
  issue counts them all and links to the screen. Both use one element.
- Besides *Create* and *Dismiss*, an entry offers the events already on its day (**It is this
  one**), which links the email to the event; creating the event from an entry links it too.
  *I will create it later* keeps an entry on the list; the other reasons take it off.
- A sent body is split back into its languages by the `<div lang="…">` the composer wraps each in,
  and the subject by its ` | `. Triggered emails (no body stored) and emails already linked to an
  event are not read.
- Only findings of emails that went count: a check whose email was never sent leaves rows with no
  log, and they appear nowhere. `ai_suggestions.kind` (a column, filled from the payload) keeps the
  count one indexed query, since it runs on every admin page.

---

## 6. Meet setup from the meet package (phase 3)

Today `MeetsController::wizardReadPackage()` opens the package (`MeetPackage`), fills step 1 and the
rules from the events file (`MeetDetailsFromFile`), and **stores the meet's document without reading
it**. The document is where most of what the wizard asks for is written: session times, deadlines,
fees, entry limits, age-up date, venue and contacts. Some small meets have only the document.

### 6.1 Reading the document

- **Text first, in PHP.** PDF through `pdftotext -layout` (`poppler-utils` is added to the `base`
  stage's single package list in the `Dockerfile`); `.docx` from its `word/document.xml`. `.doc` and
  `.xls` are not read; the page says so.
- **Scanned PDFs are read as images.** A PDF with no text layer is rendered page by page
  (`pdftoppm`, from the same `poppler-utils`), capped in pages and resolution, and sent to the
  model to transcribe; the transcription then goes through the same extraction as a text PDF.
  Meet packages are public documents, which clubs publish to advertise their meets, so §3 allows
  this. It needs a connection whose model reads images (Anthropic's do; for an OpenAI-compatible
  one, the connection's Test reports whether it does). Without one, the page says the document is a
  scan it cannot read. Quotes are then checked against the transcription, not the original, and the
  wizard says the values were read from a scanned document.
- **One extraction request** (`Task\MeetDocumentExtraction`, category `extraction`) with a JSON
  schema covering:

| Group | Fields | Wizard step |
|---|---|---|
| Meet | name, dates, course, age-up rule and date, entry and change deadlines, manager name and email, sanction or meet fee | 1 |
| Venue | name, address (as written) | 1 (`place_id` by lookup, below) |
| Sessions | number, date, warm-up, start, the event numbers in it | 2 |
| Events (only when there is no events file) | number, gender, age range, distance, stroke, relay or not | 3 |
| Entry limits | per meet, day or session: maximum or minimum events, exclusive events, relay rules | 4 |
| Fees | label, amount, per (event, swimmer, relay, meet) | 7 |
| Notes | qualifying standards, rules that fit no field | Shown, not filled |

- **Every value comes with the sentence it came from** (`quote`). Code checks that each quote occurs
  in the document's text (whitespace-normalised) and drops a value whose quote does not. The wizard
  shows the quote beside the field it filled.

### 6.2 Into the wizard

- **The events file wins.** Where the file and the document both give a value, the file's is used,
  and a disagreement is shown as a warning on that step ("the events file says 25 m, the document
  says 50 m").
- **Records are matched by code.** The venue goes through the same place lookup as the step 1 field
  (and *Add place* when nothing matches). Event rows from the document map to
  `SwimEventDefinitions` by stroke, distance, course and gender; a row that matches nothing is
  listed for the person to choose. Limits map to `meet_rule_groups` rule types (`max_events`,
  `min_events`, `max_combos`, `exclusive`) and are refused if they name events not in the meet.
- **Proposals per step.** The extraction is kept with the wizard state (`MeetWizard.ai`). Each step
  that has proposals shows them in a panel with *Apply* and *Dismiss*. Applied values land in the
  step's ordinary fields, to be reviewed and saved with *Next*. Nothing skips a step.


*As built (3):*

- `MeetDocumentText` reads the text (`pdftotext -layout`, a `.docx`'s `word/document.xml`); a PDF with
  under 200 letters and digits in its text layer is a scan, whose first 8 pages are rendered at
  110 dpi in grey (`pdftoppm`) and sent as images: `AiRequest` gained `images`, which both providers
  send (Anthropic as `image` blocks, OpenAI-compatible as `image_url` parts). The connection's Test
  does not yet report whether a model reads images: a model that cannot answers with an error, and
  the page says the scan needs one that does.
- Two requests in `Task\MeetDocumentExtraction`: `meet_document_transcription` (scans only, text out)
  and `meet_document_extraction` (the schema above). Its fields map to the wizard as specified; the
  age-up date sets the age rule (start date, December 31st, or a specific date). Age groups are
  shown, not kept: step 3 holds one event per stroke, distance and gender in a session, so a second
  age group of the same race is named as left out. A yards course is not mapped (no course says
  yards).
- The page reads the document after either upload (`wizardReadDocument`, AJAX, through the AI
  throttle). The reading is kept as `MeetWizard.ai`, with the document's folder: proposals show only
  while step 1 still holds that document, since the wizard's session outlives an abandoned meet.
- Step 1 is filled on the page with the package's existing fill-or-offer code, the file's values
  first; each filled field shows its quote. Later steps' proposals are computed from the wizard as
  it stands (`MeetDocumentProposals`), so sessions map by day and start, events by session, limits
  by event number. *Add to this step* submits the step's own form with `_wizard_action=ai_apply`, so
  what was typed is kept; rows are added beside existing ones, never replacing them.
- A per-day limit becomes per-session rules when each day has one session (a meet rule at a
  one-day meet); otherwise it is named, not proposed. A per-swimmer fee goes to step 1's base fee;
  per-meet and other fees are named for the person, as step 7 has no type for them.
- The edit wizard reads the document too (`meet_id` with the request: the meet's own document
  counts as the page's, and the reading is kept in `MeetWizardEdit.<id>`), from a *Read the meet
  document with AI* button on step 1. A package read on Entry Files keeps its document with the
  meet, a package that is only a document included, and says where it is read.

---

## 7. Season setup from a description (phase 4)

The season wizard already starts from a template season (`_loadSeasonAsTemplate()`) and holds eight
steps in `SeasonWizard`. Setting up a season is mostly saying how the new one differs from the last.

### 7.1 Describe the changes

A text box on the wizard's start page, beside *Use as template*: "Like last season, starting
September 8; Masters moves to Tuesday and Thursday 6:00; add a summer package at $120."

- **What the model sees:** the wizard state of the template season, rewritten by code into a
  readable document with names in place of ids (practice groups, places, fee types, packages,
  recurring events), and the club's catalogues by name. **Step 6 (executives and coaches) is left
  out entirely.** It is about people and is carried over from the template unchanged.
- **What it returns:** the same document, changed, plus a short list of what it changed and why.
- **Back into the wizard:** code resolves names to ids and refuses a name that does not exist. It
  does not invent a practice group: "the description mentions a group *Junior Elite* the club does
  not have" is shown as a note. The result is run through the wizard's own validation, moved out of
  the controller (today's step checks around `SeasonsController` line 830) into a
  `SeasonWizardValidator` service that both use. A per-step summary of the changes is shown before
  the wizard opens on step 1.

### 7.2 Read a pool schedule

Step 3 (practice schedule) accepts a pasted or uploaded lane-rental schedule (text, PDF, `.docx`):
rows of weekday, start, end, facility, lanes and group become proposed schedule rows, with quotes
checked as in §6.1. Facilities and groups are matched by code.

### 7.3 Closures

Statutory holidays are not a model's job: they come from a holiday calendar in code, per province,
offered as practice cancellations. The model only reads a **closure notice** ("the pool is closed
December 22 to January 2 and the weekend of March 14") into dates, each with its quote. Both appear
as proposed cancellations in the season manager's practices tab, applied with the existing *Cancel
practice* action.

*As built (4):*

- `SeasonWizardValidator` holds the wizard's step checks, moved without change; the wizard and the
  description both run it.
- `SeasonDocument` writes steps 1 to 4 of the wizard as the document the model sees, every row with
  a ref (`fee-0`, `slot-2-0`, `package-1`; a row the model adds takes a `new-` ref), and reads one
  back: names resolved in any locale, case and spacing ignored; an unknown group or fee type left
  out with a note; a practice whose place is unknown kept without one; a kept row starting from its
  wizard row, so fields the document does not carry survive; fees renumbered and every package's
  fee links, coach packages' included, remapped. Coach packages, step 5 (recurring events) and
  step 7 (the store) are not in the document at all and carry over unchanged; the model is told to
  list changes to them under `not_done`. Recurring events were dropped from the document because
  their recurrence rules are the part most easily broken and least often changed.
- The start page's dates stay required and are not read from the description: the template is
  loaded for them first, and the description changes the result (`Task\SeasonDescription`).
  The summary (`/admin/season/seasons/described`) is computed from the wizard before and after,
  not from what the model says it changed, which is shown separately. *Discard the changes* puts
  the template back. A model that fails leaves the template, with a warning.
- Step 3 reads a schedule through `wizardReadSchedule` (AJAX, the AI throttle) with
  `Task\PoolScheduleExtraction`; rows whose quote is missing, whose times are impossible, or that
  repeat are dropped and counted, and one-off bookings come back as notes. The proposals are kept
  as `SeasonWizardSchedule` and shown above the step; *Add* (a slot already there is not added
  twice) and *Replace* submit the step's own form, as the meet wizard's *Add to this step* does.
  The edit wizard does not read schedules.
- `HolidayCalendar` holds the statutory holidays of each province and territory, on their calendar
  dates, not moved to the day observed. The province is the `base_location_state` site setting
  (a code, or the name in English or French); outside Canada there is no calendar. Holidays are
  proposed with AI off too, since no model is involved; only the notice needs one.
- `Task\ClosureNoticeExtraction` reads a notice into whole-day stretches; a stretch running past
  the season is trimmed to it, one outside it dropped. Partial closures are notes.
- `SeasonClosures` proposes, from today on, the dates that still have a practice on. Decisions are
  rows of `ai_suggestions` (task `season_closures`, subject the season, kind `holiday` or `notice`,
  new status `applied`): a holiday gets a row only once decided, a notice's closures when read, so
  a holiday the club practises on is not proposed again.
- `DocumentInput` takes the pasted-or-uploaded text for both readers.

---

## 8. Writing aids (phase 5)

All in category `drafting`. Each fills an editor in **every configured language at once**, from a
few notes typed by the author.

| Where | What it drafts | Checks |
|---|---|---|
| Email campaigns | Subject and body from notes, or improved wording of a draft started from an event (§5.2); tokens only from the token picker's list | Unknown `{{tokens}}` refused; HTML sanitised |
| Email templates | A rewrite of a template's wording | The template's tokens all kept |
| News articles | Title, summary and body | HTML sanitised |
| CMS pages | Text of a page's free HTML content | Never a builder-owned block (`Docs/Widgets.md`): those are rendered from config, and the next save would replace the change |
| Meets | A public announcement from the meet's own data: dates, sessions, fees, deadlines | Only fields of the meet are sent |
| Store products | Product and variant descriptions | |
| Media and product photos | Alt text from the image | Needs a model that reads images; offered only when the connection's test says it does |
| Code editors: widgets, widget templates, theme blocks, site styles, the shell of an email | A change to the code, asked for in words | Below |
| Workouts | A coach's shorthand ("10×100 fr @1:40 desc 1–5"), or a photograph of the board, made into the builder's rows and a description for the swimmers | The rows must add up to the shorthand's own distance and send-offs, counted by code; shorthand it cannot count is refused |

**As built.** One *Draft with AI* panel (`templates/element/ai_draft_panel.php`) serves every
screen: notes in, every language out, the current text improved when the notes are empty. The
screens are declared in `App\Service\Ai\Drafting\Surfaces`; `DraftText` holds every answer to
them. A news article has a title and a message (there is no summary field), and a product variant
has only its colour, so only the product is described. A meet's announcement and a product's
description are told their record's own fields by `RecordFacts`. Tokens a visual editor owns are
never offered.

**Edit with AI.** Executives keep the code editors but what they save is cleaned, and most do not read
code; this box (`templates/element/ai_code_panel.php`, `webroot/js/ai-code.js`, task `edit_code`) lets them
ask in words. The editors are declared in `App\Service\Ai\Drafting\CodeSurfaces`. The SQL console is not
one: what it runs cannot be judged by looking at a page.

- **Sent:** the request, the code in the editor, the site's shared tokens with the first words of what
  each says, and the site's own stylesheet for the styles. All of it is public.
- **Answered:** replacements (`old`, found exactly once, and `new`), not the whole code, so what was not
  asked about cannot change; a summary for somebody who does not read code; and new wording in every
  language, which becomes tokens of the block.
- **Held to** `App\Service\Ai\CodeGuards`, which compares the code before and after: nothing new that runs
  (scripts, handlers, forms), no outside site that the request does not name, nothing left open. No token
  that does not exist; `{{body}}` stays in an email. This holds for superusers too, because the model
  reads wording that any executive can write. What was there before may stay. For anybody else the
  result is cleaned as saving it would (`HtmlSanitizer::cleanCode()`), and the panel says so.
- **Shown** before anything changes: a preview in each language (`BlockEditor::previewHtml()`, the home page
  for the styles, a sandboxed frame for an email) and the difference in the code. *Use this change* stores
  the new wording (`AiDrafts::wording()`: only new tokens, only the block's) and puts the code in the
  editor; the form's own Save stores it.

**Alt text.** Media items and product photos carry a translated `alt_text` (no new column: it is a
row in `content_translations`), which the editor's picker, the storefront and the meet registration
card read before falling back to the name. The connection's *Test* also sends a small picture of a
six-digit number and records, against the connection's type, endpoint and model, whether the
model read it back (`ai_connection_{n}_reads_images`); change the model and it must pass again. The
two alt text surfaces are offered only then. `RecordImages` reads the picture on the server, never
from the page: a raster file inside webroot, re-encoded as a JPEG of at most 1568 px, so nothing but
its pixels is sent.

**Workouts.** The coach's workout page has its own *Build with AI* box
(`templates/element/ai_workout_panel.php`, `CoachingController::workoutDraft()`, task
`draft_workout`), since its answer is a structure and not text: shorthand in, the builder's rows
(`App\Service\Workouts\WorkoutFormat`) and the translated `description` out. The page gained that
description field, which only the admin form had. The totals are counted by
`App\Service\Workouts\ShorthandTotals`, written by hand: distance, and the sum of every send-off
(`@1:40`), through repetitions, brackets, trailing multipliers and indented rounds; a rest is not a
send-off, a breakdown in brackets is not more distance, and anything it cannot count makes it
refuse rather than guess. The structure must match both totals exactly. With a model that reads
images, the photographs of the board attached to the practice are offered as the source instead:
the model transcribes the board into shorthand, the structure is held to that transcription, and
the coach is shown it in the shorthand box to correct and build again. Only the shorthand or the
photograph is sent.

---

## 9. The assistant (phase 6)

A conversation panel in the admin area for questions and for driving the setup flows above in
several turns ("set up the spring season like last spring, but…").

- **Tools, not tables.** The model reads through read-only tools built on the existing services
  (`SeasonFinanceService`, `MeetFinanceService`, `StalledRegistrations`, `PaymentProblems`, the
  season and meet managers' queries). It writes only by filling a wizard draft (§6, §7) or an
  editor (§8), which the person opens and saves. There is no delete, send, refund or publish tool.
- **The user's own rights.** Each tool checks the same rule as the screen it mirrors. The assistant
  can see nothing its user could not open.
- **Member data** follows §3: off unless `ai_send_member_data` is on. With it off, tools return
  counts and aggregates ("12 swimmers registered, 3 unpaid"), not names.
- **Bounded.** Tool calls, model calls and seconds per turn; tokens per conversation. Every limit
  reached is said, never silent.
- Conversations are kept (`ai_conversations`, `ai_messages`) so they can resume and be audited, and
  are deleted 90 days after their last message.

It ships in three steps, each its own pull request, for **superusers, coaches and the club's executives** only
(`$mayUseAssistant` in `config/permissions.php`, `Assistant::mayUse()`). The button is in the admin header and in the club site's top bar, where coaches
work; for someone without the admin panel the conversation pages open in the club site's layout.

**6a: the panel and the help.** A button in the header opens a side panel; its *Earlier
conversations* page (`AiAssistantController`, outside `/admin` because coaches use it) lists the person's own conversations, which they can reopen, go on
with, or delete. Answers come only from the help topics, through two tools in
`src/Service/Ai/Assistant/HelpTools.php`: `search_help` scores the topics the reader may open
(`HelpTopics::forReader()`) on the question's words and returns the best few with an excerpt;
`read_help` returns one topic's Markdown, refusing one the reader may not open. The system prompt
says to answer in the reader's language, link each topic used, and say when the help does not cover
something.

- **The loop** (`Assistant::ask()`): ask the model with the tools; run the calls it makes; send the
  results back; until it answers in words. Per question: 6 model calls, 12 tool calls, 150 seconds;
  per conversation, 400,000 tokens. A limit reached becomes a note under the answer. Every call the
  model makes is answered, even one not run, so the conversation can always go on.
- **Append-only.** The provider-neutral messages (`AiRequest::$messages`: user, assistant with its
  calls and the provider's own blocks, tool results) are stored as they were sent and sent again
  unchanged, so the model's reasoning stays valid across turns. That reasoning is tied to the system
  prompt and the tools as well, so neither holds anything that changes: the day and the language go with
  each question (`context`). When a new version of the site does change them, the API may refuse the old
  reasoning, and `AnthropicProvider` asks again without it.
- **What went wrong stays behind.** A question the model refuses is kept for the person to see and no
  longer sent; a lookup cut off midway is answered for. A conversation that outgrows the category's
  input limit is not trimmed: the person is told to start a new one.
- **Nobody waits on a model but the one who asked.** `AiClient` lets go of the session before each call.
- **Providers.** `AnthropicProvider` sends tools and replays its own content blocks (thinking
  included); `OpenAiCompatibleProvider` uses function calling. A model that does not support tools
  fails the first question with the provider's own error.
- **Answers are a model's text.** They are rendered from Markdown with the help topics' converter
  (`HelpTopics::safeHtml()`: author HTML stripped, no pictures, links to this site only): a picture's
  address could carry out what a tool read.
- **Retention.** `Assistant::prune()` deletes conversations untouched for 90 days whenever a new one
  starts; their messages go with them by foreign key.

**6b: club data, read-only.** Eleven tools in `src/Service/Ai/Assistant/Data/`, each reading as one
screen shows it, through the code that screen uses:

| Tool | Screen it mirrors | Reads through |
|---|---|---|
| `list_seasons` | *Seasons* | `SeasonsTable` (`currentSeason`, `currentRegistrationSeason`) |
| `season_packages` | Season manager › Packages | `SeasonMembershipPackages` (coaches' left out) and the practices on the regular schedule, in every language; no member data |
| `season_finances` | Season manager › Finances | `SeasonFinanceService::summary()`, moved there from the controller so the two cannot disagree |
| `attendance_vs_packages` | Season manager › Attendance | `SwimmerStats`, as the tab |
| `practice_attendance` | The coaching dashboard | Attendance and guest rows per practice, counts only |
| `list_meets` | *Meets* | `MeetFinanceService::liveRegistrationCount()` |
| `meet_finances` | Meet › Finances | `MeetFinanceService::summary()` |
| `entry_payments_owing` | Meet › Entry files | `ClubEntryPayments::owing()` |
| `stalled_registrations` | The card on *Users* | `UsersTable::findStalledProfile()` |
| `payment_problems` | Feedback triage | `Feedback\Service\OpenReports::ofClass('payment')`, the plugin's new public read service |
| `upcoming_events` | Club events | `ClubEventsTable`, with sign-up counts |

- **The screen's rule.** `ScreenAccess::allows()` asks the application's own Rbac, with the rules
  of `config/permissions.php`, whether the person could open the screen's URL (a superuser as the
  superuser policy lets them in). A tool is offered to the model only when it holds
  (`Tool::available()`), and checks again when run; `payment_problems` uses the Feedback plugin's
  triage rule instead. A coach is offered the help and `practice_attendance`, nothing else.
- **Member data.** Counts and totals by default. Three tools can name members
  (`entry_payments_owing`, `stalled_registrations`, `attendance_vs_packages`) and do only with
  `ai_send_member_data` on; otherwise their answer says names are off, so the model does not ask.
- **Each answer carries its screen's address**, which the model is told to link.

**6c: opening prefilled screens.** Five tools in `src/Service/Ai/Assistant/Prepare/` answer with a
link to a screen made ready; the person checks it and presses its button. The assistant never
saves, sends, deletes, refunds or publishes.

| Tool | Opens | Filled with |
|---|---|---|
| `prepare_season` | The new-season page (`Seasons::start`) | Template season, dates, description; the page's own flow then runs §7.1 (the model applies the description, each change is shown, `SeasonWizardValidator` checks) |
| `draft_email` | The group email composer (`Campaigns::add`) | Subject and message per configured language, the message written in Markdown and rendered with the help's sanitising converter; the send check (§5.3) runs as for any email |
| `draft_page` | The new-page form (`Cms\Pages::add`) | Address, and title and content per configured language, written in Markdown and rendered as the email's; refused when the address is taken. The page is saved as a draft and published by the person. Packages and prices are `{{season.packages}}`, filled in when the page is read; the schedule is text |
| `draft_widget` | The new-widget form (`Widgets::create`) | A jumbotron: heading, text, details, button, and the packages on sale through `{{season.packages}}`, so the model writes no price. *Next* creates it switched off and opens the visual editor |
| `open_meet_wizard` | The new-meet wizard, step 1 | Nothing: the conversation carries no files, so it sends the person to the drop zone (§6) |

- **No new storage.** A prepared screen is the tool call's own input, already kept in
  `ai_messages`. The link names the conversation and the call (`?assistant_draft=<conversation>.<call>`);
  `Drafts::find()` reads the input back only for the conversation's owner and only for that tool,
  and the screen validates it again (`SeasonFromDescription::prefill()`, `EmailDraft::prefill()`,
  `PageDraft::prefill()`, `WidgetDraft::prefill()`).
  It lasts as long as the conversation.
- Offered like the data tools, only to those who can open the screen.

---

## 10. Build order

| Phase | Delivers | Depends on |
|---|---|---|
| 1a | Provider layer, settings screen with Test, `ai_runs`, fixture provider, `bin/cake ai_check` | — |
| 1b | Translate a record (§4.1, §4.2), glossary (§4.3) | 1a |
| 1c | Catalogue and help-topic drafting commands, `i18n_gaps` fuzzy rule (§4.4) | 1a |
| 2a | *Email about this event*, the code-only date check, `email_log_club_events` (§5.2, §5.3) | — (no AI) |
| 2b | Campaign check before sending (the decision on missing events, practice cancellations and time changes), prefilled event creation (§5.3); built first. Then the follow-up list and scan (§5.4) | 1a, 2a |
| 3 | Meet document reading into the wizard (§6) | 1a; `poppler-utils` in the image |
| 4 | `SeasonWizardValidator` refactor, then season from a description, pool schedule, closures (§7) | 1a |
| 5 | Writing aids (§8), one surface at a time | 1b (shares the multi-language fill) |
| 6 | Assistant (§9) | 3, 4 |

Each phase ships on its own and is useful with the earlier ones only. Phase 2a needs no model and can ship
before the provider layer. The refactors (the club event save in phase 2b, the wizard validation at
the start of phase 4) change no behaviour and each goes in its own commit.

**A phase is finished when its help is.** Each one ships with the help topics §11.4 assigns it,
new or updated, in every configured language, in the same pull request as the screens they
describe. `audit_help` fails the gate on a topic missing a language.

---

## 11. Data, tests and documentation

### 11.1 Tables

| Table | Fields | Notes |
|---|---|---|
| `ai_runs` | `task`, `category`, `connection`, `provider`, `model`, `user_id`, `record_source`, `record_id`, `input_tokens`, `output_tokens`, `latency_ms`, `outcome` (`ok`, `off`, `refused`, `error`), `error`, `created` | `created` is an instant: add it to `$instantColumns` in `config/bootstrap.php` |
| `ai_glossary_terms` | translated `term`, `notes`, `created`, `modified` | Translate behaviour, EAV like every other table |
| `ai_suggestions` | `task`, `subject_source`, `subject_id` (an email log, or a season), `kind` (`club_event`, `meet`, `extra_practice`, `practice_change`; `holiday`, `notice`), `payload` (JSON: the activity found, with quotes; or the closure's dates), `status` (`proposed`, `created`, `linked`, `dismissed`, `nothing_found`, `applied`), `reason`, `club_event_id`, `season_practice_id`, `ai_run_id`, `decided_by`, `decided_at`, `created` | A finding and what a person did with it (§5.4, §7.3); `decided_at` and `created` are instants |
| `email_log_club_events` | `email_log_id`, `club_event_id`, `created` | Which events a campaign announced |
| `ai_conversations` | `user_id`, `title` (the first question), `tokens`, `created`, `modified` | Only its owner reads it; deleted 90 days after `modified` (§9) |
| `ai_messages` | `ai_conversation_id`, `role` (`user`, `assistant`, `tool`), `content` (JSON: the neutral message as sent), `ai_run_id`, `created` | Append-only; cascades with its conversation |

Table and entity annotations are generated as usual; the reference data gets a starter glossary and
no runs.

### 11.2 Tests

- The suite never touches the network. `FixtureProvider` replays recorded answers per task; each
  task has tests for its prompt (what is sent and what is not, §3), its schema, its checks (an
  answer that breaks a placeholder, invents a token, or quotes text not in the document is refused),
  and its mapping back into form or wizard values.
- The campaign check is tested against bilingual campaigns written for the reference club (the
  holiday gathering of §5.1 among them): an announcement, a reminder sent "tomorrow", a newsletter
  whose events come from `{{period.events}}`, a deadline that is not an event, and an English and
  French version that disagree on the time.
- The meet extraction is tested against the text of real, public meet packages kept under
  `tests/Fixture/ai/` with their recorded answers.
- `bin/cake ai_check` sends a tiny request per enabled category and reports what answered. A
  benchmark command runs a task against fixtures with a chosen live model, to compare models before
  switching. Neither runs in `bin/check`.

### 11.3 Documentation

- `README.md`: an *AI assistance* section on connecting a provider, what is sent, costs, and setting
  a spending limit on the key.
- `CONTRIBUTING.md`: the layer's rules (no vendor outside `Provider/`, everything through `AiClient`,
  every task declares what it sends and its checks, no write path for model output).
- The help topics below, for the people who use the screens.

### 11.4 Help topics

Help topics are files (`resources/help/<slug>/en.md`, `fr.md`, optional `figures/`), listed in
`resources/help/manifest.php` and checked by `bin/cake audit_help`. Every feature in this spec gets
its help as part of the same phase.

**How the topics are written:**

- **Most clubs will not connect a model.** Every topic starts from what a reader sees with AI off,
  and says what changes when it is on ("If your club has connected AI, …") in a passage marked to
  show only then (below). A screen that works
  without AI (§5.2, the code-only date check) is described as the normal case.
- **What the reader decides is spelled out:** what is proposed, where the words came from (the
  quotes), what is checked, and that nothing is saved, sent or created until they press the
  button. Each AI topic links to `ai-assistance` for what is sent and to whom.
- **Linked from the screen.** Each screen below gets a help link to its topic, as the entry files
  and change history screens have now. The AI buttons carry a *How this works* link.
- **Examples use the reference club** (Riverbend), never a real one.
- **French is reviewed, not just generated.** `ai_translate_help` (§4.4) may draft `fr.md`; a person
  reads it before it is committed, as for any other French text.

**New topics**

| Slug | Audience | Section | Phase | Covers | Linked from |
|---|---|---|---|---|---|
| `ai-assistance` | executive | Running the club | 1a | What AI does and does not do here; connecting a provider (superusers); connections and task categories; what may be sent (§3) and `ai_send_member_data`; costs, and setting a spending limit on the provider's key; the run log; turning it off | *Settings › AI*, every *How this works* link |
| `translating-with-ai` | executive | Running the club | 1b | *Translate empty fields*, the per-field button, *Update French to match this change*, reviewing before saving (once saved, a translation is the saver's own), the glossary and how to add terms | The translate buttons on every form with translation rows |
| `announcing-club-events` | executive | Running the club | 2a, extended in 2b | Event first, then email: *Email about this event*; the check when Send is pressed, without AI (dates) and with AI (activities, quotes, matching); creating the event from the panel, and why Send waits for a decision on a missing one; linking the event page for RSVP; cancelling or moving a practice the email mentions; dismissing with a reason; the *Announced but not in the calendar* list and the scan of sent campaigns | The campaign composer's check panel, club event view, the season manager's events tab, the dashboard setup issue |
| `ai-assistant` | executive | Running the club | 6 | What the assistant can read, that it only fills drafts, member data, limits, conversation history | The assistant panel |

**Existing topics to update**

| Slug | Phase | What changes |
|---|---|---|
| `site-settings` | 1a | Points to *Settings › AI* and `ai-assistance` |
| `sending-a-newsletter` | 2a, 2b | Starting a campaign from an event; the check before sending; *Improve wording* (phase 5) |
| `season-manager-tour` | 2b, 4 | The events tab's *Announced but not in the calendar* list (2b); proposed closures in the practices tab (4) |
| `new-meet-wizard` | 3 | Reading the meet document: what is filled, the quotes, the events file winning, the warnings, documents that cannot be read |
| `setting-up-a-season` | 4 | *Describe the changes* on the start page; reading a pool schedule in step 3; why executives and coaches are never sent |
| `email-templates` | 5 | Rewording a template, and why its tokens are kept; changing its shell in words |
| `front-page-widgets`, `theming-the-site` | 5 | *Edit with AI* |
| `pages-and-menu` | 5 | Drafting page text; why builder-owned blocks are left alone |
| `managing-the-store` | 5 | Product descriptions |
| `tokens-and-media` | 5 | Alt text from the image |
| `coaching-dashboard` | 5 | Building a workout from shorthand or a photograph of the board |

**Showing help only where it applies.** A reader whose club has not connected a model should not
read about buttons they will never see.

- **Whole topics.** The manifest gains an optional `'requires'`: `'ai'` (any task category
  connected) or `'ai:<category>'` (that category connected, e.g. `'ai:translation'`). `HelpTopics`
  leaves a topic off the index, out of *Related*, and refuses its page while the condition does not
  hold.

| Topic | `requires` |
|---|---|
| `ai-assistance` | **none, ever.** It explains how to connect a model, so it must be readable before AI is on. `audit_help` fails if it is given a `requires` |
| `translating-with-ai` | `'ai:translation'` |
| `announcing-club-events` | none: the screens it describes work without AI |
| `ai-assistant` | `'ai:assistant'` |

- **Parts of a topic.** The topics that describe a screen both ways (`announcing-club-events` and
  the updated topics) mark their AI passages, so a club without AI reads only what it has:

  ```
  <!-- requires: ai:extraction -->
  If your club has connected AI, the check also reads the email itself …
  <!-- /requires -->
  ```

  `HelpTopics` drops a marked passage when its condition does not hold, before the Markdown is
  rendered. The markers are HTML comments, so a file still reads correctly on its own.
  `audit_help` checks that every marker is closed, names a known category, and appears in the same
  places in every language.
- **The settings screen links** to `ai-assistance` from the moment the AI section exists, connected or
  not.

---

## 12. Not in scope

- **Matching identities:** results import, swimmer matching, duplicate accounts. They are
  deterministic now and stay so.
- **Money:** payments, refunds, fees charged. A model may read a fee from a document into a wizard
  field a person reviews; it never moves money.
- **Anything sent or published without a person**: no automatic emails, no auto-translation on save,
  no publishing.
- **The Feedback plugin.** Triage summaries would be useful, but a plugin may not reach into app code,
  so it would need its own AI seam. Considered after phase 6.
- **Training or fine-tuning** on club data.

## 13. Decisions and open questions

### Decided (2026-12-13)

1. **Licence.** The provider layer is ported from lo-cms, relicensed by its author under
   GPL-2.0-or-later.
2. **Keys are entered on the settings screen only,** with no environment fallback (§2.2).
3. **No *needs review* status after saving.** Users are told to review a machine translation before
   they save (§4.1); once saved it is an ordinary translation.
4. **Scanned meet packages are sent as page images** (§6.1). They are public documents.
5. **No cost caps in the application.** Spending limits belong on the provider's API key (§2.3).

6. **Practice changes in a campaign are offered as changes** (§5.3): cancel the practice, or move it
   to the times the email gives, each by the person's click.
7. **A missing event needs a decision before *Send*** (§5.3): create it, link it to a candidate, or
   dismiss it with a reason. Dismissing is always one click away, so sending is never blocked.

8. **The assistant is for superusers, coaches and executives only** (2026-12-14), in three steps:
   help (6a), club data read-only (6b), prefilled screens (6c). Conversations are kept 90 days (§9).

### Open

None at present.
