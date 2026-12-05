# Broken views audit

Automated sweep of every reachable controller action, run against the **dev**
database with real data. Purpose: find actions and templates that return HTTP 500.

**Status: RESOLVED.** All 54 failures are fixed, verified by re-running the same
sweep: 314 targets, **zero 500s**. Two of the original findings turned out not to
be production bugs at all (see *Corrections*). The findings below are kept as the
record of what was wrong; the resolution log at the end says what each fix was.

One decision was made on your behalf and is easy to revert — three
template-less, unreferenced controllers were deleted rather than having eight
templates written for them. See *Resolution log → D*.

---

## Method

A throwaway console command dispatched a **GET** request at every public
controller action through the real middleware stack (routing, authentication,
authorization, CSRF, error handling), authenticated as an active superuser, and
recorded the HTTP status. Where a request returned 500, the exception class and
message were captured from the debug error page.

Why this rather than PHPUnit: `phpunit` is in `require-dev` but not installed,
and `tests/bootstrap.php` ends with `(new Migrator())->run()`, which rebuilds the
schema of whatever the `test` connection points at. That connection has no
`host`/`database` configured. Standing it up would have produced an *empty*
database, where most detail pages 404 before reaching a template — precisely the
coverage we needed. Dispatching against dev data reaches the real views.

### Safety

- **GET only.** No POST, PUT or DELETE was ever issued.
- Action names suggesting mutation were skipped outright (`delete`, `send`,
  `refund`, `toggle`, `import`, `restore`, `deploy`, `merge`, `webhook`, …), so a
  missing `allowMethod()` guard could not cause a write.
- Table row counts were captured before and after the sweep and compared.
  **Result: zero drift** — no table changed row count.

### Scale

| | |
|---|---|
| Actions dispatched | **386** |
| Templates rendered at least once | **249 of 543** |
| Row drift | **none** |

### Status distribution

| Status | Count | Meaning |
|---|---|---|
| 200 | 247 | Rendered successfully |
| 302 | 15 | Redirect (guard, or redirect-after-action) |
| 404 | 43 | No record matched the id supplied — **action not exercised** |
| 405 | 27 | POST-only action correctly rejecting GET |
| **500** | **54** | **Broken — see below** |

The 54 failures reduce to **27 distinct root causes**, listed below grouped by
cause rather than by URL.

---

## What these failures have in common

Almost every one is fallout from the schema/domain rename (the `Club*`, `Meet*`,
`Store*`, `Cms*` prefixes). Controllers and templates still reference the
pre-rename association names, column names and entity capabilities. They were
never caught because most are on admin CRUD screens that see little traffic —
the same reason the store product page sat broken for four months.

None of these are caused by the recent ORM conversion work; the sweep was run
after it and these are all pre-existing.

---

### A. Missing table associations — 12 failing URL(s)

| URL | Error |
|---|---|
| `/admin/club/award-recipients/add` | Error: Undefined property `Awards`. You have not defined the `Awards` association on `App\Model\Table\ClubAwardRecipientsTable`. |
| `/admin/club/award-recipients/edit/1` | Error: Undefined property `Awards`. You have not defined the `Awards` association on `App\Model\Table\ClubAwardRecipientsTable`. |
| `/admin/club/committee-members/add` | Error: Undefined property `Committees`. You have not defined the `Committees` association on `App\Model\Table\ClubCommitteeMembersTable`. |
| `/admin/club/committee-members/edit/1` | Error: Undefined property `Committees`. You have not defined the `Committees` association on `App\Model\Table\ClubCommitteeMembersTable`. |
| `/admin/club/committee-objectives/add` | Error: Undefined property `Committees`. You have not defined the `Committees` association on `App\Model\Table\ClubCommitteeObjectivesTable`. |
| `/admin/club/event-participants/add` | Error: Undefined property `Events`. You have not defined the `Events` association on `App\Model\Table\ClubEventParticipantsTable`. |
| `/admin/club/event-participants/edit/17` | Error: Undefined property `Events`. You have not defined the `Events` association on `App\Model\Table\ClubEventParticipantsTable`. |
| `/admin/meet/event-combos/add` | Error: Undefined property `Meets`. You have not defined the `Meets` association on `App\Model\Table\MeetEventCombosTable`. |
| `/admin/meet/registration-event-combos/add` | Error: Undefined property `MeetSwimmers`. You have not defined the `MeetSwimmers` association on `App\Model\Table\MeetRegistrationEventCombosTable`. |
| `/admin/meet/registration-events/add` | Error: Undefined property `MeetSwimmers`. You have not defined the `MeetSwimmers` association on `App\Model\Table\MeetRegistrationEventsTable`. |
| `/admin/meet/session-events/add` | Error: Undefined property `MeetEvents`. You have not defined the `MeetEvents` association on `App\Model\Table\MeetSessionEventsTable`. |
| `/admin/meet/swimmers/add` | Error: Undefined property `Genders`. You have not defined the `Genders` association on `App\Model\Table\MeetSwimmersTable`. |

