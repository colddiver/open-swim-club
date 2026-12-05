# MSO swimmer matching + club-record eligibility

Working spec for automating the *initial* member ↔ MSO swimmer association, and for
keeping times swum for another club out of the club record board.

Background on the existing integration: `src/Service/Swim/MsoService.php` and the `swim-time-services` help topic.

## Architecture, revised after probing the service (15 Aug 2026)

The original plan swept members one search at a time. Two endpoints nobody was using
make that unnecessary:

- **`seasonPoints.php?ClubID=&year=&gender=`** — the club's swimmers for a season, with
  age. **Two requests a season** replaces one search per member. Age + season year
  implies a birth year, so the match corroborates itself. Not a register: built from
  placements, and MSO's own note excludes time trials, ASG and club meets, and awards
  nothing for prelims.
- **`teamResultsFromMeet.php?MeetID=&ClubID=`** — every one of a club's results at a
  meet in **one request**, against one per swimmer per meet. Swimmer, event
  (`M 45-49 100 Fly`), time, placement, status; individual and relay tables.

**It is not a superset.** The club page carries **no split times** and no course marker;
only the per-swimmer `processMeet.php` does. So the design is two-tier: cheap breadth
first, then a targeted depth pass for splits, gated by `swim_time_entries.splits_fetched`
so it never re-reads a page. Verified on meet 1339: 33 results in one request with no
splits, then one more request added the 4 real split rows, and a third run made no
requests at all.

Discovery of *which* meets to ask about costs one request per linked swimmer:
`processSwimmer.php` (MEETS ATTENDED) returned **47 MeetIDs** for one swimmer, each with
the club code they wore.

## Club identity

| | |
|---|---|
| MSO club | *the club's name on MSO* |
| MSO `ClubID` | `<club id>` |
| Club code on entries | `RAC` (an example) |

MSO's database is national, not Ontario-only — it holds the Quebec and New Brunswick
clubs too.

## What already works (do not rebuild)

- **Per-meet club code, end to end.** `MsoService::parseMeetList()` reads the club cell
  per meet; all three fetch paths preserve it via `ParsedMeet::$clubCode` into
  `swim_time_entries.club_code`. The data needed for record eligibility is already
  being collected — nothing reads it.
- **Personal bests are already correct.** `SwimmerStats` filters on `is_valid` only, so
  other-club times count toward a swimmer's profile. This is the desired behaviour;
  leave it alone.
- **Bulk re-fetch** for already-linked swimmers ("Fetch All", import-review Services tab).
- `user_swim_services` is unique on (user, service, external_id) — multiple identities
  per member are already representable.

## Measurements behind the design

Taken against live MSO pages and the club's `users` rows, a few hundred (all have `date_of_birth` and
`swim_gender_id`).

- Club ranking pages name **85 distinct swimmers** who have scored for the club over two decades.
  Cross-matched on accent-folded first+last: **51 exact**, 45 surname-only, 256 no match.
- The 45 surname-only rows are **family members, not the same swimmer** (a member
  and the roster's relatives sharing her surname). Never auto-link on
  a surname alone.
- Ranking rows carry age + meet date, so MSO implies a birth year. Checked on 12 of the
  exact matches: **12 of 12 agreed exactly** with `users.date_of_birth`.
- Of 18 sampled members with no roster match: 13 have **no MSO presence at all**, 1 was a
  single exact hit with the club's own code (auto-linkable, and *not* on the ranking roster — so
  both discovery paths are needed), 4 were single exact hits under another club code
  (`UNNA`, `OCM`) — genuinely ambiguous, human review.
- **Members really do have other-club times:** one member had 44 meets for us + 3 for another
  club; another 33 + 2; another 4 + 1. Reverse case: a swimmer
  registered with another club today but has a meet swum for us — which is why eligibility
  must key off the *per-meet* code, not the swimmer's current club.
- **The autosuggest caps at 50 results.** Surname-only queries truncate silently. Query
  `First Last`, which returned exactly one hit in every case tested.

## Defects found along the way

**Time unit was inconsistent across the column.** `swim_time_entries.time` is
centiseconds everywhere — `MsoService::parseTime()` returns `secs * 100 + hundredths`,
and both the records board and `SwimmerStats::fmtTime()` read it that way. Two places
disagreed:

- `SwimTimeEntry::_formatMs()` divided by 10 as though the value were milliseconds, so
  it rendered a 31.00 s swim as `3.10`. Unused by any template, which is why nobody hit
  it. Renamed to `_formatCentiseconds()` and corrected.
- `SeasonPracticesController` stored `$totalTime * 10` with the comment "cs → ms (entity
  _formatMs expects ms)" — writing practice times, and their splits, at ten times the
  value of every imported time in the same column. Nothing reads them yet, so this was
  dormant rather than visible. Corrected to store centiseconds. **If prod holds any
  practice-derived entries they are 10× too large and need a one-off correction** —
  `SELECT COUNT(*) FROM swim_time_entries WHERE practice_id IS NOT NULL` says whether
  that applies.

## Known defect in the search path

