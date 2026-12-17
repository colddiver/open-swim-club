<?php
declare(strict_types=1);

namespace App\Service\Swim;

use App\Lib\SwimTime;
use App\Service\Swim\Dto\ParsedClub;
use App\Service\Swim\Dto\ParsedClubMeetResults;
use App\Service\Swim\Dto\ParsedClubRosterEntry;
use App\Service\Swim\Dto\ParsedMeet;
use App\Service\Swim\Dto\ParsedRecord;
use App\Service\Swim\Dto\ParsedSplit;
use App\Service\Swim\Dto\ParsedSwimmer;
use App\Service\Swim\Dto\ParsedTimeEntry;
use App\Utility\MsoStringCleaner;
use Cake\Cache\Cache;
use DateTimeImmutable;
use DateTimeInterface;
use RuntimeException;

/**
 * Masters Swimming Ontario (MSO) service.
 *
 * All endpoints live under ms.mastersswimmingontario.ca (not www).
 *
 * Autosuggest:  GET /apps/autoSuggest/swimmerNameData.php?PartName=<query>
 *               Pipe-delimited XML: <listdata>entry1|entry2|…</listdata>
 *               Each entry: "smith> First (Pref) Last MSOId (CLUB),swimrankingsId"
 *               We store swimrankingsId as externalId (stable numeric ID).
 *
 * Meet list:    GET /web/stats/swimmer/processSwimmer.php?year=ALL&swimstroke=ALL&meet=ALL&SwimmerID=<id>&swimmerstats=MEETS+ATTENDED
 *               HTML — table.shadow, 3 cells per row: club | meet (hidden MeetID input) | date
 *
 * Meet results: GET /web/stats/meets/processMeet.php?swimmer=<id>&agegroup=ALL&swimstroke=ALL&MeetID=<id>
 *               HTML — table.shadow, rows have class="row", event context from heading rows
 */
class MsoService implements SwimServiceInterface
{
    private const BASE_URL     = 'https://ms.mastersswimmingontario.ca';
    private const SUGGEST_URL  = self::BASE_URL . '/apps/autoSuggest/swimmerNameData.php';
    private const SWIMMER_URL  = self::BASE_URL . '/web/stats/swimmer/processSwimmer.php';
    private const MEET_URL     = self::BASE_URL . '/web/stats/meets/processMeet.php';
    private const RECORDS_URL  = self::BASE_URL . '/web/records_indiv.php';
    private const CLUB_URL     = self::BASE_URL . '/web/stats/club/clubStats.php';
    private const POINTS_URL    = self::BASE_URL . '/web/stats/club/seasonPoints.php';
    private const TEAM_MEET_URL = self::BASE_URL . '/web/stats/meets/teamResultsFromMeet.php';

    /** Minimum gap between requests, so a sweep of hundreds stays polite. */
    private const MIN_REQUEST_INTERVAL_US = 600_000;

    /** Attempts per request, with a widening pause between them. */
    private const MAX_ATTEMPTS = 3;

    /**
     * Which cache holds a response.
     *
     * Cache::write() takes a config name, not a duration, so the lifetime is chosen by
     * picking a config. CACHE_VOLATILE is for anything that can still change — a name
     * search, the season in progress. CACHE_SETTLED is for what cannot: a finished
     * meet's results, a past season's roster.
     */
    private const CACHE_VOLATILE = 'swim_short';
    private const CACHE_SETTLED  = 'swim_long';

    /** Days after a meet before its results are taken to be all there. */
    private const SETTLED_AFTER_DAYS = 7;

    /** Microtime of the last request, for the interval above. */
    private static float $lastRequestAt = 0.0;

    // MSO region definitions: region_id → [name, country, province, category]
    public const REGIONS = [
        'A' => ['name' => 'Ontario',              'country' => 'Canada', 'province' => 'Ontario',              'category' => 'Masters'],
        'B' => ['name' => 'British Columbia',     'country' => 'Canada', 'province' => 'British Columbia',     'category' => 'Masters'],
        'C' => ['name' => 'Alberta',              'country' => 'Canada', 'province' => 'Alberta',              'category' => 'Masters'],
        'D' => ['name' => 'Quebec',               'country' => 'Canada', 'province' => 'Quebec',               'category' => 'Masters'],
        'E' => ['name' => 'Nova Scotia',          'country' => 'Canada', 'province' => 'Nova Scotia',          'category' => 'Masters'],
        'F' => ['name' => 'New Brunswick',        'country' => 'Canada', 'province' => 'New Brunswick',        'category' => 'Masters'],
        'G' => ['name' => 'BERGER',               'country' => 'Canada', 'province' => null,                   'category' => 'Masters'],
        'I' => ['name' => 'Manitoba',             'country' => 'Canada', 'province' => 'Manitoba',             'category' => 'Masters'],
        'J' => ['name' => 'Newfoundland',         'country' => 'Canada', 'province' => 'Newfoundland',         'category' => 'Masters'],
        'K' => ['name' => 'Prince Edward Island', 'country' => 'Canada', 'province' => 'Prince Edward Island', 'category' => 'Masters'],
        'L' => ['name' => 'Saskatchewan',         'country' => 'Canada', 'province' => 'Saskatchewan',         'category' => 'Masters'],
    ];

    public function getIdentifier(): string
    {
        return 'mso';
    }

    // ── Swimmer search ───────────────────────────────────────────────────────

