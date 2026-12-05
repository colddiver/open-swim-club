# Raw SQL audit — October 2026

Every statement in `src/` and `plugins/*/src` that sends SQL past the ORM, with a verdict for each. The test
applied was CONTRIBUTING.md's rule at the strictest reading: raw SQL only where the ORM *cannot* express the
query. "Raw" here means SQL strings through a Connection (`execute`, `query`, `getDriver()->exec`), plus
`Connection::insert/update/delete` and connection-level query builders that stand in for a Table. Migrations
are out of scope.

**98 statements: 12 keep, 11 keep with a comment fixed, 75 replace.** Another 4 SQL strings embedded in
ORM `where()` clauses should be replaced too. Twelve bugs turned up along the way (§ Bugs).

## Outcome (branch `refactor/orm-first`)

- **All 75 replaced.** So were the four embedded strings and about thirty more found during the work:
  `SUM`/`COUNT`/`MAX` strings in the season manager, the store screens, `CoachPayableService` and
  `amountPaid()`, and a `DATE()` condition on the meets tab.
- **The keeps carry true comments.** The 11 comments were rewritten; two of the wordings this audit
  proposed turned out to be untrue themselves and were corrected.
- **All twelve bugs are fixed, plus three found during the conversion:**
  - "paid but unrecorded" counted a failed payment as paid;
  - coaches' "last paid" date was shifted by the UTC offset;
  - `reset_two_factor` missed half-enrolled accounts.
- **Every conversion is pinned.** A value test was written against the old code first, and every bug
  fix has a test that failed before it. The suite went from 547 to 657 tests.
- **The finance figures were checked against the reference data, before and after.** Every season,
  meet, membership and store period was compared, and the only figure that moved is bug 1: season 3's
  projected pool rental, $1,373.82 → $686.91.
- **Now in Change History:** guest-to-member conversions, guest dismissals, and duplicate-account
  dismissals and restores.

Two things the work exposed, both fixed afterwards on the same branch:
- **The reference data's `payments.direction` was `'in'`.** The app writes and reads
  `'inbound'`/`'outbound'`, so every inbound-only figure read zero on a reference import. The 54
  payments are now `'inbound'`, proved by importing into a freshly migrated database and running the
  smoke test.
- **The test suite lost the bootstrap's listeners.** `TestCase` replaces the global EventManager, so
  the suite never exercised the instant-column UTC conversion or, outside dispatched requests, the
  audit trail. Every test now extends `AppTestCase`, which puts both back. The suite also runs in a
  fixed zone, `America/Halifax`, instead of whatever the machine's database says. That exposed one
  test seeding a UTC column with the club's clock.

## What the ORM can do that the existing comments say it can't

Most of the why-comments now in the code give reasons that are not true:

- **Any SQL function** through `$query->func()->NAME(...)`. FunctionsBuilder's `__call` builds `DATE_FORMAT`,
  `TIMEDIFF`, `TIME_TO_SEC`, `FIELD`, `TIMESTAMPDIFF`, `NULLIF` and the rest. `dayOfWeek()`, `extract()`,
  `dateDiff()` are built in.
- **The other constructs those comments name.** All of these exist: conditional sums
  (`func()->sum($q->newExpr()->case()->when(...))`), `exists()`/`notExists()`, correlated and derived-table
  subqueries (`->innerJoin(['ps' => $subquery], ...)`), non-equi joins (arbitrary join conditions),
  `having()`, `union()` and window functions.
- **The schema itself.** `getSchemaCollection()->listTablesWithoutViews()` and `describe()` cover columns and
  unique constraints. Use an uncached `Schema\Collection` wherever a stale cache would hide drift.
  `Driver::version()` replaces `SELECT VERSION()`.
- **Writes that skip the behaviours.** `Table::updateAll()/deleteAll()/insertQuery()` skip behaviours just as
  raw SQL does, and they bind with types. "To avoid the behaviours" is therefore not a reason for raw SQL.

So CONTRIBUTING.md's own examples of justified raw SQL are wrong: "the finance services need
`DATE_FORMAT`/`TIMEDIFF`/`TIME_TO_SEC`" and "the audits walk `INFORMATION_SCHEMA`" both describe things the
ORM can do. The paragraph should be reworded once the replacements land.

**Two traps for every replacement:**

1. **Typed results.** Dates come back as `Date`/`DateTime` objects. Every `(string)$date`, `substr($date, 0, 10)`
   and `new \DateTime($row[...])` downstream must become `->format('Y-m-d')`. Otherwise it breaks in French,
   exactly as FB-0047 did. Also, `===` on two `Date` objects compares identity, so
   `DuplicateAccountFinder::score()` would stop matching birthdays.