MSO answers a failed search with `>>> NO MATCHES <<<,0`. `parseSuggestionEntry()`
accepts it because `ctype_digit('0')` is true, so the UI offers a linkable swimmer named
`NO MATCHES <<<` with external id `0`. Verified against the running service.

## Schema

```sql
-- Part 1: which club(s) are ours. A table, not site_settings keys: a club can have
-- more than one code over its life, each service has its own namespace, and an admin
-- needs to add "count this code as ours too" without a deploy.
CREATE TABLE swim_service_clubs (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  service_identifier VARCHAR(50)  NOT NULL,   -- 'mso'
  club_code          VARCHAR(20)  NOT NULL,   -- 'RAC'
  external_club_id   VARCHAR(100) NULL,       -- '<club id>'
  club_name          VARCHAR(200) NULL,
  is_own_club        TINYINT(1)   NOT NULL DEFAULT 0,
  created            DATETIME NOT NULL,
  modified           DATETIME NOT NULL,
  UNIQUE KEY uq_ssc_service_code (service_identifier, club_code)
);
-- Migration seeds mso / <code> / <club id> with is_own_club = 1, carrying over the existing
-- swim.mso.club_id and swim.mso.club_name settings if present.

-- Part 2: eligibility per entry. counts_for_club_records is the *resolved* answer so
-- the record board's single sweep stays a single sweep (one added AND, no subquery).
ALTER TABLE swim_time_entries
  ADD counts_for_club_records TINYINT(1) NOT NULL DEFAULT 1,
  ADD club_records_locked     TINYINT(1) NOT NULL DEFAULT 0,
  ADD KEY idx_ste_club_records (counts_for_club_records);

-- Part 3: candidates awaiting a decision, and a memory of what was already asked.
CREATE TABLE swim_swimmer_match_candidates (
  id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id             CHAR(36)     NOT NULL,
  service_identifier  VARCHAR(50)  NOT NULL,
  external_id         VARCHAR(100) NOT NULL,
  display_name        VARCHAR(200) NULL,
  external_club_code  VARCHAR(20)  NULL,
  score               INT          NOT NULL DEFAULT 0,
  confidence          VARCHAR(10)  NOT NULL,  -- auto | review | weak
  name_match_kind     VARCHAR(20)  NOT NULL,  -- exact | initial | compound | fuzzy
  birth_year_external SMALLINT     NULL,
  signals             TEXT         NULL,      -- JSON, shown to the reviewer
  status              VARCHAR(12)  NOT NULL DEFAULT 'pending',
                                              -- pending | confirmed | rejected | superseded
  reviewed_by         CHAR(36)     NULL,
  reviewed_at         DATETIME     NULL,
  created             DATETIME NOT NULL,
  modified            DATETIME NOT NULL,
  UNIQUE KEY uq_ssmc_identity (user_id, service_identifier, external_id),
  KEY idx_ssmc_status (status, confidence)
);

CREATE TABLE swim_swimmer_scans (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id            CHAR(36)     NOT NULL,
  service_identifier VARCHAR(50)  NOT NULL,
  last_scanned_at    DATETIME     NOT NULL,
  queries_used       VARCHAR(255) NULL,
  candidate_count    INT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_sss_user_service (user_id, service_identifier)
);

-- Provenance, so a confirmed match is never confused with a guess.
ALTER TABLE user_swim_services
  ADD match_confidence VARCHAR(10) NULL,   -- auto | review | manual
  ADD match_signals    TEXT NULL,
  ADD confirmed_by     CHAR(36) NULL,
  ADD confirmed_at     DATETIME NULL;
```

## Eligibility rule

```
eligible = club_code IS NULL              -- club practice, or a club-entered result
        OR club_code IN (own club codes)
```

A NULL code counts as ours **deliberately**: every entry predating the MSO integration
was typed in by the club, and treating those as ineligible would erase the existing
record board on the day this ships. `club_records_locked` marks an admin override so
re-derivation skips the row.

`/club-records` (`PagesController::clubRecords()`) gains `AND ste.counts_for_club_records = 1`.
`SwimmerStats` stays unfiltered. A `swim_recompute_club_records` command re-derives
unlocked rows after the own-club code list changes.

## Matcher signals

In order of weight. Auto-confirm requires exact name + single candidate + gender
consistent + no birth-year conflict + club affiliation confirmed + birth year positively
corroborated or roster-confirmed. Everything else is a review row.

1. **Name** — accent-folded, case-folded, hyphen/apostrophe insensitive, middle initials
   dropped (our data has names like `Louis M Example`, `Julie A. Example`). Exact = strong,
   compound-surname overlap = medium, surname-only = not a candidate.
2. **Club code equals ours** — strong.
3. **Named on our club's ranking roster** — strong, and independent of the swimmer's
   current club, so it catches members who have since moved on.
4. **Birth year agrees** with `date_of_birth` — strong; disagreement is a veto.
5. **Gender agrees** — veto on mismatch.
6. **Exactly one candidate** for the query — required for auto.

Expected split on measured data: ~51–65 auto, ~65 review, ~220 recorded absent from MSO.

## Phases