### B. contain() naming a non-existent association — 9 failing URL(s)

| URL | Error |
|---|---|
| `/admin/meet/event-combos/index` | Error: The `Meets` association is not defined on `MeetEventCombos`. Valid associations are: CreatedBy, ModifiedBy, MeetEventCombos_name_translation, M |
| `/admin/meet/event-combos/view/1` | Error: The `Meets` association is not defined on `MeetEventCombos`. Valid associations are: CreatedBy, ModifiedBy, MeetEventCombos_name_translation, M |
| `/admin/meet/registration-event-combos/index` | Error: The `MeetSwimmers` association is not defined on `MeetRegistrationEventCombos`. Valid associations are: MeetSwimmerRegistrations, MeetEventComb |
| `/admin/meet/registration-event-combos/view/1` | Error: The `MeetSwimmers` association is not defined on `MeetRegistrationEventCombos`. Valid associations are: MeetSwimmerRegistrations, MeetEventComb |
| `/admin/meet/registration-events/index` | Error: The `MeetSwimmers` association is not defined on `MeetRegistrationEvents`. Valid associations are: MeetSwimmerRegistrations, MeetSessionEvents |
| `/admin/meet/registration-events/view/1` | Error: The `MeetSwimmers` association is not defined on `MeetRegistrationEvents`. Valid associations are: MeetSwimmerRegistrations, MeetSessionEvents |
| `/admin/meet/session-events/index` | Error: The `SwimStrokes` association is not defined on `SwimEvents`. Valid associations are: SwimEventDefinitions, SwimGenders, MeetSessionEvents |
| `/admin/meet/session-events/view/1` | Error: The `SwimStrokes` association is not defined on `SwimEvents`. Valid associations are: SwimEventDefinitions, SwimGenders, MeetSessionEvents |
| `/admin/meet/swimmers/view/1` | Error: The `MeetRegistrationEvents` association is not defined on `MeetSwimmers`. Valid associations are: SwimGenders, Meets, MeetSwimmerRegistrations |

### C. Queries referencing columns that no longer exist — 10 failing URL(s)

| URL | Error |
|---|---|
| `/admin/club/committee-objectives/edit/1` | Error: [default] SQLSTATE[42S22]: Column not found: 1054 Unknown column 'CommitteeObjectives.id' in 'WHERE' Query: SELECT ClubCommitteeObjectives.id A |
| `/admin/club/committee-objectives/view/1` | Error: [default] SQLSTATE[42S22]: Column not found: 1054 Unknown column 'CommitteeObjectives.id' in 'WHERE' Query: SELECT ClubCommitteeObjectives.id A |
| `/admin/club/executive-roles/view/1` | Error: [default] SQLSTATE[42S22]: Column not found: 1054 Unknown column 'ClubExecutives.club_role_id' in 'WHERE' Query: SELECT ClubExecutives.id AS Cl |
| `/admin/club/expense-types/edit/1` | Error: [default] SQLSTATE[42S22]: Column not found: 1054 Unknown column 'ExpenseTypes.id' in 'WHERE' Query: SELECT ClubExpenseTypes.id AS ClubExpenseT |
| `/admin/club/expense-types/view/1` | Error: [default] SQLSTATE[42S22]: Column not found: 1054 Unknown column 'ExpenseTypes.id' in 'WHERE' Query: SELECT ClubExpenseTypes.id AS ClubExpenseT |
| `/admin/club/revenue-types/edit/1` | Error: [default] SQLSTATE[42S22]: Column not found: 1054 Unknown column 'RevenueTypes.id' in 'WHERE' Query: SELECT ClubRevenueTypes.id AS ClubRevenueT |
| `/admin/club/revenue-types/view/1` | Error: [default] SQLSTATE[42S22]: Column not found: 1054 Unknown column 'RevenueTypes.id' in 'WHERE' Query: SELECT ClubRevenueTypes.id AS ClubRevenueT |
| `/admin/club/workout-types/edit/1` | Error: [default] SQLSTATE[42S22]: Column not found: 1054 Unknown column 'WorkoutTypes.id' in 'WHERE' Query: SELECT ClubWorkoutTypes.id AS ClubWorkoutT |
| `/admin/club/workout-types/view/1` | Error: [default] SQLSTATE[42S22]: Column not found: 1054 Unknown column 'WorkoutTypes.id' in 'WHERE' Query: SELECT ClubWorkoutTypes.id AS ClubWorkoutT |
| `/admin/swim/courses/view/1` | Error: [default] SQLSTATE[42S22]: Column not found: 1054 Unknown column 'Meets.course_id' in 'WHERE' Query: SELECT Meets.id AS Meets__id, Meets.is_ext |