2. **Translated tables** (`meets`, `swim_strokes`, `places`, `seasons`, `club_coaches`, fee and expense
   types). Join them by table name, `->innerJoin(['m' => 'meets'], ...)`, never `innerJoinWith()` through
   them. Fetch names in a second query, e.g. `find('translations')` with an explicit `en` fallback, or map
   by id as `SwimStrokesTable::codesById()` does.

## Keep

| Where | Why the ORM can't |
|---|---|
| `SiteResetService:147, 156, 161` | `SET FOREIGN_KEY_CHECKS`, `DROP TABLE` — DDL and session settings |
| `DatabaseDumpService:77` | `SHOW CREATE TABLE` — verbatim DDL for a restore |
| `DatabaseDumpService:86` | `SELECT *` of every table, uncast — a faithful dump; not every table has a Table class |
| `DatabaseController:600, 618, 622` | `executeSqlDump()` replays an uploaded dump statement by statement |
| `UserMergeService:207` | self-join `DELETE` over tables discovered at run time |
| `Feedback/ReportAnnouncer:145, 167, 199` | runs on CrashCapture's own connection; already commented and typed |

## Keep, fix the comment

| Where | What the comment must say |
|---|---|
| `Feedback/CrashCapture` — 8 statements in `write()`, `insertOccurrence()`, three limit checks | It runs inside exception handling. A Table would describe the schema and dispatch the host's global `Model.*` listeners (AuditStash, WhoDidIt), either of which can throw or recurse on a request that is already failing. **Also add explicit type maps** to the three writes, as `ReportAnnouncer::recordEvent()` does; untyped binds caused the 1,656-report incident. |
| `UserMergeService:132` | Repointing user references must be raw: the tables are found at run time, and some have no Table class. The comment must also say the merge (a) writes into the Feedback plugin's tables, a deliberate crossing, (b) repoints `audit_logs.user_id` to the survivor, and (c) leaves nothing in Change History. |
| `DatabaseController:539` | The SQL console. The gate is `beforeFilter()` (superuser plus step-up), not the Admin prefix rule. Writes made here are in no history, so consider logging the statement text. |
| `SmokeTestCommand:567` | A physical row count of every base table, join tables included. Run it through `$conn->selectQuery()` so the identifier is quoted. |

## Replace

### Finance — 27 statements, all reads

| File | Statements | Tests that check values |
|---|---|---|
| `SeasonFinanceService` | 21 (`processorFees`, `uncosted`, `projectedCosts` ×5, governing body ×7, `storeRevenue`, `meetTotals`, `netReceived`, `paidButUnrecorded` ×2, `storeCosts`, `refunds`) | `netReceived` and `refunds` only |
| `MeetFinanceService:144` | 1 | none |
| `StoreCostingService:192, 206, 211` | 3 | none |
| `MembershipMarginService:84, 115` | 2 | none |

Three derived tables repeat across these services: payment → season, the item total per payment, and the
governing-body fee per membership. They belong as shared finders on `PaymentItemsTable` and
`SeasonMembershipsTable`. **Value-asserting tests come first.** The smoke test only proves these pages
don't return a 500, which is how bug 1 went unnoticed.

### Swim, season and attendance — 24 statements

| File | Statements | Notes |
|---|---|---|
| `GuestAttendanceMatches` | 9 — **4 of them writes** (`convert`, `dismiss`) | The writes are invisible in Change History, and nothing says that was intended. Tested. |
| `SeasonWarnings` | 6 | Only the refund check is tested. |
| `SwimmerStats` | 4 | Callers pass a Connection; drop that parameter. `pb_date`, `recent_date` and `swimming_since` become Dates. |
| `ScheduleDeleteGuard:66` | 1 | `fetchTable(...)->find()->where(...)->count()`. Untested. |
| `ProfileSectionLoader:151` | 1 | Meet names come in a second query. Untested. |
| `SwimTimeEntriesTable:248` (`clubRecords`) | 1 | The same flat sweep through the builder. |
| `Admin/Meet/MeetsController:202, 1987` | 2 | 1987 is simpler bucketed in PHP with `SwimAgeGroupsTable`'s rule. Untested. |

### Accounts and admin data — 15 statements

| File | Statements | Notes |
|---|---|---|
| `DuplicateAccountFinder` | 5 — **2 writes** | Needs a `UserDuplicateDismissalsTable` (`allowFallbackClass(false)`). The writes are currently unaudited. Tested. |
| `UserMergeService:70, 102, 145, 160, 179, 217` | 6 | Schema collection; `count()` per Table; `deleteAll()` (not `delete()`, since Proffer would remove the photo the survivor just inherited); `updateAll()`. Untested. |
| `DatabaseDumpService:24, 91` | 2 | `listTables()`, and the column names from the row keys. |
| `SiteResetService:141` | 1 | `listTablesWithoutViews()`. |
| `Admin/SettingsController:97` | 1 | `Driver::version()`. |

