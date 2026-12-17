<?php
declare(strict_types=1);

namespace App\Service;

use App\Lib\PersonName;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Guest attendance that looks like it belongs to one of the season's members.
 *
 * A swimmer usually tries the club before registering, and those first practices are entered as a
 * guest -- a name a coach typed at the side of the pool. Until it is moved across, that attendance
 * counts towards nobody: not their package allowance, not their swimmer page, and the coaching
 * hours belong to no one.
 *
 * ## What a coach actually types
 *
 * Not a full name. Of twenty-five guest rows in one season, thirteen were a bare first name --
 * "Brielle", "Ilya", "Gwen" -- one was "Odette B", and the full ones included "Anais
 * Verbeek" for a member spelled Anaïs. So the match has to work from a first name, and when a
 * first name does not single somebody out, it has to say so and let a person decide rather than
 * guess. Every candidate carries the reason it is being offered.
 *
 * ## Why there is no "registered afterwards" rule
 *
 * There was one, and it was wrong. It excluded a swimmer who registered the same afternoon as the
 * practice, and a member whose name a coach shortened because they had never needed the surname --
 * both of which are exactly the rows somebody wants to fix. Whether they joined before or after
 * does not change whose attendance it is. It is shown as a reason instead, alongside whether they
 * have swum other practices this season as a member, and the decision stays with the reader.
 *
 * ## Before or after, in whose time
 *
 * A registration's `created` is an instant, stored in UTC; a practice's `date` is the club's wall
 * clock. The ORM hands `created` back in the club's timezone, and only then is it compared as a
 * date -- compared as stored, a registration made on the evening of a practice read as the next day.
 */
class GuestAttendanceMatches
{
    use LocatorAwareTrait;

    /** Best first. The order candidates are offered in, and nothing else. */
    private const CONFIDENCE = ['exact', 'close', 'first_initial', 'first_exact', 'first_prefix'];

    /** A shortened first name has to be at least this long to be worth offering. */
    private const MIN_PREFIX = 3;

    /**
     * Every guest row in this season that resembles one of its members, with its candidates.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forSeason(int $seasonId): array
    {
        $guests = $this->fetchTable('SeasonPracticeGuests')->unhydratedFind()
            ->select([
                'id' => 'SeasonPracticeGuests.id',
                'name' => 'SeasonPracticeGuests.name',
                'lane' => 'SeasonPracticeGuests.lane',
                'season_practice_id' => 'SeasonPracticeGuests.season_practice_id',
                'date' => 'SeasonPractices.date',
            ])
            ->innerJoinWith('SeasonPractices')
            ->where(['SeasonPractices.season_id' => $seasonId])
            ->orderBy(['SeasonPractices.date' => 'ASC', 'SeasonPracticeGuests.id' => 'ASC'])
            ->all()
            ->toList();

        if (!$guests) {
            return [];
        }

        $members = $this->members($seasonId);
        if (!$members) {
            return [];
        }

        $dismissed = $this->dismissedPairs($seasonId);
        $matches = [];

        foreach ($guests as $guest) {
            $candidates = [];
            $date = $guest['date']->format('Y-m-d');

            foreach ($members as $member) {
                $level = $this->levelFor((string)$guest['name'], $member);
                if ($level === null) {
                    continue;
                }
                if (isset($dismissed[$guest['id'] . '|' . $member['user_id']])) {
                    continue;
                }

                $candidates[] = [
                    'membership_id' => $this->membershipFor($member, $date),
                    'user_id' => (string)$member['user_id'],
                    'member_name' => $member['name'],
                    'level' => $level,
                    'registered_after' => $this->joinedAfter($member, $date),
                    'other_attendances' => (int)$member['attendances'],
                ];
            }

            if (!$candidates) {
                continue;
            }

            // Best first, and a settled order when two are equally good, so the list does not
            // reshuffle between one page load and the next.
            usort($candidates, function (array $a, array $b): int {
                return [array_search($a['level'], self::CONFIDENCE, true), $a['member_name']]
                    <=> [array_search($b['level'], self::CONFIDENCE, true), $b['member_name']];
            });

            $matches[] = [
                'guest_id' => (int)$guest['id'],
                'guest_name' => (string)$guest['name'],
                'lane' => $guest['lane'] !== null ? (int)$guest['lane'] : null,
                'practice_id' => (int)$guest['season_practice_id'],
                'date' => $date,
                'candidates' => $candidates,
            ];
        }

        return $matches;
    }

    /**
     * Is this membership one of the ones offered for this guest row?
     *
     * The ids arrive from a form, and moving an arbitrary guest onto an arbitrary registration is
     * not something this screen can do.
     *
     * @return array<string, mixed>|null The candidate, with its guest row under `match`.
     */
    public function offered(int $seasonId, int $guestId, string $membershipId): ?array
    {
        foreach ($this->forSeason($seasonId) as $match) {
            if ($match['guest_id'] !== $guestId) {
                continue;
            }
            foreach ($match['candidates'] as $candidate) {
                if ($candidate['membership_id'] === $membershipId) {
                    return $candidate + ['match' => $match];
                }
            }
        }

        return null;
    }