### D. Missing template / element files — 11 failing URL(s)

| URL | Error |
|---|---|
| `/admin/payment/payment-items/add` | Error: Template file `Admin/Payment/PaymentItems/add.php` could not be found. The following paths were searched: - `/var/www/html/templates/Admin/Paym |
| `/admin/payment/payment-items/edit/232` | Error: Template file `Admin/Payment/PaymentItems/edit.php` could not be found. The following paths were searched: - `/var/www/html/templates/Admin/Pay |
| `/admin/payment/payment-items/index` | Error: Template file `Admin/Payment/PaymentItems/index.php` could not be found. The following paths were searched: - `/var/www/html/templates/Admin/Pa |
| `/admin/payment/payment-items/view/232` | Error: Template file `Admin/Payment/PaymentItems/view.php` could not be found. The following paths were searched: - `/var/www/html/templates/Admin/Pay |
| `/admin/payment/staff-payouts/index` | Error: Element file `pagination.php` could not be found. The following paths were searched: - `/var/www/html/templates/Admin/Payment/element/paginatio |
| `/admin/store/order-items/add` | Error: Template file `Admin/Store/OrderItems/add.php` could not be found. The following paths were searched: - `/var/www/html/templates/Admin/Store/Or |
| `/admin/store/order-items/edit/1` | Error: Template file `Admin/Store/OrderItems/edit.php` could not be found. The following paths were searched: - `/var/www/html/templates/Admin/Store/O |
| `/admin/store/order-items/index` | Error: Template file `Admin/Store/OrderItems/index.php` could not be found. The following paths were searched: - `/var/www/html/templates/Admin/Store/ |
| `/admin/store/order-items/view/1` | Error: Template file `Admin/Store/OrderItems/view.php` could not be found. The following paths were searched: - `/var/www/html/templates/Admin/Store/O |
| `/pages/display/2` | Error: Template file `Pages/display/2.php` could not be found. The following paths were searched: - `/var/www/html/templates/Pages/display/2.php` - `/ |
| `/pages/submit-contact` | Error: Template file `Pages/submit_contact.php` could not be found. The following paths were searched: - `/var/www/html/templates/Pages/submit_contact |

### E. find('translations') on a non-translated table — 2 failing URL(s)

| URL | Error |
|---|---|
| `/admin/store/inventory-movements/adjust/1` | Error: Unknown finder method `translations` on `App\Model\Table\StoreProductVariantsTable`. |
| `/admin/store/product-variants/edit/1` | Error: Unknown finder method `translations` on `App\Model\Table\StoreProductVariantsTable`. |

### F. Entity missing TranslateTrait — 4 failing URL(s)

| URL | Error |
|---|---|
| `/admin/cms/media-item-types/add` | Error: Call to undefined method App\Model\Entity\CmsMediaItemType::translation() |
| `/admin/cms/media-item-types/edit/1` | Error: Call to undefined method App\Model\Entity\CmsMediaItemType::translation() |
| `/admin/swim/event-types/add` | Error: Call to undefined method App\Model\Entity\SwimEventType::translation() |
| `/admin/swim/event-types/edit/1` | Error: Call to undefined method App\Model\Entity\SwimEventType::translation() |

### G. Controller for a table that no longer exists — 4 failing URL(s)

| URL | Error |
|---|---|
| `/admin/payment/paypal-payments/add` | Error: Could not describe columns on `payers` |
| `/admin/payment/paypal-payments/edit/53b1a588-c3fc-4cba-b862-e956c0a80164` | Error: Could not describe columns on `payers` |
| `/admin/payment/paypal-payments/index` | Error: Could not describe columns on `payers` |
| `/admin/payment/paypal-payments/view/53b1a588-c3fc-4cba-b862-e956c0a80164` | Error: Could not describe columns on `payers` |

### H. Individually distinct — 2 failing URL(s)

| URL | Error |
|---|---|
| `/admin/store/orders/index` | Error: date(): Argument #1 ($format) must be of type string, App\Model\Entity\StoreOrder given |
| `/admin/widget-templates/edit/1` | Error: Call to a member function build() on null |

---

## Notes per family

### A / B — association names

The tables define the renamed association; the controller asks for the old name.
Each row below is a one-word mismatch:

| Asked for | Table | Almost certainly wants |
|---|---|---|
| `Awards` | `ClubAwardRecipientsTable` | `ClubAwards` |
| `Committees` | `ClubCommitteeMembersTable` | `ClubCommittees` |
| `Committees` | `ClubCommitteeObjectivesTable` | `ClubCommittees` |
| `Events` | `ClubEventParticipantsTable` | `ClubEvents` |
| `Meets` | `MeetEventCombosTable` | association not defined at all |
| `MeetSwimmers` | `MeetRegistrationEventCombosTable` | via `MeetSwimmerRegistrations` |
| `MeetSwimmers` | `MeetRegistrationEventsTable` | via `MeetSwimmerRegistrations` |
| `MeetEvents` | `MeetSessionEventsTable` | `MeetSessionEvents` / `SwimEvents` |
| `Genders` | `MeetSwimmersTable` | `SwimGenders` |
| `SwimStrokes` | `SwimEvents` | via `SwimEventDefinitions` |
| `MeetRegistrationEvents` | `MeetSwimmers` | via `MeetSwimmerRegistrations` |

Two shapes are mixed here, and they need different fixes. Where the target is
simply renamed (`Awards` → `ClubAwards`) it is a rename in the controller. Where
the relationship is now indirect (`MeetSwimmers` is reachable only *through*
`MeetSwimmerRegistrations`) the query needs restructuring, not renaming — and
whoever fixes it should check the intent, not just make the error go away.

### C — columns that no longer exist

| Column referenced | URL |
|---|---|
| `CommitteeObjectives.id` | `/admin/club/committee-objectives/view/1` |
| `ExpenseTypes.id` | `/admin/club/expense-types/view/1` |
| `RevenueTypes.id` | `/admin/club/revenue-types/view/1` |
| `WorkoutTypes.id` | `/admin/club/workout-types/view/1` |
| `Meets.course_id` | `/admin/swim/courses/view/1` |
| `ClubExecutives.club_role_id` | `/admin/club/executive-roles/view/1` |

The first four are stale **aliases** — the table is `ClubExpenseTypes` so the
alias is `ClubExpenseTypes`, not `ExpenseTypes`. The last two look like genuine
column renames (`Meets.swim_course_id`, and whatever replaced
`ClubExecutives.club_role_id`), so confirm against the schema before editing.

### D — templates that were never created

Four CRUD screens have controllers and routes but no templates at all:

- `Admin/Payment/PaymentItems/` — index, view, add, edit
- `Admin/Store/OrderItems/` — index, view, add, edit

Both are child/junction tables. It is worth asking whether these screens should
exist rather than writing eight templates: payment items and order items are
normally viewed inside their parent payment/order, and both parents already have
working views. If they are not wanted, removing the controllers is the smaller
change and removes the dead routes.

The remaining three are separate cases:

- `element/pagination.php` — missing element, breaks
  `/admin/payment/staff-payouts/index`. Other index screens paginate without it,
  so this is likely a stray reference rather than a missing shared partial.
- `Pages/display/2.php` — `/pages/display/*` is CakePHP's stock static-page
  action. It has no matching file; if static pages are unused, the route can go.
- `Pages/submit_contact.php` — `submitContact` renders instead of redirecting.
  A POST-only endpoint that renders a template it does not have; probably wants
  `allowMethod('post')` and a redirect.

### E — `find('translations')` on a table without TranslateBehavior

**This corrects something I reported earlier.** When fixing the store product
page I swept for this pattern and reported no further occurrences. That sweep was
wrong: its regex only matched a single-line closure form, so it missed these two.

- `src/Controller/Admin/Store/InventoryMovementsController.php:32` — inside a
  `'StoreProductVariants' => function ($q) { return $q->find('translations')… }`
  contain. **Identical** to the bug already fixed in `ProductsController::view()`.
- `src/Controller/Admin/Store/ProductVariantsController.php:70` —
  `$this->StoreProductVariants->find('translations')` called directly on the table.

Both break `/admin/store/inventory-movements/adjust/{id}` and
`/admin/store/product-variants/edit/{id}`. `StoreProductVariants` briefly carried
TranslateBehavior for a `color` field; both the column and the behavior were
removed in `6334abc3` (2026-04-20) and these calls were left behind.

The other `find('translations')` calls in those two files are on `StoreProducts`
and `StoreInventoryMovementReasons`, which *are* translated, and are correct.

### F — entity missing `TranslateTrait`

`SwimEventType` and `CmsMediaItemType` entities are called with `->translation()`,
which `TranslateTrait` provides. Their tables have TranslateBehavior but the
entity classes do not use the trait. Affects the add and edit screens for both.

### G — controller for a table that no longer exists

`/admin/payment/paypal-payments/*` fails with `Could not describe columns on
'payers'`. `PaypalPaymentsTable` associates a `payers` table that is not in the
schema — a leftover from the legacy PayPal import. All four actions fail. Most
likely this whole controller should be removed.

### H — one-off bugs

- `/admin/store/orders/index` — `date(): Argument #1 ($format) must be of type
  string, App\Model\Entity\StoreOrder given`. A `date()` call in the template has
  its arguments the wrong way round, or is being handed the entity instead of a
  field. A real template bug, unrelated to renames.
- `/admin/widget-templates/edit/1` — `Call to a member function build() on null`.
  Something expected to be an object is null; needs a look at the action.

---

## Coverage gaps — what this sweep does *not* prove

Being explicit, because "249 of 543 templates rendered" is easy to over-read.

- **43 actions returned 404** because no record matched the id supplied. Those
  actions and their templates were never exercised and could still be broken.
- **294 templates never rendered.** By area: 128 under `Admin/`, 81 `element/`
  partials, 18 `Users/`, 18 bake templates under `plugin/`, plus layouts, email
  bodies and error pages. Elements only render when their host page does; email
  bodies are not reachable by GET at all.
- **POST-only paths were deliberately skipped**, so every form *submission*
  handler, wizard step transition, delete and AJAX mutation is untested here.
  That is a large surface, and the store bugs found this week were on exactly
  such paths.
- **A 200 means "rendered without throwing"** — not that the page is correct.
  Wrong data, empty sections and broken layout all return 200.
- The rendered count is marginally conservative: a handful of templates are
  reported by the view under a camelCase name (`Admin/Settings/editToken`) where
  the file on disk is underscored (`edit_token.php`), so they did render but are
  counted as un-rendered. Three such cases were spotted; the real figure is 249+.

## Reproducing

The sweep command was a scratch tool and has been removed. It dispatched
`GET` per action through `Cake\Http\Server` with a superuser written to the
session, batched across processes (386 boots in one process exhausts memory), and
diffed table row counts before and after. Worth rebuilding as a permanent
smoke-test if we want this in CI — a 500 on any admin index would then be caught
at commit time rather than four months later.

---

# Resolution log

Re-running the identical sweep after the fixes: **314 targets, 234× 200, 13× 302,
45× 404 (no matching record), 20× 405 (POST-only), 0× 500.** Row drift: none.

## Corrections to this audit

Two findings were **not** production bugs, and no code was changed for them:

- `/pages/display/2` and `/pages/submit-contact`. Both route to
  `PagesController::display()` via `connect('/pages/*', 'Pages::display')`, which
  re-throws `MissingTemplateException` **only when `debug` is true** and converts
  it to a 404 otherwise. The sweep ran with debug on to capture exception
  messages, so these surfaced as 500s. Verified directly: with debug off both
  return **404**, and `/pages/home` returns 200. `/pages/display/2` was also an
  artifact of the harness supplying an id to an action that takes a page path.

A third item in the original audit was wrong in the opposite direction: the
`find('translations')` correction (family E) was itself the correction of an
earlier bad claim, and the sweep confirmed both sites were real.

## A / B — associations

| Fix | Where |
|---|---|
| `Awards` → `ClubAwards` | AwardRecipientsController (2) |
| `Committees` → `ClubCommittees` | CommitteeMembersController, CommitteeObjectivesController (2 each) |
| `Events` → `ClubEvents` | EventParticipantsController (2) |
| `Genders` → `SwimGenders` | Meet/SwimmersController (2) |
| `contain(['Meets'])` → `['MeetSessions' => ['Meets']]` | EventCombosController + its view template |
| `contain(['MeetSwimmers'])` → `['MeetSwimmerRegistrations' => ['MeetSwimmers']]` | RegistrationEvents, RegistrationEventCombos |
| `SwimEvents => ['SwimStrokes','SwimCourses']` → `['SwimEventDefinitions' => ['SwimStrokes']]` | SessionEventsController, RegistrationEventsController |
| `->Meets->` / `->MeetSwimmers->` / `->MeetEvents->` in `add`/`edit` dropdowns → `fetchTable(...)` | the four Meet controllers (2 each) |

`MeetSwimmers::view()` also had a dead panel: the template iterated
`$meetSwimmer->meet_swimmer_events`, an association that no longer exists, so the
"Event Entries" card silently never rendered. The controller now contains the
entries through `MeetSwimmerRegistrations` and flattens them into `$eventEntries`,
and `SwimGenders` was added because the view renders the gender name. Verified
with a temporary swimmer inside a rolled-back transaction: 200, gender renders.

`Admin/Meet/SessionEvents/{add,edit}.php` posted `meet_event_id`; the column is
`swim_event_id`. Corrected — that form could never have saved.

## C — foreign keys and column aliases

Stale table aliases in `where()` (4 controllers, 2 calls each):
`CommitteeObjectives.id`→`ClubCommitteeObjectives.id`, and the same shape for
`ExpenseTypes`, `RevenueTypes`, `WorkoutTypes`.

Wrong `foreignKey` on associations — these are worse than the aliases because they
also break `dependent` cascades on delete:

| Table | Association | Was | Is |
|---|---|---|---|
| `SwimCourses` | `Meets` | `course_id` | `swim_course_id` |
| `SwimCourses` | `Places` | `course_id` (hasMany) | now `belongsToMany` through `PlacesSwimCourses` |
| `SwimCourses` | `SwimEvents` | `course_id` | **removed** — no course column exists |
| `ClubExecutiveRoles` | `ClubExecutives` | `club_role_id` | `club_executive_role_id` |
| `ClubCommitteeObjectives` | `ClubEvents` | `committee_objective_id` | `club_committee_objective_id` |
| `MeetEventCombos` | `MeetRegistrationEventCombos` | `combo_id` | `meet_event_combo_id` |

The last one had `dependent => true`, so deleting a combo would have failed too.

**These were found by audit, not by chasing 500s.** Every declared `hasMany`/
`hasOne` foreign key (116 of them) was checked against `information_schema`. Worth
repeating after any future rename — it is a single query.

## D — missing templates

Three controllers had **no templates at all and nothing anywhere linking to
them** — bake leftovers with no UI entry point. They were deleted rather than
writing eight templates for screens whose parents already display the same data:

- `Admin/Payment/PaymentItemsController`
- `Admin/Store/OrderItemsController`
- `Admin/Payment/PaypalPaymentsController`

**This is the one judgment call.** The underlying tables are untouched and are
still used elsewhere; only the CRUD controllers went. `git revert` restores them
if those screens were planned.

`element('pagination')` did not exist and was referenced by exactly one template.
`ListHelper` already renders a pagination bar for its own tables, so it gained a
public `paginationBar()` and StaffPayouts calls that — reusing the shared control
instead of duplicating markup.

## F — entity traits

`SwimEventType` and `CmsMediaItemType` were bare `Entity` subclasses.
`element/translation-row.php` calls `$entity->translation($locale)`, which
`TranslateTrait` provides, and both tables translate `name`. Trait added.

*(An initial assumption that their empty `_accessible` also blocked saving was
wrong — `Cake\ORM\Entity` defaults to `['*' => true]`. No change was needed.)*

## G — PayPal

`PaypalPaymentsTable` declared **ten** associations and **eight** `existsIn` rules
against tables that have never existed (`payers`, `receivers`, `auths`, `txns`,
`cases`, …). Bake generated a `belongsTo` for every `*_id` column, but these are
PayPal's own opaque identifier strings — `payer_id` is `QYKP5JLWV99JS`, a
`varchar(13)`. All twenty declarations removed.

The table keeps its 166 legacy rows and is now safe to query; only the unreachable
controller was deleted.

## H — one-offs

`/admin/store/orders/index` threw
`date(): Argument #1 ($format) must be of type string, StoreOrder given`.
`ListHelper` treated the `format` option as a callback whenever `is_callable()`
said so — and `'date'` *is* a PHP built-in, so it called `date($entity)`. Two
fixes: a string `format` is now always a format **name**, never a callable (the
same trap awaited `'time'`, `'trim'`, `'count'`), and `date`/`datetime` are now
real formats rendered through `i18nFormat` per the project's date convention.
Verified: the column renders `Jan 3, 2014` across 89 real orders.

`/admin/widget-templates/edit` threw `Call to a member function build() on null` —
`$this->Url` is a **View** helper and is null on a controller. Six call sites
across four controllers were using it. All now use `Router::url()`.

**Four of those six were in the storefront checkout and group-order payment
flows**, which the GET-only sweep never reached because they are POST paths. They
would have thrown the same fatal. That is the clearest illustration of this
audit's main blind spot.

---

# The smoke test

`bin/cake smoke_test` (or `composer smoke`) is the permanent version of the sweep
that produced this audit. It exists so the next rename does not leave screens
broken for months.

```
bin/cake smoke_test                    # all actions; non-zero exit on any 5xx
bin/cake smoke_test --debug            # include the exception behind each failure
bin/cake smoke_test --url /admin/...    # one URL
bin/cake smoke_test --json out.json    # machine-readable results
bin/cake smoke_test --list             # show the targets without running them
```

It discovers every public controller action by reflection, substitutes real
primary keys from the database for action parameters, and dispatches a GET
through the full middleware stack as an active superuser.

**Read-only by construction.** GET only; action names suggesting mutation are
skipped outright, so a missing `allowMethod()` guard cannot cause a write; and
table row counts are compared before and after, with any drift failing the run.

**Interpreting the output.** `404` means no record matched the id supplied — the
action was not exercised, not that it is broken. `405` is a POST-only action
correctly refusing GET. Only `5xx` and `ERR` fail the run.

**`debug` is off by default, deliberately.** Several actions re-throw
`MissingTemplateException` when debug is on and return 404 otherwise, so running
with debug on reports failures that do not exist in production — that is exactly
what produced two false findings in this audit. `--debug` also uses far more
memory, so it runs in smaller worker slices.

**Two implementation notes** worth knowing before changing it:

- Each request constructs a fresh `Application`, because `Server::run()`
  bootstraps the app and bootstrapping twice in one process re-loads plugins and
  throws. That leaks, so the run is split across worker subprocesses; a worker
  that dies is recorded as a failure rather than silently reducing coverage.
- Workers return their slice via a temp **file**, not stdout. PHP warnings — for
  instance the unwritable `logs/` directory in the dev container — are printed to
  stdout and would corrupt the JSON.

**What it does not cover.** POST paths: form submissions, wizard steps, deletes
and AJAX mutations are all skipped by design. That is a large surface, and the
`$this->Url` fatal in the storefront checkout was found by reading, not by this
tool. A 200 also only means the page did not throw, not that it is correct.
