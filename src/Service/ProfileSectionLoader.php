<?php
declare(strict_types=1);

namespace App\Service;

use App\Lib\SwimmerStats;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;

/**
 * Loads the data behind one lazily-fetched profile section.
 *
 * The member's own profile and the admin's view of a member show the same
 * sections -- club roles, orders, events, awards, personal bests, meet history.
 * The queries used to live inside UsersController::profileSection() and were
 * reachable only as the signed-in identity, so an administrator looking at
 * somebody else's record could not be shown any of it. Pulling them here lets
 * both controllers ask for a section by user id and render the same fragment.
 *
 * Returns view variables, or null for a section name it does not know.
 */
class ProfileSectionLoader
{
    use LocatorAwareTrait;

    public const SECTIONS = [
        'club-roles', 'store-orders', 'events', 'awards',
        'swimmer-stats', 'personal-bests', 'swimmer-profile', 'meet-history', 'practice-times',
    ];

    /**
     * @param string $section One of SECTIONS.
     * @param string $userId  Whose profile is being read.
     * @param string $locale  Language for translated names ('en' | 'fr').
     * @return array<string, mixed>|null Null when the section name is unknown.
     */
    public function load(string $section, string $userId, string $locale = 'en'): ?array
    {
        return match ($section) {
            'club-roles'      => $this->clubRoles($userId),
            'store-orders'    => $this->storeOrders($userId),
            'events'          => $this->events($userId),
            'awards'          => $this->awards($userId),
            'swimmer-stats'   => $this->swimmerStats($userId),
            'personal-bests'  => $this->personalBests($userId),
            'swimmer-profile' => $this->swimmerProfile($userId),
            'meet-history'    => $this->meetHistory($userId, $locale),
            'practice-times'  => ['practiceTimes' => (new PracticeTimeComparison($locale))->forSwimmer($userId)],
            default           => null,
        };
    }

    private function clubRoles(string $uid): array
    {
        $executives = $this->fetchTable('ClubExecutives')->find()
            ->where(['ClubExecutives.user_id' => $uid])
            ->contain(['Seasons', 'ClubExecutiveRoles'])
            ->orderBy(['Seasons.start_date' => 'DESC'])
            ->all()->toList();
        $coaches = $this->fetchTable('ClubCoaches')->find()
            ->where(['ClubCoaches.user_id' => $uid])
            ->contain(['Seasons'])
            ->orderBy(['Seasons.start_date' => 'DESC'])
            ->all()->toList();
        $committeeMembers = $this->fetchTable('ClubCommitteeMembers')->find()
            ->where(['ClubCommitteeMembers.user_id' => $uid])
            ->contain(['Seasons', 'ClubCommittees'])
            ->orderBy(['Seasons.start_date' => 'DESC'])
            ->all()->toList();

        return compact('executives', 'coaches', 'committeeMembers');
    }

    private function storeOrders(string $uid): array
    {
        $orderItems = $this->fetchTable('StoreOrderItems')->find()
            ->matching('StoreOrders', fn($q) => $q->where(['StoreOrders.user_id' => $uid]))
            ->contain(['StoreProductVariants' => ['StoreProducts'], 'StoreOrders'])
            ->orderBy(['StoreOrderItems.created' => 'DESC'])
            ->all()->toList();

        return compact('orderItems');
    }

    private function events(string $uid): array
    {
        $eventParticipants = $this->fetchTable('ClubEventParticipants')->find()
            ->where(['ClubEventParticipants.user_id' => $uid])
            ->contain(['ClubEvents'])
            ->orderBy(['ClubEvents.date' => 'DESC'])
            ->all()->toList();

        return compact('eventParticipants');
    }

    private function awards(string $uid): array
    {
        $awardRecipients = $this->fetchTable('ClubAwardRecipients')->find()
            ->where(['ClubAwardRecipients.user_id' => $uid])
            ->contain(['Seasons', 'ClubAwards'])
            ->orderBy(['Seasons.start_date' => 'DESC'])
            ->all()->toList();

        return compact('awardRecipients');
    }

    private function swimmerStats(string $uid): array
    {
        $swimmerStats = SwimmerStats::loadMeetStats($uid);

        return compact('swimmerStats');
    }

    private function personalBests(string $uid): array
    {
        $orderedEvents = SwimmerStats::orderedEvents();
        $strokeOrder   = SwimmerStats::strokeOrder();
        $bests         = SwimmerStats::loadPersonalBests($uid);

        return compact('orderedEvents', 'strokeOrder', 'bests');
    }