    /**
     * Turn one guest row into attendance against the member's registration.
     *
     * The lane comes across, because that is a fact about the practice and not about how the
     * swimmer was recorded. If the member is already marked present for that practice -- somebody
     * added them by hand in the meantime -- the guest row is simply removed rather than duplicated.
     */
    public function convert(int $guestId, string $membershipId): bool
    {
        $guests = $this->fetchTable('SeasonPracticeGuests');
        $guest = $guests->find()->where(['SeasonPracticeGuests.id' => $guestId])->first();

        if (!$guest) {
            return false;
        }

        $attendance = $this->fetchTable('SeasonPracticesSeasonMemberships');
        $dismissals = $this->fetchTable('SeasonPracticeGuestDismissals');

        /*
         * Through the tables, one save at a time, so the change history shows the attendance
         * arriving and the guest row going, and who moved it. Not wrapped in a transaction of our
         * own: the history is written when each save's own transaction commits, and inside an
         * outer one that moment never comes, so every row would go unrecorded. The order makes a
         * failure part-way harmless instead -- the guest row goes last, so if anything before it
         * fails the row is still offered, and doing it again finds the attendance already there.
         */
        $already = $attendance->exists([
            'season_practice_id' => $guest->get('season_practice_id'),
            'season_membership_id' => $membershipId,
        ]);
        if (!$already) {
            $present = $attendance->newEntity([
                'season_practice_id' => $guest->get('season_practice_id'),
                'season_membership_id' => $membershipId,
                'lane' => $guest->get('lane'),
            ]);
            // Refused because they were marked present in the same moment is what was wanted.
            if (!$attendance->save($present) && !isset($present->getError('season_membership_id')['_isUnique'])) {
                return false;
            }
        }

        foreach ($dismissals->find()->where(['season_practice_guest_id' => $guest->get('id')]) as $dismissal) {
            if (!$dismissals->delete($dismissal)) {
                return false;
            }
        }

        return $guests->delete($guest);
    }

    /**
     * Somebody has said this guest is none of the people offered for it.
     *
     * Every candidate is recorded, not just the one on screen: the answer is about the guest row,
     * and leaving the others would bring the same row back tomorrow with a different name beside it.
     *
     * @param array<int, string> $userIds
     */
    public function dismiss(int $guestId, array $userIds, ?string $by): void
    {
        $dismissals = $this->fetchTable('SeasonPracticeGuestDismissals');

        foreach (array_unique($userIds) as $userId) {
            // A pair already dismissed fails the table's uniqueness rule and is left as it is:
            // two people answering the same card is not an error.
            $dismissals->save($dismissals->newEntity([
                'season_practice_guest_id' => $guestId,
                'user_id' => $userId,
                'created_by' => $by,
            ]));
        }
    }

    // ── Matching ──────────────────────────────────────────────────────────────

    /**
     * How this guest's name resembles this member's, or null if it does not.
     *
     * @param array<string, mixed> $member
     */
    private function levelFor(string $guestName, array $member): ?string
    {
        $first = (string)$member['first_name'];
        $last = (string)$member['last_name'];

        if (PersonName::same($guestName, trim($first . ' ' . $last))) {
            return 'exact';
        }

        [$guestFirst, $guestLast] = PersonName::split($guestName);
        if ($guestLast !== '' && PersonName::nearlyTheSame($guestFirst, $guestLast, $first, $last)) {
            return 'close';
        }

        $tokens = array_values(array_filter(
            preg_split('/\s+/', PersonName::normalise($guestName)) ?: [],
        ));
        $memberFirst = PersonName::normalise($first);
        $memberLast = PersonName::normalise($last);

        if ($memberFirst === '' || !$tokens) {
            return null;
        }

        // "Odette B" -- a first name and the initial of a surname the coach did not write out.
        if (count($tokens) === 2 && strlen($tokens[1]) === 1) {
            $initialFits = $memberLast !== '' && $tokens[1] === substr($memberLast, 0, 1);

            return $tokens[0] === $memberFirst && $initialFits ? 'first_initial' : null;
        }

        if (count($tokens) !== 1) {
            return null;
        }
        if ($tokens[0] === $memberFirst) {
            return 'first_exact';
        }

        // "Gwen" for Gwendolyn. Bounded at three characters: "Al" would reach half the club.
        if (strlen($tokens[0]) >= self::MIN_PREFIX && str_starts_with($memberFirst, $tokens[0])) {
            return 'first_prefix';
        }

        return null;
    }