    /** @return ParsedSwimmer[] */
    public function searchSwimmers(string $query): array
    {
        // The autosuggest index is ASCII: "Françoise Delorme" and "Émile Vautrin"
        // both return no matches, while the folded spellings return exactly one each --
        // and the names come back correctly accented. So the query is folded and the
        // results are not. Club search is left alone: clubStats.php does match accented
        // text, and folding there changes which clubs come back.
        $xml = $this->get(self::SUGGEST_URL, ['PartName' => $this->foldForSearch($query)]);

        return $this->parseSuggestions($xml);
    }

    /**
     * A name reduced to ASCII for services that cannot match accented characters.
     *
     * Apostrophes and hyphens survive — they are part of the name as the service holds
     * it, and only the diacritics are the problem.
     */
    private function foldForSearch(string $query): string
    {
        $folded = \Cake\Utility\Text::transliterate(trim($query));

        // Anything transliteration could not map is dropped rather than sent as a byte
        // the service will not match either.
        return trim(preg_replace('/[^\x20-\x7E]/', '', $folded) ?? '');
    }

    /** @return ParsedMeet[] */
    public function fetchMeets(string $externalId): array
    {
        $html = $this->get(self::SWIMMER_URL, [
            'year'         => 'ALL',
            'swimstroke'   => 'ALL',
            'meet'         => 'ALL',
            'SwimmerID'    => $externalId,
            'swimmerstats' => 'MEETS ATTENDED',
        ]);
        return $this->parseMeetList($html);
    }

    public function fetchMeet(string $externalSwimmerId, string $externalMeetId): ParsedMeet
    {
        $html = $this->get(self::MEET_URL, [
            'swimmer'    => $externalSwimmerId,
            'agegroup'   => 'ALL',
            'swimstroke' => 'ALL',
            'MeetID'     => $externalMeetId,
        ]);
        return $this->parseMeetResults($html, $externalMeetId, $externalSwimmerId);
    }

    // ── Autosuggest parser ───────────────────────────────────────────────────

    /**
     * Parses the pipe-delimited XML response from /apps/autoSuggest/swimmerNameData.php.
     *
     * Response format (inside <listdata>…</listdata>, entries separated by |):
     *   smith> Melissa (Melissa) Auchincloss-Smith 126004832 (DAM),1367108
     *
     * Each entry: <prefix>> firstName (preferredName) lastName MSOId (club),swimrankingsId
     * We use swimrankingsId (last segment after comma) as the stable external ID.
     *
     * @return ParsedSwimmer[]
     */
    private function parseSuggestions(string $xml): array
    {
        // Strip XML declaration and listdata tags
        $payload = preg_replace('/<\?xml[^>]*\?>/', '', $xml);
        $payload = preg_replace('/<\/?listdata>/', '', $payload ?? '');
        $payload = trim($payload ?? '');

        if ($payload === '') {
            return [];
        }

        $swimmers = [];
        foreach (explode('|', $payload) as $entry) {
            $entry = trim($entry);
            if ($entry === '') continue;

            $swimmer = $this->parseSuggestionEntry($entry);
            if ($swimmer !== null) {
                $swimmers[] = $swimmer;
            }
        }

        return $swimmers;
    }

    private function parseSuggestionEntry(string $entry): ?ParsedSwimmer
    {
        // A search with no hits answers "<query>>>> NO MATCHES <<<,0". The trailing 0
        // is a digit, so without this the entry parses as a swimmer named
        // "NO MATCHES <<<" with external id 0 — which the UI will happily link.
        if (str_contains($entry, 'NO MATCHES')) return null;

        // swimrankingsId is everything after the last comma
        $lastComma = strrpos($entry, ',');
        if ($lastComma === false) return null;
        if (trim(substr($entry, $lastComma + 1)) === '0') return null;

        $label = trim(substr($entry, 0, $lastComma));
        $srId  = trim(substr($entry, $lastComma + 1));

        if ($srId === '' || !ctype_digit($srId)) return null;

        // Drop search prefix "smith> " if present
        if (($arrowPos = strpos($label, '> ')) !== false) {
            $label = substr($label, $arrowPos + 2);
        }

        $label = MsoStringCleaner::repair($label);

        // Try regex: firstName (preferredName) lastName MSOId (club)
        if (preg_match('/^(\S+)\s+\(\S+\)\s+(.+?)\s+\S+\s+\((\w+)\)$/', $label, $m)) {
            $firstName = MsoStringCleaner::repair($m[1]);
            $lastName  = MsoStringCleaner::repair($m[2]);
            $club      = $m[3];
            $name      = $firstName . ' ' . $lastName;
            return new ParsedSwimmer($srId, $name, $club);
        }

        // Fallback: use full label as display name
        return new ParsedSwimmer($srId, $label, '');
    }

    // ── Meet list parser ─────────────────────────────────────────────────────