    private function swimmerProfile(string $uid): array
    {
        $swimmerStats  = SwimmerStats::loadMeetStats($uid);
        $orderedEvents = SwimmerStats::orderedEvents();
        $strokeOrder   = SwimmerStats::strokeOrder();
        $bests         = SwimmerStats::loadPersonalBests($uid);

        return compact('swimmerStats', 'orderedEvents', 'strokeOrder', 'bests')
            + ['practiceStats' => null];
    }

    private function meetHistory(string $uid, string $locale): array
    {
        // Strokes are followed only as far as their id and mapped to codes, and meets are
        // joined by table name: both are translated, and joining them through the ORM's
        // associations fails. Meet names come in a second query, in the reader's language
        // with an English fallback.
        /** @var \App\Model\Table\SwimTimeEntriesTable $entries */
        $entries = $this->fetchTable('SwimTimeEntries');
        $strokes = $entries->strokeCodes();

        $query = $entries->unhydratedFind();
        $query->getSelectTypeMap()->addDefaults(['start_datetime' => 'datetime']);
        $rows = $query
            ->select([
                'meet_id'                 => 'SwimTimeEntries.meet_id',
                'start_datetime'          => 'Meets.start_datetime',
                'swim_course_id'          => 'Meets.swim_course_id',
                'stroke_id'               => 'SwimEventDefinitions.swim_stroke_id',
                'distance'                => $entries->wholeMetres($query),
                'time'                    => 'SwimTimeEntries.time',
                'club_code'               => 'SwimTimeEntries.club_code',
                'counts_for_club_records' => 'SwimTimeEntries.counts_for_club_records',
            ])
            ->innerJoinWith('SwimTimeEntrySwimmers', fn(SelectQuery $q) => $q
                ->where(['SwimTimeEntrySwimmers.user_id' => $uid]))
            ->innerJoin(['Meets' => 'meets'], ['Meets.id' => $query->identifier('SwimTimeEntries.meet_id')])
            ->innerJoinWith('SwimEvents.SwimEventDefinitions', fn(SelectQuery $q) => $q
                ->where(['SwimEventDefinitions.is_relay' => false]))
            ->where([
                'SwimTimeEntries.is_valid' => true,
                'SwimTimeEntries.time IS NOT' => null,
                'SwimTimeEntries.time >' => 0,
            ])
            ->orderBy(['Meets.start_datetime' => 'DESC'])
            ->orderBy($entries->strokeOrder($query, $strokes))
            ->orderBy(['SwimEventDefinitions.distance' => 'ASC'])
            ->all()
            ->toList();

        $meetNames = $entries->meetNames(array_column($rows, 'meet_id'), $locale);

        $meetHistory = [];
        foreach ($rows as $row) {
            $mid = (int)$row['meet_id'];
            if (!isset($meetHistory[$mid])) {
                $meetHistory[$mid] = [
                    'meet_id'  => $mid,
                    'name'     => $meetNames[$mid] ?? '' ?: __('Unknown meet'),
                    'date'     => $row['start_datetime']?->format('Y-m-d'),
                    'course'   => (int)$row['swim_course_id'],
                    // The club a swimmer represented is per entry, but it is the
                    // same across one meet -- so it belongs on the meet header.
                    'club_code'        => $row['club_code'] ?: null,
                    'counts_for_club_records' => (bool)$row['counts_for_club_records'],
                    'entries'  => [],
                ];
            }
            $meetHistory[$mid]['entries'][] = [
                'stroke'   => $strokes[(int)$row['stroke_id']] ?? null,
                'distance' => (int)$row['distance'],
                'time'     => (int)$row['time'],
            ];
        }

        // Pool length rather than "SC"/"LC": those initials are English
        // and went untranslated on a French page, and a length is what a
        // swimmer actually says. Falls back to the acronym for any course
        // whose distance has not been filled in.
        $courseLabels = [];
        foreach ($this->fetchTable('SwimCourses')->find('translations')->all() as $c) {
            $courseLabels[(int)$c->id] = $c->distance
                ? $c->distance . 'm'
                : (string)($c->acronym ?? $c->name ?? '');
        }

        // Stroke names come from swim_strokes, which the club already
        // maintains in both languages. They used to be hardcoded English
        // words run through __() -- and "Back" is also the label on every
        // Back button, so the French catalogue translated the stroke as
        // "Retour". A word cannot mean two things in one catalogue; the
        // reference table already says what a stroke is called.
        $strokeLabels = [];
        foreach ($this->fetchTable('SwimStrokes')->find('translations')->all() as $st) {
            $strokeLabels[(string)$st->code] = (string)($st->name ?? $st->code);
        }

        return compact('meetHistory', 'courseLabels', 'strokeLabels');
    }
}