    /**
     * The season's members, one row each, with the memberships they hold.
     *
     * By person rather than by registration: a season sold as two sessions gives one swimmer two
     * membership rows, and offering the same name twice with no way to tell them apart is worse
     * than useless.
     *
     * @return array<int, array<string, mixed>>
     */
    private function members(int $seasonId): array
    {
        $attendances = $this->fetchTable('SeasonPracticesSeasonMemberships')->find();
        $attendances
            ->select(['n' => $attendances->func()->count('*')])
            ->where(['SeasonPracticesSeasonMemberships.season_membership_id' => $attendances->identifier(
                'SeasonMemberships.id',
            )]);

        $rows = $this->fetchTable('SeasonMemberships')->unhydratedFind()
            ->select([
                'membership_id' => 'SeasonMemberships.id',
                'user_id' => 'SeasonMemberships.user_id',
                'created' => 'SeasonMemberships.created',
                'first_name' => 'Users.first_name',
                'last_name' => 'Users.last_name',
                'attendances' => $attendances,
            ])
            ->innerJoinWith('Users')
            ->where([
                'SeasonMemberships.season_id' => $seasonId,
                'SeasonMemberships.is_cancelled' => false,
            ])
            ->orderBy(['SeasonMemberships.created' => 'ASC'])
            ->all()
            ->toList();

        $byUser = [];
        foreach ($rows as $row) {
            $userId = (string)$row['user_id'];
            if (!isset($byUser[$userId])) {
                $byUser[$userId] = [
                    'user_id' => $userId,
                    'first_name' => (string)$row['first_name'],
                    'last_name' => (string)$row['last_name'],
                    'name' => trim($row['first_name'] . ' ' . $row['last_name']),
                    'memberships' => [],
                    'attendances' => 0,
                ];
            }
            $byUser[$userId]['memberships'][] = [
                'id' => (string)$row['membership_id'],
                'created' => $row['created'],
            ];
            $byUser[$userId]['attendances'] += (int)$row['attendances'];
        }

        return array_values($byUser);
    }

    /**
     * Which of this person's registrations the attendance belongs on.
     *
     * The one they held when the practice was swum -- the latest that already existed. A practice
     * before any of them falls to the earliest, which is the only registration it could mean.
     *
     * @param array<string, mixed> $member
     */
    private function membershipFor(array $member, string $practiceDate): string
    {
        $chosen = null;
        foreach ($member['memberships'] as $membership) {
            if ($membership['created'] && $membership['created']->format('Y-m-d') <= $practiceDate) {
                $chosen = $membership['id'];
            }
        }

        return $chosen ?? $member['memberships'][0]['id'];
    }

    /**
     * Did every one of this person's registrations come after the practice?
     *
     * Shown as a reason rather than used as a filter: it is the "tried the club, then joined"
     * story, which is the commonest case but not the only one.
     *
     * @param array<string, mixed> $member
     */
    private function joinedAfter(array $member, string $practiceDate): bool
    {
        foreach ($member['memberships'] as $membership) {
            if (!$membership['created']) {
                return false;
            }
            if ($membership['created']->format('Y-m-d') <= $practiceDate) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, true> */
    private function dismissedPairs(int $seasonId): array
    {
        $pairs = [];
        $rows = $this->fetchTable('SeasonPracticeGuestDismissals')->unhydratedFind()
            ->select(['season_practice_guest_id', 'user_id'])
            ->innerJoinWith('SeasonPracticeGuests.SeasonPractices')
            ->where(['SeasonPractices.season_id' => $seasonId])
            ->all();

        foreach ($rows as $row) {
            $pairs[$row['season_practice_guest_id'] . '|' . $row['user_id']] = true;
        }

        return $pairs;
    }
}