    /**
     * Parses processSwimmer.php (MEETS ATTENDED) HTML.
     *
     * Table structure (table.shadow): each row has 3 cells:
     *   [0] club — hidden <input name="ClubID">
     *   [1] meet — hidden <input name="MeetID"> + button/span with name and location
     *   [2] date string e.g. "Nov  2, 2019"
     *
     * @return ParsedMeet[]
     */
    private function parseMeetList(string $html): array
    {
        $doc   = $this->loadHtml($html);
        $meets = [];

        // Find table.shadow
        $tables = $doc->getElementsByTagName('table');
        $shadowTable = null;
        foreach ($tables as $t) {
            if ($t->getAttribute('class') === 'shadow') {
                $shadowTable = $t;
                break;
            }
        }

        if ($shadowTable === null) {
            return [];
        }

        $rows = $shadowTable->getElementsByTagName('tr');
        $first = true;
        foreach ($rows as $tr) {
            if ($first) { $first = false; continue; } // skip header row

            $cells = [];
            foreach ($tr->getElementsByTagName('td') as $td) {
                $cells[] = $td;
            }
            if (count($cells) < 3) continue;

            // Club code from cell[0] text content (e.g. "RAC")
            $clubCode = strtoupper(trim($cells[0]->textContent)) ?: null;

            // MeetID hidden input in cell[1]
            $meetId = null;
            foreach ($cells[1]->getElementsByTagName('input') as $inp) {
                if ($inp->getAttribute('name') === 'MeetID') {
                    $meetId = $inp->getAttribute('value');
                    break;
                }
            }
            if (empty($meetId)) continue;

            // Meet name from <i> inside button span; location = span text minus name
            $nameNode = null;
            foreach ($cells[1]->getElementsByTagName('i') as $i) {
                $nameNode = $i;
                break;
            }
            $officialName = $nameNode !== null ? trim($nameNode->textContent) : '';

            // Find button span for full text
            $spanText = '';
            foreach ($cells[1]->getElementsByTagName('span') as $span) {
                $spanText = trim($span->textContent);
                break;
            }
            $location = trim(str_replace($officialName, '', $spanText));

            // Date: normalise double spaces e.g. "Nov  2, 2019" → "Nov 2, 2019"
            $rawDate = trim($cells[2]->textContent);
            $rawDate = preg_replace('/\s+/', ' ', $rawDate);
            $startDate = $this->parseDate($rawDate);

            $name = MsoStringCleaner::repair($officialName !== '' ? $officialName : $spanText);
            $loc  = MsoStringCleaner::repair($location) ?: null;

            $meets[] = new ParsedMeet(
                externalId: $meetId,
                name:       $name,
                startDate:  $startDate,
                location:   $loc,
                clubCode:   $clubCode,
            );
        }

        return $meets;
    }

    // ── Meet results parser ──────────────────────────────────────────────────

    /**
     * Parses a processMeet.php HTML page for a specific swimmer.
     *
     * Row types in table.shadow:
     *  - Header rows (style contains "ivory"): detect table format (5 or 6 cols)
     *  - Spacer rows: single <td> with colspan
     *  - Event heading rows: first <td> has colspan="2" or "3", contains <b>Finals - …</b>
     *  - Result rows: class="row", 5 or 6 cells; hidden <input name="SwimmerID"> in cell[1]
     *  - Split rows: class="tinyfont" single cell after a result row
     *
     * Table formats:
     *  oldFormat5Cols:      [place, swimmer, club, finals, status]
     *  oldFormat6Cols:      [place, swimmer, club, finals, empty, status]
     *  oldFormat6ColsSplit: [place, swimmer, club, finals, 50mSplit, status]
     *  newFormat6Cols:      [place, swimmer, club, seed, finals, status]
     */
    private function parseMeetResults(string $html, string $externalMeetId, string $swimmerId): ParsedMeet
    {
        $doc = $this->loadHtml($html);

        // Extract meet name and date from page headings
        $name      = '';
        $startDate = null;
        foreach ($doc->getElementsByTagName('h1') as $h) {
            $txt = MsoStringCleaner::repair(trim($h->textContent));
            if ($txt !== '') { $name = $txt; break; }
        }
        if ($name === '') {
            foreach ($doc->getElementsByTagName('h2') as $h) {
                $txt = MsoStringCleaner::repair(trim($h->textContent));
                if ($txt !== '') { $name = $txt; break; }
            }
        }

        // Find table.shadow
        $shadowTable = null;
        foreach ($doc->getElementsByTagName('table') as $t) {
            if ($t->getAttribute('class') === 'shadow') {
                $shadowTable = $t;
                break;
            }
        }

        $entries = [];
        if ($shadowTable !== null) {
            $rows = [];
            foreach ($shadowTable->getElementsByTagName('tr') as $tr) {
                $rows[] = $tr;
            }

            $format         = 'oldFormat5Cols';
            $currentCourse  = '';
            $currentEvent   = '';
            $currentAgeGroup = '';
            $currentGender  = '';

            $rowCount = count($rows);
            for ($i = 0; $i < $rowCount; $i++) {
                $row = $rows[$i];
                $cells = [];
                foreach ($row->getElementsByTagName('td') as $td) {
                    $cells[] = $td;
                }

                // Header row (ivory) — detect format
                if (str_contains((string)$row->getAttribute('style'), 'ivory')) {
                    $headers = [];
                    foreach ($row->getElementsByTagName('th') as $th) {
                        $headers[] = strtolower(trim($th->textContent));
                    }
                    $format = $this->detectFormat($headers);
                    continue;
                }

                // Spacer row — single cell
                if (count($cells) === 1) {
                    continue;
                }

                // Event heading row — first cell has colspan="2" or "3"
                if (!empty($cells[0]) && in_array($cells[0]->getAttribute('colspan'), ['2', '3'])) {
                    $bold = null;
                    foreach ($cells[0]->getElementsByTagName('b') as $b) {
                        $bold = trim($b->textContent);
                        break;
                    }
                    if ($bold !== null && str_starts_with($bold, 'Finals')) {
                        [$course, $event, $ageGroup, $gender] = $this->parseEventHeading($bold);
                        $currentCourse   = $course;
                        $currentEvent    = $event;
                        $currentAgeGroup = $ageGroup;
                        $currentGender   = $gender;
                        if ($startDate === null && $name === '') {
                            // Nothing to extract from headings here
                        }
                    }
                    continue;
                }

                // Result row — must have class="row"
                if ($row->getAttribute('class') !== 'row') continue;
                if (count($cells) < 5 || count($cells) > 6) continue;
                if ($currentEvent === '') continue;

                // Confirm swimmer ID
                $rowSwimmer = null;
                foreach ($cells[1]->getElementsByTagName('input') as $inp) {
                    if ($inp->getAttribute('name') === 'SwimmerID') {
                        $rowSwimmer = $inp->getAttribute('value');
                        break;
                    }
                }
                if ($rowSwimmer !== $swimmerId) continue;

                $place = trim($cells[0]->textContent);

                [$finalsStr, $seedStr, $status] = $this->extractTimes($cells, $format);

                $normalizedFinals  = $this->normalizeTimeStr($finalsStr);
                // A disqualified swim may show the time it was swum in, with the reason in its own column.
                $invalidReasonCode = SwimTime::noTimeCode($normalizedFinals) ?? SwimTime::noTimeCode($status);
                $time              = $invalidReasonCode !== null ? null : $this->parseTime($normalizedFinals);
                $seedTime          = $this->parseTime($this->normalizeTimeStr($seedStr));

                // Check for split row immediately following
                $splits = [];
                if ($i + 1 < $rowCount) {
                    $nextRow   = $rows[$i + 1];
                    $nextCells = [];
                    foreach ($nextRow->getElementsByTagName('td') as $td) {
                        $nextCells[] = $td;
                    }
                    if (count($nextCells) === 1) {
                        $cellClass = $nextCells[0]->getAttribute('class');
                        $cellText  = $nextCells[0]->textContent;
                        if ($cellClass === 'tinyfont' || str_contains($cellText, 'm -') || str_contains($cellText, 'm&nbsp;-')) {
                            $splits = $this->parseSplits($cellText);
                            if (!empty($splits)) $i++;
                        }
                    }
                }

                $entries[] = new ParsedTimeEntry(
                    rawEventString:    MsoStringCleaner::repair($currentEvent),
                    course:            $currentCourse ?: 'SC',
                    time:              $time,
                    seedTime:          $seedTime,
                    place:             is_numeric($place) ? (int)$place : null,
                    distanceMetres:    $this->extractDistance($currentEvent),
                    strokeName:        $this->extractStroke($currentEvent),
                    ageGroupRaw:       $currentAgeGroup,
                    genderRaw:         $currentGender,
                    splits:            $splits,
                    invalidReasonCode: $invalidReasonCode,
                );
            }
        }

        return new ParsedMeet(
            externalId: $externalMeetId,
            name:       $name,
            startDate:  $startDate,
            location:   null,
            entries:    $entries,
        );
    }

