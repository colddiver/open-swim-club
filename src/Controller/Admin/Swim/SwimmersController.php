<?php
declare(strict_types=1);

namespace App\Controller\Admin\Swim;

use App\Controller\AppController;
use App\Lib\HeldSession;
use App\Model\Table\UserSwimServicesTable;
use App\Service\Swim\SwimServiceRegistry;
use App\Service\Swim\TimeEntryImporter;
use Cake\Log\Log;
use Throwable;

/**
 * Reconciles our members against the swimmers the external services know about.
 *
 * This replaces two half-views: a club-roster screen that could only offer a member the
 * service had spelled identically, and an "add service identity" card whose member picker
 * was a list of every member with nothing to say about which were already linked.
 *
 * The two sides are different shapes and neither is authoritative. Our members are a
 * register; a service roster is a list of names with no identifiers on it — MSO's season
 * points table is plain text, so the only way to obtain a swimmer's service id is to
 * search their name. Those two spellings often differ ("Danielle Lefevre" against
 * "Danielle Lefèvre Hart", "Kira Van Dam" against "Kira-Louise Van Dam"), which is why
 * both sides get a search box and why nothing links itself on a fuzzy match.
 *
 * Everything is per service and driven by what each service declares it can do, so
 * adding a second service means registering it, not editing this screen.
 */
class SwimmersController extends AppController
{
    /** Rows shown before the list is cut short, for the broad filters. */
    private const ROW_LIMIT = 250;

    /** How long one page may spend reading past seasons. What was read is kept, so the next goes further. */
    private const ROSTER_SECONDS = 60;

    /** This many seasons in a row that cannot be read, and the service is taken to be down. */
    private const ROSTER_FAILURES = 2;

    public function index(): void
    {
        $services = $this->_services();
        $filter   = (string)($this->request->getQuery('filter') ?: 'suggested');
        $thisYear = (int)date('Y');
        $season   = (string)($this->request->getQuery('year') ?: $thisYear);
        $years    = range($thisYear, 2001);

        $rosters       = [];
        $rosterSeasons = [];
        foreach ($services as $id => $service) {
            if (!$service->supportsClubRoster()) {
                continue;
            }
            $club = $this->_ownClub($id);
            if ($club === null || $club->external_club_id === null) {
                continue;
            }
            try {
                $roster = $this->_roster($service, (string)$club->external_club_id, $season, $thisYear);
                $rosters[$id]       = $roster['entries'];
                $rosterSeasons[$id] = $roster['seasons'];
                $this->_sayWhatIsMissing($id, $roster['missing']);
            } catch (\Throwable $e) {
                $this->Flash->error(__('Could not read the {0} roster: {1}',
                    strtoupper($id), $e->getMessage()));
            }
        }

        $links   = $this->_linksByUser();
        $members = $this->_members();

        [$memberRows, $orphanRows, $counts] =
            $this->_reconcile($members, $links, $rosters, $services, $rosterSeasons);

        $rows = $filter === 'unmatched_service' ? $orphanRows : $this->_filterMembers($memberRows, $filter);

        // Arrived here from a name that could not be resolved: show just that member, so
        // the service search they need is the only thing on screen.
        $focus = trim((string)$this->request->getQuery('focus'));
        if ($focus !== '' && $filter !== 'unmatched_service') {
            $rows = array_values(array_filter($rows, fn($r) => (string)$r['user']->id === $focus));
        }
        $truncated = count($rows) > self::ROW_LIMIT;
        if ($truncated) {
            $rows = array_slice($rows, 0, self::ROW_LIMIT);
        }

        $this->set(compact('rows', 'counts', 'filter', 'season', 'years', 'truncated', 'rosters', 'focus'));
        $this->set('seed', trim((string)$this->request->getQuery('seed')));
        $this->set('services', $services);
        $this->set('rowLimit', self::ROW_LIMIT);
        $this->set('missingClubs', $this->_servicesMissingClub($services));
    }