Each is independently shippable; earlier ones de-risk later ones.

1. **Club identity + record eligibility.** ✅ **Done** — migration
   `20260815140000_AddClubRecordEligibility`, `SwimServiceClubsTable` (`ownClubCodes()` /
   `isOwnClubCode()`), `SwimTimeEntriesTable::recomputeClubRecordEligibility()`,
   `bin/cake recompute_club_records [--dry-run]`, admin CRUD at
   `/admin/swim/service-clubs` (recomputes on every change), the importer resolving
   eligibility on both write paths, `AND ste.counts_for_club_records = 1` on the records
   board, and a "Swum for MNBO" marker on the profile's meet history.

   Verified with a mixed-club fixture: a 29.50 swum for MNBO stayed the swimmer's
   personal best while a slower 31.00 for the club held the club record, and flipping the
   flag moved the time on and off the board. `club_records_locked` survives a recompute.
   Fixture removed afterwards.
2. **Scraper hardening.** ✅ **Done** — NO MATCHES sentinel fixed; throttle (600 ms
   minimum interval), 3 attempts with widening backoff, and response caching (30 days for
   a finished meet's results) in `MsoService::get()`; `fetchClubRoster()` and
   `fetchClubMeetResults()` behind `supportsClubRoster()` / `supportsClubMeetResults()`.
   Also fixed: `searchClubs()` referenced `ParsedClub` without importing it and fatalled on
   first use, and the distance/stroke extractors only accepted `100m Fly`, not the
   `100 Fly` the club pages use. Collapsing the triplicated fetch-and-compose loop is
   **still outstanding**.
3. **Matcher + sweep.** ✅ **Superseded** — the roster endpoint makes the candidate and
   scan tables unnecessary. `/admin/swim/club-roster` reads the season roster (two
   requests, cached), pairs each name with a member by folded name, checks the implied
   birth year against `date_of_birth`, and offers a one-request Link for the unambiguous
   ones. There is nothing to "remember not to re-ask" because the roster *is* the
   shortlist — the ~220 members with no service presence are never queried at all.

   `normalizeSwimmerName()` folds both name orders, accents, hyphens and middle initials
   ("Lefevre-Hart, Danielle" ≡ "Danielle Lefevre Hart") without collapsing distinct family
   members. The Link action refuses anything that is not an exact name match — it
   correctly declines "Claire Moreau-Dupont" for "Claire DuPont".
4. **Admin screens.** ✅ **Done** — `/admin/swim/services` (per-service and member-fetch
   switches), `/admin/swim/service-clubs` (own-club codes), `/admin/swim/club-roster`
   (season roster review), and an **Import Results** tab on each meet at
   `/admin/swim/meet-import/{meetId}`: link the meet, see every swimmer in our club's
   results with a pre-selected member where unambiguous, import, then fetch splits as a
   separate step. Link provenance columns on `user_swim_services` are **still
   outstanding**.
5. **Coverage.** New routes into `smoke_test`, French strings into the catalogue, matcher
   unit tests over the real ambiguous cases above, notes in the integration docs.

## Prerequisite found the hard way

`swim_age_groups` had **never been populated**. `swim_time_entries.swim_age_group_id` is
NOT NULL with a foreign key, so every path that records a time was silently dropping
everything: the importer skips a result whose band it cannot resolve, and the timekeeper
sheet falls back to id 1, which did not exist. The same import went from 33 skipped to 33
imported once bands existed.

**Bands must come from the UI, never a migration.** They are a club's own convention —
masters swim five-year bands from 18, age-group clubs use single years — so seeding one
set would impose it on every install. `/admin/swim/age-groups` generates either style
(`masters` with a configurable start and increment, `youth` per-year rows) or takes them
one at a time. A `SeedSwimAgeGroups` migration was written and then removed for exactly
this reason; `AdminSetupChecks` warns when the table is empty instead.

This is also why the importer now reports skips as unmapped / unresolved / duplicate —
"nothing imported" had more than one cause and only one of them was harmless.

## Still outstanding

- Collapse the fetch-and-compose loop duplicated in `UsersController`,
  `CoachingController` and `ImportReviewController` (a fourth copy was avoided, not
  removed).
- Provenance columns on `user_swim_services` (`match_confidence`, `confirmed_by`, …).
- Meet **discovery** is manual: the admin types the MeetID. The per-swimmer
  meets-attended page yields 47 MeetIDs in one request, so a "find meets we have not
  imported" sweep is cheap to add.
- Unit tests over the ambiguous cases (they are currently verified by hand).

## Open decisions

- **Should the sweep link on its own?** Recommended: yes, behind an explicit
  `--auto-confirm`, only for the three-signals-agreeing tier. Otherwise 51 members each
  need a click. Flag defaults to off either way.
- **Import other-club times at all?** Assumed yes, flagged ineligible — as specified. It
  does mean the record board and a swimmer's profile will legitimately disagree about
  their best 50 free; the profile marker exists to explain that.
- **Pre-integration entries with no club code** are assumed ours. If one was in fact
  swum for another club it needs the override flag — the data cannot say.