    // ── Club search ──────────────────────────────────────────────────────────

    public function supportsClubSearch(): bool
    {
        return true;
    }

    /**
     * Searches the MSO club directory.
     *
     * GET /web/stats/club/clubStats.php?Club=<query>&ClubID=0
     *
     * Two response shapes:
     *  - Multiple matches: page contains <select name="ClubID"> with options
     *    whose value=ClubID and text="City ClubName".
     *  - Single match: page navigates directly to the club; extract ClubID from
     *    hidden <input name="ClubID"> and club name from <h2>.
     *
     * @return ParsedClub[]
     */
    public function searchClubs(string $query): array
    {
        if (trim($query) === '') return [];

        $html = $this->get(self::CLUB_URL, ['Club' => $query, 'ClubID' => '0']);
        $doc  = $this->loadHtml($html);
        $clubs = [];

        // Multi-match: <select name="ClubID">
        foreach ($doc->getElementsByTagName('select') as $sel) {
            if ($sel->getAttribute('name') !== 'ClubID') continue;
            foreach ($sel->getElementsByTagName('option') as $opt) {
                $clubId = trim($opt->getAttribute('value'));
                $text   = MsoStringCleaner::repair(trim($opt->textContent));
                if ($clubId === '' || $clubId === '0') continue;
                // Text is typically "City ClubName" — city is the first word
                $parts  = preg_split('/\s+/', $text, 2) ?: [$text];
                $city   = count($parts) > 1 ? trim($parts[0]) : null;
                $name   = trim(count($parts) > 1 ? $parts[1] : $text);
                $clubs[] = new ParsedClub($clubId, $name, $city);
            }
            return $clubs; // found the select, no need to check further
        }

        // Single match: non-zero hidden ClubID + h2 club name
        $clubId = null;
        foreach ($doc->getElementsByTagName('input') as $inp) {
            if ($inp->getAttribute('name') === 'ClubID') {
                $v = trim($inp->getAttribute('value'));
                if ($v !== '' && $v !== '0') { $clubId = $v; break; }
            }
        }
        if ($clubId !== null) {
            $name = '';
            foreach ($doc->getElementsByTagName('h2') as $h) {
                $name = MsoStringCleaner::repair(trim($h->textContent));
                if ($name !== '') break;
            }
            if ($name !== '') {
                $clubs[] = new ParsedClub($clubId, $name);
            }
        }

        return $clubs;
    }


    // ── Club roster ───────────────────────────────────────────────────────────

    public function supportsClubRoster(): bool
    {
        return true;
    }