    /**
     * GET: our members, for pairing a service name by hand.
     *
     * Each hit carries the birth year, the age, and how many service identities the
     * member already has — the picker this replaces offered a bare list of names, so
     * there was no way to see that someone was already linked.
     */
    public function memberSearch(): \Cake\Http\Response
    {
        $this->request->allowMethod('get');

        $q = trim((string)$this->request->getQuery('q', ''));
        if (mb_strlen($q) < 2) {
            return $this->_json([]);
        }

        $users = $this->fetchTable('Users');
        $query = $users->find();
        $like  = '%' . $q . '%';
        $full  = $query->func()->concat(['Users.first_name' => 'identifier', ' ', 'Users.last_name' => 'identifier']);

        $rows = $query
            ->select(['id', 'first_name', 'last_name', 'date_of_birth', 'active'])
            ->where(['OR' => [
                ['Users.first_name LIKE' => $like],
                ['Users.last_name LIKE'  => $like],
                $query->expr()->like($full, $like),
            ]])
            ->orderBy(['Users.last_name' => 'ASC', 'Users.first_name' => 'ASC'])
            ->limit(15)
            ->all();

        $links    = $this->_linksByUser();
        $thisYear = (int)date('Y');
        $out      = [];

        foreach ($rows as $u) {
            $born = $u->date_of_birth ? (int)$u->date_of_birth->format('Y') : null;
            $out[] = [
                'id'         => $u->id,
                'name'       => $u->last_name . ', ' . $u->first_name,
                'birth_year' => $born,
                'age'        => $born === null ? null : $thisYear - $born,
                'active'     => (bool)$u->active,
                'links'      => count($links[$u->id] ?? []),
            ];
        }

        return $this->_json($out);
    }

    /**
     * GET: swimmers on one service, for pairing a member with an identity by hand.
     *
     * The other half of the problem. A service roster carries no ids, so a swimmer whose
     * roster spelling differs from their registered one can only be found by searching —
     * "Van Dam" finds "Kira-Louise Van Dam" where her roster name never would.
     */
    public function serviceSearch(): \Cake\Http\Response
    {
        $this->request->allowMethod('get');

        $q         = trim((string)$this->request->getQuery('q', ''));
        $serviceId = trim((string)$this->request->getQuery('service', ''));
        $service   = SwimServiceRegistry::getEnabled($serviceId);

        if ($service === null || mb_strlen($q) < 2) {
            return $this->_json([]);
        }

        try {
            $found = $service->searchSwimmers($q);
        } catch (\Throwable $e) {
            return $this->_jsonError($e->getMessage(), 502);
        }

        $ownCodes = $this->fetchTable('SwimServiceClubs')->ownClubCodes($serviceId);
        $taken    = $this->_linkedExternalIds($serviceId);
        $out      = [];

        foreach ($found as $swimmer) {
            $code = strtoupper((string)$swimmer->clubCode);
            $out[] = [
                'external_id' => $swimmer->externalId,
                'name'        => $swimmer->displayName,
                'club_code'   => $swimmer->clubCode,
                // Currently registered with us: a strong hint, not a requirement — a
                // swimmer who has moved on still has times they swam for us.
                'is_our_club' => $code !== '' && in_array($code, $ownCodes, true),
                'linked_to'   => $taken[$swimmer->externalId] ?? null,
            ];
        }

        return $this->_json($out);
    }