### Tooling and the Feedback plugin — 9 statements

| File | Statements | Notes |
|---|---|---|
| `Feedback/FeedbackIngestCommand` | 4 | A CLI replay, none of CrashCapture's reasons apply. Better still, share CrashCapture's fold logic; today's copy has drifted from it. |
| `SmokeTestCommand:510, 563` | 2 | Schema collection. |
| `AuditTranslationsCommand:259, 298` | 2 | `ContentTranslationsTable` already exists. |
| `AuditAssociationsCommand:173` | 1 | Uncached `Schema\Collection::describe()`. |

### SQL strings inside ORM queries — 4

- `AppController:229`: the `NOT EXISTS (... NOW())` on the widget query. Use `notExists()` and a PHP `DateTime` (bug 4).
- `StoreProductsTable:124, 130, 135`: `findPurchasable()`. Use `exists()`/`notExists()`, and bind the audience list.

## Bugs found

The ones marked **verified** were checked against the code, or against the dev data, during the audit. The
others are as the auditors reported them, with line references, and should be confirmed by a failing test
before they are fixed.

| # | Where | What | |
|---|---|---|---|
| 1 | `SeasonFinanceService:268` | Projected pool rental is **doubled**. The place-name join `ct_any` has no locale condition, so each practice comes back once per language its pool is named in (16 rows for 8 practices in the reference data), and each pool appears twice, once per name. | verified |
| 2 | `DatabaseController:84` → `DatabaseDumpService` | Partial export splices table names from the request into SQL unchecked, an identifier injection. Exposure is low (superuser with step-up). Fix: intersect with `getTables()`. | verified |
| 3 | `Feedback/CrashCapture:509, 591` | The 1-minute and 1-hour windows are computed in club time against UTC columns, so they are 3–4 hours wide. Repeat occurrences go uncounted. The test DB runs in UTC, so tests miss it. | verified (509) |
| 4 | `AppController:229` | A group-order banner disappears 3–4 hours before its deadline: `NOW()` is UTC on this connection, `deadline` is wall-clock. | verified |
| 5 | `Feedback/FeedbackIngestCommand:126` | Replayed reports have every timestamp shifted by the UTC offset: offset-less UTC strings are parsed as club time. | reported |
| 6 | `SeasonFinanceService` `PAYMENT_SEASON_SQL`, `StoreCostingService:189` | `DATE(payments.created)` (UTC) compared with local season and period dates. An evening payment on a boundary day lands in the next day or season. An ORM rewrite does not fix this on its own. | reported |
| 7 | `GuestAttendanceMatches:321, 343, 203` | UTC `created` compared with the wall-clock practice date, which can pick the wrong membership. `NOW()` written into an instant column. | reported |
| 8 | `SeasonWarnings:411` | `CURDATE()` is the database server's date, not the club's (`SiteSettings->now()`). | reported |
| 9 | `DuplicateAccountFinder:91`, `StripeHealth:289, 294` | `date()` (club time) written into UTC instant columns. | reported |
| 10 | `DatabaseController` `executeSqlDump()` | If a statement throws, `FOREIGN_KEY_CHECKS` stays at 0 for the rest of the session. Reset it in a `finally`. | reported |
| 11 | `UserMergeService` | `user_duplicate_dismissals.user_a_id`/`user_b_id` are not repointed, so those rows are orphaned. | reported |
| 12 | `MembershipMarginService::money` | `uncosted` counts payment items but is labelled as payments. Right only while a payment has one item per membership. | reported, minor |

Bugs 3–9 follow one pattern: a "now" or a date taken in the wrong timezone, `date()`/`NOW()`/`CURDATE()`,
compared with a column stored in another one.

## Writes outside the ORM's save path that nobody chose on purpose

These use the Table's own query builder, so they are not raw SQL. Each still skips Change History without
saying so. Either save through the ORM, or add a comment saying the skip is deliberate:

- `ResetTwoFactorCommand:57`: clears a user's two-factor secret. Security-relevant, and leaves no trace.
- `ReencryptSecretsCommand:74`, `SweepHtmlContentCommand:71`, `StripeHealth::store()`.
- `UsersController:432, 441, 487` (two-factor setup and reset) are right to skip, since the audit trail
  would store the TOTP secret. They need the comment that says so.
- `config/bootstrap.php:255` reads `site_settings.timezone` raw, correctly, because the ORM's DateTime types
  must not be built before PHP's timezone is set. That reason belongs in a comment beside it.