    /**
     * The club's swimmers for one season, from the season-points table.
     *
     * Two requests — one per gender — give every swimmer who scored for the club that
     * season, with their age, which the season year turns into a birth year. That is
     * the cheap way to notice a swimmer we have not linked yet: two requests a season
     * against one name search per member.
     *
     * Not a complete register. MSO builds this from placements, and its own note says
     * meets marked Time Trial, ASG or Club are left out and prelims score nothing — so
     * a swimmer who only ever swam those, or never placed, will be missing. Treat it as
     * a strong lead, not a census, and keep the name-search path for the rest.
     *
     * @return ParsedClubRosterEntry[]
     */
    public function fetchClubRoster(string $externalClubId, int $year): array
    {
        $roster = [];

        // A season that has finished cannot change, so it is held for a year rather than
        // an hour. Only the current season is re-read, which is what makes reviewing every
        // season bearable: 26 years is 52 requests the first time and 2 after that.
        $cache = $year < (int)date('Y') ? self::CACHE_SETTLED : self::CACHE_VOLATILE;

        foreach (['F' => 'W', 'M' => 'M'] as $param => $gender) {
            $html = $this->get(self::POINTS_URL, [
                'ClubID' => $externalClubId,
                'year'   => (string)$year,
                'gender' => $param,
            ], $cache);

            foreach ($this->parseRosterRows($html) as $row) {
                $roster[] = new ParsedClubRosterEntry(
                    displayName: $row['name'],
                    year:        $year,
                    age:         $row['age'],
                    gender:      $gender,
                    meetCount:   $row['meets'],
                    swimCount:   $row['swims'],
                    points:      $row['points'],
                );
            }
        }

        return $roster;
    }

    /**
     * Rows of the season-points table: Swimmer | Age | #Meets | #Swims | Points.
     *
     * @return array<int, array{name: string, age: ?int, meets: int, swims: int, points: ?float}>
     */
    private function parseRosterRows(string $html): array
    {
        $doc  = $this->loadHtml($html);
        $out  = [];

        foreach ($doc->getElementsByTagName('tr') as $tr) {
            $cells = [];
            foreach ($tr->getElementsByTagName('td') as $td) {
                $cells[] = trim(preg_replace('/\s+/', ' ', $td->textContent) ?? '');
            }
            // Header and the explanatory note have a different shape; a data row is
            // a name followed by three integers and a decimal.
            if (count($cells) < 5 || !ctype_digit($cells[1]) || !ctype_digit($cells[2])) {
                continue;
            }
            $name = MsoStringCleaner::repair($cells[0]);
            if ($name === '') {
                continue;
            }
            $out[] = [
                'name'   => $name,
                'age'    => (int)$cells[1],
                'meets'  => (int)$cells[2],
                'swims'  => ctype_digit($cells[3]) ? (int)$cells[3] : 0,
                'points' => is_numeric($cells[4]) ? (float)$cells[4] : null,
            ];
        }

        return $out;
    }

    // ── Whole-club meet results ───────────────────────────────────────────────

    public function supportsClubMeetResults(): bool
    {
        return true;
    }

    /**
     * Every result one club recorded at one meet, in a single request.
     *
     * This is the cheap import path: one request per meet however many swimmers took
     * part, against one request per swimmer per meet for fetchMeet(). At a meet with
     * seven of our swimmers that is one request instead of seven.
     *
     * It is not a superset of fetchMeet(), and the difference matters: this page
     * carries no split times, and no course marker on the event string. Splits are
     * only on the per-swimmer page, so anything that wants them has to go back for
     * them — see TimeEntryImporter and the splits_fetched flag it maintains. The course
     * comes from the meet record instead, which is where it is stored anyway.
     *
     * Swimmers are identified by name, "Last, First". The page carries no swimmer id.
     */
    public function fetchClubMeetResults(
        string $externalClubId,
        string $externalMeetId,
        ?DateTimeInterface $meetDate = null,
    ): ParsedClubMeetResults {
        $asked = ['MeetID' => $externalMeetId, 'ClubID' => $externalClubId];
        // A finished meet's results do not change, so they are held a long time -- once they are all
        // there. Read on the Saturday, they were Saturday's for a year.
        $settled = $meetDate !== null
            && $meetDate->format('Y-m-d') < date('Y-m-d', strtotime('-' . self::SETTLED_AFTER_DAYS . ' days'));
        $html = $this->get(self::TEAM_MEET_URL, $asked, $settled ? self::CACHE_SETTLED : self::CACHE_VOLATILE);

        $doc     = $this->loadHtml($html);
        $entries = [];
        $relays  = [];

        foreach ($doc->getElementsByTagName('tr') as $tr) {
            $cells = [];
            foreach ($tr->getElementsByTagName('td') as $td) {
                $cells[] = trim(preg_replace('/\s+/', ' ', $td->textContent) ?? '');
            }

            // Individual: Swimmer | Event | Time | Placement | Status.
            // A data row has a "Last, First" swimmer and an event that starts with the
            // gender letter, which excludes the header and the spacer rows.
            if (count($cells) !== 5 || !str_contains($cells[0], ',')) {
                continue;
            }
            $event = $cells[1];
            if (!preg_match('/^([MWX])\s+(\d+)-(\d+)\s+(.+)$/u', $event, $m)) {
                continue;
            }

            $eventTail = $m[4];                 // e.g. "100 Fly"
            $status    = SwimTime::noTimeCode($cells[4]) ?? SwimTime::noTimeCode($cells[2]);
            $time      = $this->parseTime($cells[2]);

            $entries[] = new ParsedTimeEntry(
                rawEventString:  $event,
                // No course on this page; the meet record carries it.
                course:          '',
                time:            $time,
                seedTime:        null,
                place:           ctype_digit($cells[3]) ? (int)$cells[3] : null,
                distanceMetres:  $this->extractDistance($eventTail),
                strokeName:      $this->extractStroke($eventTail),
                ageGroupRaw:     $m[2] . '-' . $m[3],
                genderRaw:       $m[1],
                // Deliberately empty: this endpoint has none. See the note above.
                splits:          [],
                invalidReasonCode: $status,
                swimmerName:     MsoStringCleaner::repair($cells[0]),
            );
        }

        // Relays: Event | Swimmers… | Club | Time | Placement | Status. Kept for
        // completeness only — individual records ignore relays, and the page gives
        // initials rather than full names, so these are not swimmer-matchable.
        foreach ($doc->getElementsByTagName('tr') as $tr) {
            $cells = [];
            foreach ($tr->getElementsByTagName('td') as $td) {
                $cells[] = trim(preg_replace('/\s+/', ' ', $td->textContent) ?? '');
            }
            if (count($cells) >= 6 && preg_match('/^[MWX]\s+\d+-\d+\s+.*(MR|FR|Relay)/iu', $cells[0])) {
                $relays[] = [
                    'event'    => $cells[0],
                    'swimmers' => array_values(array_filter(array_slice($cells, 1, 4))),
                    'time'     => $this->parseTime($cells[array_key_last($cells) - 2] ?? ''),
                    'place'    => null,
                ];
            }
        }

        if ($settled && $entries === []) {
            // Not posted yet, however old the meet is.
            Cache::delete($this->cacheKey(self::TEAM_MEET_URL, $asked), self::CACHE_SETTLED);
        }

        return new ParsedClubMeetResults(
            externalMeetId: $externalMeetId,
            externalClubId: $externalClubId,
            entries:        $entries,
            relays:         $relays,
        );
    }