    /**
     * POST: record that this member is this swimmer on this service.
     */
    public function link(): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);

        $userId     = trim((string)$this->request->getData('user_id'));
        $serviceId  = trim((string)$this->request->getData('service_identifier'));
        $externalId = trim((string)$this->request->getData('external_id'));
        $name       = trim((string)$this->request->getData('display_name'));
        $service    = SwimServiceRegistry::getEnabled($serviceId);

        if ($userId === '' || $service === null) {
            $this->Flash->error(__('Choose a member to link.'));

            return $this->_back();
        }

        // Pairing a name off a service roster arrives with no id, because rosters carry
        // names only -- MSO's is plain text. So the name is resolved against the service
        // here. Coming the other way, from the service search, the id is already known.
        if ($externalId === '' && $name !== '') {
            $resolved = $this->_resolveExternalId($service, $name);
            if ($resolved === null) {
                // Telling someone to "use the member's own row" is no use if they then
                // have to go and find it. Send them straight to it, with the search box
                // seeded with the service's spelling.
                return $this->redirect('/admin/swim/swimmers?' . http_build_query([
                    'filter' => 'all',
                    'year'   => (string)$this->request->getData('year'),
                    'focus'  => $userId,
                    'seed'   => $name,
                ]));
            }
            $externalId = $resolved['external_id'];
            $name       = $resolved['name'];
        }

        if ($externalId === '') {
            $this->Flash->error(__('No swimmer on {0} was identified, so there is nothing to link to.',
                strtoupper($serviceId)));

            return $this->_back();
        }

        $refused = $this->_links()->claim($userId, $serviceId, $externalId, $name);
        if ($refused !== null) {
            $this->Flash->error($refused);

            return $this->_back();
        }

        $this->Flash->success(__('Linked to {0} {1}.', strtoupper($serviceId), $externalId));

        return $this->_back();
    }

    /**
     * Turns a roster name into that service's swimmer id.
     *
     * Only an exact name match counts. A roster spelling and a registered spelling often
     * differ -- "Kira Van Dam" on the roster against "Kira-Louise Van Dam" in the
     * index -- and in that case the admin is told to search the service from the member's
     * own row, where they can see the candidates and choose. Flashes and returns null
     * when it cannot decide.
     *
     * @return array{external_id: string, name: string}|null
     */
    private function _resolveExternalId(\App\Service\Swim\SwimServiceInterface $service, string $name): ?array
    {
        try {
            $candidates = $service->searchSwimmers($name);
        } catch (\Throwable $e) {
            $this->Flash->error(__('The {0} search failed: {1}', strtoupper($service->getIdentifier()), $e->getMessage()));

            return null;
        }

        $wanted = TimeEntryImporter::normalizeSwimmerName($name);
        $exact  = array_values(array_filter(
            $candidates,
            fn($c) => TimeEntryImporter::normalizeSwimmerName($c->displayName) === $wanted
        ));

        if (count($exact) === 1) {
            return ['external_id' => $exact[0]->externalId, 'name' => $exact[0]->displayName];
        }

        $this->Flash->error(count($exact) === 0
            ? __('{0} spells this swimmer differently in its own index, so the name alone could not identify them. Pick them from the {0} search below.',
                strtoupper($service->getIdentifier()))
            : __('{0} has {1} swimmers under that exact name. Pick the right one from the {0} search below.',
                strtoupper($service->getIdentifier()), count($exact)));

        return null;
    }

    /**
     * POST: remove one identity.
     *
     * The imported times stay. They are still that swimmer's times, and deleting them
     * because a link was tidied up would lose history the service may no longer hold.
     */
    public function unlink(): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);

        $removed = $this->_links()->release(
            (string)$this->request->getData('user_id'),
            (string)$this->request->getData('service_identifier'),
            (string)$this->request->getData('external_id'),
            false,
        );
        if ($removed) {
            $this->Flash->success(__('Identity removed. Times already imported are kept.'));
        } else {
            $this->Flash->error(__('That identity was not found.'));
        }

        return $this->_back();
    }

    /**
     * POST: link every suggestion the screen is confident about.
     *
     * A suggestion is one member and one roster name that fold to the same spelling, with
     * no birth-year disagreement. Even then the service id still has to be looked up by
     * name — one request each, which is why this is a button and not something that
     * happens on page load. Anything that comes back ambiguous is left for a human.
     */
    public function bulkLink(): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        set_time_limit(600);

        $services = $this->_services();
        $thisYear = (int)date('Y');
        $season   = (string)($this->request->getData('year') ?: $thisYear);

        $rosters = [];
        foreach ($services as $id => $service) {
            if (!$service->supportsClubRoster()) {
                continue;
            }
            $club = $this->_ownClub($id);
            if ($club === null || $club->external_club_id === null) {
                continue;
            }
            try {
                $roster = $this->_roster($service, (string)$club->external_club_id, $season, $thisYear);
                $rosters[$id] = $roster['entries'];
                $this->_sayWhatIsMissing($id, $roster['missing']);
            } catch (\Throwable) {
                continue;
            }
        }

        [$memberRows, , ] = $this->_reconcile($this->_members(), $this->_linksByUser(), $rosters, $services);

        $links   = $this->_links();
        $linked  = 0;
        $skipped = 0;

        foreach ($this->_filterMembers($memberRows, 'suggested') as $row) {
            foreach ($row['suggestions'] as $serviceId => $suggestion) {
                $service = $services[$serviceId] ?? null;
                if ($service === null) {
                    continue;
                }
                try {
                    $candidates = $service->searchSwimmers($suggestion['name']);
                } catch (\Throwable) {
                    $skipped++;
                    continue;
                }

                $wanted = TimeEntryImporter::normalizeSwimmerName($suggestion['name']);
                $exact  = array_values(array_filter(
                    $candidates,
                    fn($c) => TimeEntryImporter::normalizeSwimmerName($c->displayName) === $wanted
                ));
                if (count($exact) !== 1) {
                    $skipped++;
                    continue;
                }

                $refused = $links->claim(
                    (string)$row['user']->id,
                    $serviceId,
                    $exact[0]->externalId,
                    $exact[0]->displayName,
                );
                if ($refused !== null) {
                    $skipped++;
                    continue;
                }
                $linked++;
            }
        }

        $this->Flash->success($linked > 0
            ? __n('Linked {0} swimmer.', 'Linked {0} swimmers.', $linked, $linked)
            : __('Nothing was linked.'));
        if ($skipped > 0) {
            $this->Flash->error(__(
                // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
                '{0} could not be linked automatically — the service returned no single match, or the match is linked already. Link those by hand.',
                $skipped,
            ));
        }

        return $this->_back();
    }

    // ── Reconciliation ────────────────────────────────────────────────────────

    /**
     * Pairs members with service roster names, and reports what is left over.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>, 2: array<string, int>}
     */
    private function _reconcile(
        array $members,
        array $links,
        array $rosters,
        array $services,
        array $rosterSeasons = []
    ): array
    {
        // Roster names indexed by folded spelling, per service.
        $byName = [];
        foreach ($rosters as $serviceId => $entries) {
            foreach ($entries as $entry) {
                $key = TimeEntryImporter::normalizeSwimmerName($entry->displayName);
                if ($key !== '') {
                    $byName[$serviceId][$key] = $entry;
                }
            }
        }

        // Members indexed the same way, so a name shared by two members is visible as
        // ambiguous rather than silently resolving to whichever was found first.
        $memberKeys = [];
        foreach ($members as $member) {
            $key = TimeEntryImporter::normalizeSwimmerName($member->first_name . ' ' . $member->last_name);
            if ($key !== '') {
                $memberKeys[$key][] = $member;
            }
        }

        // Names already linked under that exact spelling. A roster name carries no id, so
        // after pairing it the only trace is the identity's display name -- without this
        // the row stayed in the unmatched list for ever and the link looked like it had
        // failed. Swimmers really do hold two ids under two spellings, so this is matched
        // per spelling, not per member.
        $linkedNames = [];
        foreach ($links as $byService) {
            foreach ($byService as $serviceId => $serviceLinks) {
                foreach ($serviceLinks as $link) {
                    $spelling = TimeEntryImporter::normalizeSwimmerName((string)$link->display_name);
                    if ($spelling !== '') {
                        $linkedNames[$serviceId][$spelling] = true;
                    }
                }
            }
        }

        $claimed    = [];
        $memberRows = [];

        foreach ($members as $member) {
            $key         = TimeEntryImporter::normalizeSwimmerName($member->first_name . ' ' . $member->last_name);
            $memberLinks = $links[$member->id] ?? [];
            $suggestions = [];

            foreach ($byName as $serviceId => $names) {
                if (isset($memberLinks[$serviceId]) || !isset($names[$key])) {
                    continue;
                }
                // A name two members share is nobody's suggestion.
                if (count($memberKeys[$key] ?? []) > 1) {
                    continue;
                }
                $entry   = $names[$key];
                $implied = $entry->impliedBirthYear();
                $born    = $member->date_of_birth ? (int)$member->date_of_birth->format('Y') : null;
                $agrees  = $implied !== null && $born !== null ? abs($implied - $born) <= 1 : null;

                // A disagreeing birth year is not a suggestion; it is a warning.
                if ($agrees === false) {
                    continue;
                }
                $suggestions[$serviceId] = [
                    'name'         => $entry->displayName,
                    'age'          => $entry->age,
                    'implied_year' => $implied,
                    'member_year'  => $born,
                    'year_agrees'  => $agrees,
                    'meets'        => $entry->meetCount,
                ];
                $claimed[$serviceId][$key] = true;
            }

            $memberRows[] = [
                'user'        => $member,
                'links'       => $memberLinks,
                'suggestions' => $suggestions,
            ];
        }

        // Roster names no member accounted for — either not one of ours, or registered
        // here under a different spelling. A person decides which.
        $orphanRows = [];
        foreach ($byName as $serviceId => $names) {
            foreach ($names as $key => $entry) {
                if (isset($claimed[$serviceId][$key])
                    || isset($memberKeys[$key])
                    || isset($linkedNames[$serviceId][$key])
                ) {
                    continue;
                }
                $orphanRows[] = [
                    'service'      => $serviceId,
                    'name'         => $entry->displayName,
                    'age'          => $entry->age,
                    'implied_year' => $entry->impliedBirthYear(),
                    'season'       => $entry->year,
                    // Every season the service says they swam for us, newest first.
                    'seasons'      => $rosterSeasons[$serviceId][$key] ?? [$entry->year],
                    'meets'        => $entry->meetCount,
                ];
            }
        }
        usort($orphanRows, fn($a, $b) => strcmp($a['name'], $b['name']));

        $counts = [
            'members'           => count($memberRows),
            'linked'            => count(array_filter($memberRows, fn($r) => !empty($r['links']))),
            'suggested'         => count(array_filter($memberRows, fn($r) => !empty($r['suggestions']))),
            'unlinked'          => count(array_filter($memberRows, fn($r) => empty($r['links']))),
            'unmatched_service' => count($orphanRows),
        ];

        return [$memberRows, $orphanRows, $counts];
    }

    /** @return array<int, array<string, mixed>> */
    private function _filterMembers(array $rows, string $filter): array
    {
        return match ($filter) {
            'linked'    => array_values(array_filter($rows, fn($r) => !empty($r['links']))),
            'unlinked'  => array_values(array_filter($rows, fn($r) => empty($r['links']))),
            'suggested' => array_values(array_filter($rows, fn($r) => !empty($r['suggestions']))),
            default     => $rows,
        };
    }

    // ── Data helpers ──────────────────────────────────────────────────────────

    /**
     * The season roster, for one year or every year the service holds.
     *
     * @return array{entries: array<\App\Service\Swim\Dto\ParsedClubRosterEntry>, seasons: array<string, array<int>>, missing: list<int>}
     *   `missing`: the seasons that could not be read.
     */
    private function _roster($service, string $externalClubId, string $season, int $thisYear): array
    {
        HeldSession::release($this->request); // The first visit reads every page from the service.
        if ($season !== 'all') {
            $entries = $service->fetchClubRoster($externalClubId, (int)$season);
            $seasons = [];
            foreach ($entries as $entry) {
                $key = TimeEntryImporter::normalizeSwimmerName($entry->displayName);
                if ($key !== '') {
                    $seasons[$key] = [$entry->year];
                }
            }

            return ['entries' => $entries, 'seasons' => $seasons, 'missing' => []];
        }

        // Newest first, so the entry kept per swimmer is their most recent — the age it
        // reports belongs to that season. Meets and swims are summed across every season
        // they appear in, and the seasons themselves are kept so the screen can show
        // which years the service says they swam for us.
        $newest  = [];
        $seasons = [];
        $totals  = [];

        $missing = [];
        $failures = 0;
        $until = microtime(true) + self::ROSTER_SECONDS;

        for ($year = $thisYear; $year >= 2001; $year--) {
            if ($failures >= self::ROSTER_FAILURES || microtime(true) > $until) {
                $missing[] = $year;
                continue;
            }
            try {
                $entries = $service->fetchClubRoster($externalClubId, $year);
                $failures = 0;
            } catch (Throwable $e) {
                Log::warning(sprintf('[Swimmers] The %d roster could not be read: %s', $year, $e->getMessage()));
                $missing[] = $year;
                $failures++;
                continue;
            }
            foreach ($entries as $entry) {
                $key = TimeEntryImporter::normalizeSwimmerName($entry->displayName);
                if ($key === '') {
                    continue;
                }
                $newest[$key] ??= $entry;
                $seasons[$key][$entry->year] = $entry->year;
                $totals[$key]['meets'] = ($totals[$key]['meets'] ?? 0) + $entry->meetCount;
                $totals[$key]['swims'] = ($totals[$key]['swims'] ?? 0) + $entry->swimCount;
            }
        }

        $merged = [];
        foreach ($newest as $key => $entry) {
            $merged[] = new \App\Service\Swim\Dto\ParsedClubRosterEntry(
                displayName: $entry->displayName,
                year:        $entry->year,
                age:         $entry->age,
                gender:      $entry->gender,
                meetCount:   $totals[$key]['meets'] ?? 0,
                swimCount:   $totals[$key]['swims'] ?? 0,
            );
        }

        foreach ($seasons as $key => $years) {
            krsort($years);
            $seasons[$key] = array_values($years);
        }

        return ['entries' => $merged, 'seasons' => $seasons, 'missing' => $missing];
    }

    /**
     * A list with seasons left out must not look complete.
     *
     * @param list<int> $years
     */
    private function _sayWhatIsMissing(string $serviceId, array $years): void
    {
        if ($years === []) {
            return;
        }
        sort($years);
        $first = $years[0];
        $last = $years[count($years) - 1];
        $said = count($years) > 2 && $last - $first === count($years) - 1
            ? __('{0} to {1}', (string)$first, (string)$last)
            : implode(', ', $years);
        // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
        $this->Flash->warning(__('These seasons could not be read from {0}, so the list is not complete: {1}. Open this page again in a few minutes to read the rest.', strtoupper($serviceId), $said));
    }

    private function _links(): UserSwimServicesTable
    {
        return $this->fetchTable('UserSwimServices');
    }

    /** @return array<string, array<string, array<int, \Cake\Datasource\EntityInterface>>> */
    private function _linksByUser(): array
    {
        $out = [];
        foreach ($this->fetchTable('UserSwimServices')->find()->all() as $link) {
            $out[$link->user_id][$link->service_identifier][] = $link;
        }

        return $out;
    }

    /** @return array<string, string> external id => user id */
    private function _linkedExternalIds(string $serviceId): array
    {
        return $this->fetchTable('UserSwimServices')->find()
            ->where(['service_identifier' => $serviceId])
            ->all()
            ->combine('external_id', 'user_id')
            ->toArray();
    }

    /**
     * The accounts that can be matched to a service: every one with a name.
     *
     * An account with neither a first nor a last name is a sign-up that stopped before the profile
     * form -- most of them bots (see the sign-ups-and-bots help topic). There is nothing to match
     * it on, and listing it put a block of rows reading only "," at the top of the screen, sorted
     * before every real member and counted in every tab. Someone with one name and not the other
     * is a person with an unfinished profile, and stays.
     *
     * @return array<int, \Cake\Datasource\EntityInterface>
     */
    private function _members(): array
    {
        return $this->fetchTable('Users')->find()
            ->select(['id', 'first_name', 'last_name', 'date_of_birth', 'active'])
            ->where(['OR' => [
                ['Users.first_name IS NOT' => null, 'Users.first_name !=' => ''],
                ['Users.last_name IS NOT' => null, 'Users.last_name !=' => ''],
            ]])
            ->orderBy(['Users.last_name' => 'ASC', 'Users.first_name' => 'ASC'])
            ->all()->toList();
    }

    /** @return array<string, \App\Service\Swim\SwimServiceInterface> */
    private function _services(): array
    {
        return SwimServiceRegistry::enabled();
    }

    private function _ownClub(string $serviceId): ?\Cake\Datasource\EntityInterface
    {
        return $this->fetchTable('SwimServiceClubs')->find()
            ->where(['service_identifier' => $serviceId, 'is_own_club' => true])
            ->first();
    }

    /**
     * Services that could offer a roster but have no club recorded yet.
     *
     * @return array<int, string>
     */
    private function _servicesMissingClub(array $services): array
    {
        $missing = [];
        foreach ($services as $id => $service) {
            if (!$service->supportsClubRoster()) {
                continue;
            }
            $club = $this->_ownClub($id);
            if ($club === null || $club->external_club_id === null) {
                $missing[] = $id;
            }
        }

        return $missing;
    }

    /**
     * Back to the view the admin was working in, filter and season intact.
     *
     * A string URL rather than a routing array: this runs at the end of every write
     * action, and there is no reason for a redirect to be able to fail route matching.
     */
    private function _back(): \Cake\Http\Response
    {
        $query = array_filter([
            'filter' => (string)$this->request->getData('filter'),
            'year'   => (string)$this->request->getData('year'),
        ]);

        return $this->redirect('/admin/swim/swimmers' . ($query ? '?' . http_build_query($query) : ''));
    }
}