    // ── Records ───────────────────────────────────────────────────────────────

    /**
     * Fetches individual records for one gender + region from records_indiv.php.
     *
     * URL: GET /web/records_indiv.php?G=<Mens|Womens>&A=All&D=All&S=All&C=All&P=<regionId>&H=No
     *
     * Page structure: one table.shadow per stroke group.
     * Each data row has 7 cells:
     *   [0] age group "45-49"
     *   [1] event "50 Free (SC)"
     *   [2] holder name (with optional <a href="...SwimmerID=NNN">)
     *   [3] club
     *   [4] meet name (with optional <a>)
     *   [5] time "0:23.04"
     *   [6] date "May 16, 2014" or just "2003"
     *
     * @return ParsedRecord[]
     */
    public function fetchRecords(string $gender, string $regionId): array
    {
        $html = $this->get(self::RECORDS_URL, [
            'G' => $gender === 'M' ? 'Mens' : 'Womens',
            'A' => 'All',
            'D' => 'All',
            'S' => 'All',
            'C' => 'All',
            'P' => $regionId,
            'H' => 'Yes',
        ]);
        return $this->parseRecords($html, $gender);
    }

    /**
     * Parses H=Yes records page.
     *
     * With H=Yes the page includes full record history. The first row for each
     * age-group + event has non-empty cells[0] (age group) and cells[1] (event)
     * and represents the current (best) record. Subsequent rows for the same slot
     * have those two cells empty and carry historical entries. Context is carried
     * forward until the next non-empty age-group row.
     *
     * @return ParsedRecord[]
     */
    private function parseRecords(string $html, string $gender): array
    {
        $doc = $this->loadHtml($html);
        $records = [];

        // Carried context between current and historical rows
        $ctxMinAge   = null;
        $ctxMaxAge   = null;
        $ctxDistance = null;
        $ctxStroke   = null;
        $ctxCourse   = null;
        $isCurrent   = true;

        foreach ($doc->getElementsByTagName('table') as $table) {
            if ($table->getAttribute('class') !== 'shadow') continue;

            $rows = [];
            foreach ($table->getElementsByTagName('tr') as $tr) {
                $rows[] = $tr;
            }

            foreach (array_slice($rows, 1) as $row) { // skip header row
                $cells = [];
                foreach ($row->getElementsByTagName('td') as $td) {
                    $cells[] = $td;
                }
                if (count($cells) !== 7) continue;

                $c = fn(int $i): string => trim($cells[$i]->textContent);

                $ageGroupRaw = $c(0);
                $eventRaw    = $c(1);

                if ($ageGroupRaw !== '') {
                    // New age-group + event: update context, mark as current
                    [$ctxMinAge, $ctxMaxAge] = $this->parseAgeGroupRange($ageGroupRaw);
                    if ($ctxMinAge === null) continue;

                    [$ctxDistance, $ctxStroke, $ctxCourse] = $this->parseRecordEvent($eventRaw);
                    if ($ctxDistance === null) continue;

                    $isCurrent = true;
                } else {
                    // Continuation row: historical record for the current context
                    if ($ctxMinAge === null || $ctxDistance === null) continue;
                    $isCurrent = false;
                }

                // Cell 2: holder name + optional SwimmerID link
                $holderName = MsoStringCleaner::repair($c(2));
                if ($holderName === '') continue;
                $holderExternalId = null;
                foreach ($cells[2]->getElementsByTagName('a') as $a) {
                    if (preg_match('/SwimmerID=(\d+)/i', $a->getAttribute('href'), $m)) {
                        $holderExternalId = $m[1];
                    }
                    break;
                }

                // Cell 3: club
                $holderClub = $c(3) ?: null;

                // Cell 4: meet name (prefer link text)
                $meetName = null;
                foreach ($cells[4]->getElementsByTagName('a') as $a) {
                    $meetName = trim($a->textContent) ?: null;
                    break;
                }
                if ($meetName === null) {
                    $meetName = $c(4) ?: null;
                }

                // Cell 5: time
                $time = $this->parseTime($this->normalizeTimeStr($c(5)));
                if ($time === null || $time <= 0) {
                    continue;
                }

                // Cell 6: date "May 16, 2014" or "2003"
                $rawDate = preg_replace('/\s+/', ' ', $c(6));
                $recordDate = null;
                $recordYear = null;
                if (preg_match('/^\d{4}$/', $rawDate)) {
                    $recordYear = (int)$rawDate;
                } else {
                    $d = $this->parseDate($rawDate);
                    if ($d !== null) {
                        $recordDate = $d->format('Y-m-d');
                    }
                }

                $records[] = new ParsedRecord(
                    gender:           $gender,
                    minAge:           $ctxMinAge,
                    maxAge:           $ctxMaxAge,
                    distance:         $ctxDistance,
                    stroke:           $ctxStroke,
                    course:           $ctxCourse,
                    holderName:       $holderName,
                    time: $time,
                    isCurrent:        $isCurrent,
                    holderClub:       $holderClub,
                    meetName:         $meetName,
                    recordDate:       $recordDate,
                    recordYear:       $recordYear,
                    holderExternalId: $holderExternalId,
                );

                // After the current record, subsequent rows are historical
                $isCurrent = false;
            }
        }

        return $records;
    }

    /** Parse "45-49" → [45, 49], "105+" → [105, null]. Returns [null, null] on failure. */
    private function parseAgeGroupRange(string $s): array
    {
        $s = trim($s);
        if (str_ends_with($s, '+')) {
            $min = (int)rtrim($s, '+');
            return $min > 0 ? [$min, null] : [null, null];
        }
        $parts = explode('-', $s);
        if (count($parts) === 2 && is_numeric($parts[0]) && is_numeric($parts[1])) {
            return [(int)$parts[0], (int)$parts[1]];
        }
        return [null, null];
    }

    /** Parse "50 Free (SC)" → [50, "Free", "SCM"]. Returns [null,…] on failure. */
    private function parseRecordEvent(string $s): array
    {
        if (!preg_match('/(\d+)\s+(.+?)\s+\((\w+)\)/', $s, $m)) {
            return [null, null, null];
        }
        $courseMap = ['SC' => 'SCM', 'LC' => 'LCM'];
        $course    = $courseMap[$m[3]] ?? null;
        if ($course === null) return [null, null, null];
        return [(int)$m[1], trim($m[2]), $course];
    }

    /** Same as parseTime() but returns milliseconds (×10). */
    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Detects column format from header text list.
     */
    private function detectFormat(array $headers): string
    {
        if (count($headers) === 5) return 'oldFormat5Cols';
        if (count($headers) >= 6) {
            foreach ($headers as $h) {
                if (str_contains($h, 'seed')) return 'newFormat6Cols';
                if (str_contains($h, 'split') || str_contains($h, '50m')) return 'oldFormat6ColsSplit';
            }
            return 'oldFormat6Cols';
        }
        return 'oldFormat5Cols';
    }

    /** @return array{string, string, string}  [finalsTime, seedTime, status] */
    private function extractTimes(array $cells, string $format): array
    {
        $c = fn(int $i): string => isset($cells[$i]) ? trim($cells[$i]->textContent) : '';
        return match ($format) {
            'newFormat6Cols'      => [$c(4), $c(3), $c(5)],
            'oldFormat6Cols'      => [$c(3), '',    $c(5)],
            'oldFormat6ColsSplit' => [$c(3), '',    $c(5)],
            default               => [$c(3), '',    $c(4)], // oldFormat5Cols
        };
    }

    /**
     * Parses "Finals - M 45-49 100 Free (SC)" → [course, event, ageGroup, gender].
     *
     * @return array{string, string, string, string}
     */
    private function parseEventHeading(string $raw): array
    {
        // Pattern: "Finals - <gender> <ageGroup> <distance> <stroke> (<course>)"
        if (preg_match('/Finals\s*-\s*(\w+)\s+([\d\-]+\+?)\s+(\d+)\s+([\w\s]+?)\s+\((\w+)\)/i', $raw, $m)) {
            $gender   = $m[1]; // "M" or "W"
            $ageGroup = $m[2]; // "45-49"
            $distance = $m[3]; // "100"
            $stroke   = trim($m[4]); // "Free"
            $course   = $m[5]; // "SC" or "LC"
            $event    = "{$distance}m {$stroke}";
            return [$course, $event, $ageGroup, $gender];
        }
        return ['', $raw, '', ''];
    }

    private function extractDistance(string $event): ?int
    {
        // "100m Fly" on the per-swimmer pages, "100 Fly" on the club results page.
        if (preg_match('/^(\d+)\s*m?\b/i', $event, $m)) {
            return (int)$m[1];
        }
        return null;
    }

    private function extractStroke(string $event): ?string
    {
        if (preg_match('/^\d+\s*m?\s+(.+)$/i', $event, $m)) {
            return trim($m[1]);
        }
        return null;
    }

    /**
     * MSO renders sub-minute times with a redundant "0:" prefix (e.g. "0:38.03").
     * Strip it so parseTime() receives "38.03".
     */
    private function normalizeTimeStr(string $raw): string
    {
        $s = trim($raw);
        if (str_starts_with($s, '0:')) {
            return substr($s, 2);
        }
        return $s;
    }

    /**
     * Parse a time string like "1:02.34" or "59.87" into centiseconds.
     * Returns null for DQ/NS/DNF/empty.
     */
    private function parseTime(string $s): ?int
    {
        return SwimTime::parse($s);
    }

    /**
     * Parse split content from a tinyfont cell.
     * Format: "50m - 0:53.79 (0:53.79)100m - 1:51.01 (0:57.22)..."
     * First time = cumulative, parenthetical = lap.
     *
     * @return ParsedSplit[]
     */
    private function parseSplits(string $content): array
    {
        $splits = [];
        // Pattern: NNm - cumulative (lap)
        if (!preg_match_all('/(\d+)m\s*-\s*([0-9:\.]+)\s*\(([0-9:\.]+)\)/', $content, $matches, PREG_SET_ORDER)) {
            return [];
        }
        foreach ($matches as $m) {
            $distance   = (int)$m[1];
            $cumulative = $this->parseTime($this->normalizeTimeStr($m[2]));
            $lap        = $this->parseTime($this->normalizeTimeStr($m[3]));
            if ($distance > 0 && $cumulative !== null && $lap !== null) {
                $splits[] = new ParsedSplit($distance, $lap, $cumulative);
            }
        }
        return $splits;
    }

    /** The day the page gives, at midnight in the club's zone: the service says no hour. */
    private function parseDate(string $s): ?DateTimeImmutable
    {
        if ($s === '') {
            return null;
        }
        // The `!` zeroes what the format does not name; without it the hour is this minute's.
        foreach (['!M j, Y', '!M d, Y', '!Y-m-d', '!d/m/Y'] as $fmt) {
            $d = DateTimeImmutable::createFromFormat($fmt, $s);
            if ($d !== false) {
                return $d;
            }
        }
        $ts = strtotime($s);

        // Not '@' . $ts, which is in UTC: a day east of it would come out as the one before.
        return $ts !== false ? (new DateTimeImmutable())->setTimestamp($ts)->setTime(0, 0) : null;
    }

    // ── HTML helpers ──────────────────────────────────────────────────────────

    private function loadHtml(string $html): \DOMDocument
    {
        $doc = new \DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        return $doc;
    }

    // ── HTTP helpers ──────────────────────────────────────────────────────────

    /**
     * Fetches a page, cached, rate-limited and retried.
     *
     * A club-wide sweep makes hundreds of requests against someone else's server, so
     * each one waits out a minimum interval, repeats of the same URL are served from
     * cache, and a transient failure is retried rather than failing the whole run.
     *
     * @param string|null $cacheConfig Which cache to use; null disables caching here.
     */
    private function get(string $url, array $params = [], ?string $cacheConfig = self::CACHE_VOLATILE): string
    {
        $cacheKey = $this->cacheKey($url, $params);
        if ($params) {
            $url .= '?' . http_build_query($params);
        }

        if ($cacheConfig !== null) {
            $cached = Cache::read($cacheKey, $cacheConfig);
            if (is_string($cached)) {
                return $cached;
            }
        }

        $body = $this->fetchWithRetry($url);

        if ($cacheConfig !== null && $body !== '') {
            Cache::write($cacheKey, $body, $cacheConfig);
        }

        return $body;
    }

    /** @param array<string, string> $params */
    private function cacheKey(string $url, array $params): string
    {
        return 'mso_' . sha1($url . ($params ? '?' . http_build_query($params) : ''));
    }

    /**
     * One URL, up to MAX_ATTEMPTS times, pausing longer after each failure.
     *
     * Only the last error surfaces: the caller cares that the page could not be read,
     * not that the first two attempts also could not.
     *
     * Only a 200 is a page. "Not found" and "too many requests" come with a body as well, and
     * used to be cached and read as a meet with no results. A refusal is not asked again; being
     * told to wait is.
     */
    private function fetchWithRetry(string $url): string
    {
        $lastError = '';

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $this->throttle();

            [$status, $body, $error] = $this->request($url);
            if ($error === '' && $status === 200) {
                return $body;
            }

            $lastError = $error !== '' ? $error : "HTTP {$status}";
            if ($error === '' && $status < 500 && $status !== 429) {
                throw new RuntimeException("MSO refused the request: {$lastError}");
            }
            if ($attempt < self::MAX_ATTEMPTS) {
                usleep(self::MIN_REQUEST_INTERVAL_US * 2 * $attempt);
            }
        }

        throw new RuntimeException('MSO HTTP error after ' . self::MAX_ATTEMPTS . " attempts: {$lastError}");
    }

    /**
     * One request, as it was answered.
     *
     * @return array{0: int, 1: string, 2: string} Status, body, and what went wrong if it never arrived.
     */
    protected function request(string $url): array
    {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT => 'Mozilla/5.0',
            CURLOPT_ENCODING => 'gzip, deflate',
        ]);
        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = $errno ? "[{$errno}] " . curl_error($ch) : '';

        // No curl_close(): a no-op since PHP 8.0 and deprecated in 8.5.
        return [(int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE), (string)$body, $error];
    }

    /** Waits until MIN_REQUEST_INTERVAL_US has passed since the last request. */
    private function throttle(): void
    {
        $elapsed = (microtime(true) - self::$lastRequestAt) * 1_000_000;
        if (self::$lastRequestAt > 0.0 && $elapsed < self::MIN_REQUEST_INTERVAL_US) {
            usleep((int)(self::MIN_REQUEST_INTERVAL_US - $elapsed));
        }
        self::$lastRequestAt = microtime(true);
    }
}
