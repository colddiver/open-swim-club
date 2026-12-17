<?php
declare(strict_types=1);

namespace App\Service\Email;

use App\Model\Entity\ClubEvent;
use App\Model\Entity\EmailLog;
use App\Service\HtmlSanitizer;
use Cake\Datasource\EntityInterface;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\I18n\I18n;
use Cake\I18n\Number;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\Routing\Router;
use IntlDateFormatter;

/**
 * Group emails and the club events they are about.
 *
 * Executives announced events by email without creating them, so the event was missing from the
 * calendar, its page, the RSVP and the next newsletter. Three things here make the right order
 * the easy one and catch the rest:
 *
 * - prefill(): a campaign started from an event, written from the event in every language, with
 *   the link to its page;
 * - check(): before a campaign goes, the dates it names (CampaignDates), each with the club events
 *   and meets already on that day, so a date with nothing on it shows up while the email can still
 *   wait for its event;
 * - link() / announcements(): which events a sent campaign announced, kept both ways.
 */
final class CampaignEvents
{
    use LocatorAwareTrait;

    /**
     * The calendar for each date the email names.
     *
     * @param list<string> $texts Subjects and bodies, HTML or plain.
     * @param \Cake\I18n\Date $reference The day the email goes out.
     * @return list<array{
     *     date: string,
     *     label: string,
     *     quotes: list<string>,
     *     weekdayProblem: string|null,
     *     events: list<array{id: int, name: string, time: string, url: string}>,
     *     meets: list<array{id: int, name: string, url: string}>
     * }>
     */
    public function check(array $texts, Date $reference): array
    {
        $found = CampaignDates::find($texts, $reference);
        if ($found === []) {
            return [];
        }
        $days = array_map(fn(array $f): string => $f['date']->format('Y-m-d'), $found);
        $events = $this->eventsOn($days);
        $meets = $this->meetsOn($found[0]['date'], end($found)['date']);

        $out = [];
        foreach ($found as $f) {
            $date = $f['date'];
            $day = $date->format('Y-m-d');
            $onDay = array_values(array_filter(
                $meets,
                fn(array $m): bool => $m['from'] <= $day && $day <= $m['to'],
            ));
            $out[] = [
                'date' => $day,
                'label' => $date->i18nFormat(IntlDateFormatter::FULL),
                'quotes' => $f['quotes'],
                'weekdayProblem' => $f['weekdayMismatch'] === null ? null : __(
                    '{0} is a {1}, but the email says {2}.',
                    $date->i18nFormat(IntlDateFormatter::LONG),
                    $date->i18nFormat('EEEE'),
                    self::weekdayName($f['weekdayMismatch']),
                ),
                'events' => $events[$day] ?? [],
                'meets' => array_map(
                    fn(array $m): array => ['id' => $m['id'], 'name' => $m['name'], 'url' => $m['url']],
                    $onDay,
                ),
            ];
        }

        return $out;
    }

    /**
     * A campaign written from an event, in every language: subject, body, and its season.
     *
     * @param int $eventId Club event.
     * @param list<string> $locales Configured locales.
     * @return array{club_event_id: int, season_id: int, name: string, subjects: array<string, string>, bodies: array<string, string>}|null
     */
    public function prefill(int $eventId, array $locales): ?array
    {
        /** @var \App\Model\Entity\ClubEvent|null $event */
        $event = $this->fetchTable('ClubEvents')->find('translations')
            ->where(['ClubEvents.id' => $eventId])
            ->first();
        if ($event === null) {
            return null;
        }
        $place = $event->place_id !== null
            ? $this->fetchTable('Places')->find('translations')->where(['Places.id' => $event->place_id])->first()
            : null;

        $url = Router::url(
            ['prefix' => false, 'plugin' => false, 'controller' => 'ClubEvents', 'action' => 'view', $event->id],
            true,
        );
        $current = I18n::getLocale();
        $subjects = [];
        $bodies = [];
        try {
            foreach ($locales as $locale) {
                I18n::setLocale($locale);
                $name = self::translated($event, 'name', $locale);
                $placeName = $place !== null
                    ? self::translated($place, 'name', $locale)
                    : (string)$event->legacy_location;
                $subjects[$locale] = __('{0} — {1}', $name, $event->date->i18nFormat(IntlDateFormatter::LONG, $locale));
                $bodies[$locale] = $this->body($event, $locale, $name, $placeName, $url);
            }
        } finally {
            I18n::setLocale($current);
        }

        return [
            'club_event_id' => $event->id,
            'season_id' => $event->season_id,
            'name' => self::translated($event, 'name', $current),
            'subjects' => $subjects,
            'bodies' => $bodies,
        ];
    }

    /**
     * Record that a sent campaign announced these events. Ids that are not events are ignored.
     *
     * @param int $logId The campaign's email log.
     * @param array<mixed> $eventIds Club event ids, as posted.
     * @return int How many links were made.
     */
    public function link(int $logId, array $eventIds): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $eventIds), fn(int $id): bool => $id > 0)));
        if ($ids === []) {
            return 0;
        }
        $existing = $this->fetchTable('ClubEvents')->find()
            ->select(['ClubEvents.id'])
            ->where(['ClubEvents.id IN' => $ids])
            ->all()
            ->extract('id')
            ->toList();
        $links = $this->fetchTable('EmailLogClubEvents');
        $made = 0;
        foreach ($existing as $id) {
            if ($links->save($links->newEntity(['email_log_id' => $logId, 'club_event_id' => (int)$id]))) {
                $made++;
            }
        }

        return $made;
    }

    /**
     * The campaigns that announced an event, newest first.
     *
     * @param int $eventId Club event.
     * @return list<\App\Model\Entity\EmailLog>
     */
    public function announcements(int $eventId): array
    {
        $logs = $this->fetchTable('EmailLogs')->find()
            ->innerJoinWith('EmailLogClubEvents', fn($q) => $q->where(['EmailLogClubEvents.club_event_id' => $eventId]))
            ->orderBy(['EmailLogs.sent_at' => 'DESC'])
            ->all();
        $out = [];
        foreach ($logs as $log) {
            if ($log instanceof EmailLog) {
                $out[] = $log;
            }
        }

        return $out;
    }

    /**
     * The events a campaign announced.
     *
     * @param int $logId Email log.
     * @return list<\App\Model\Entity\ClubEvent>
     */
    public function announced(int $logId): array
    {
        $events = $this->fetchTable('ClubEvents')->find()
            ->innerJoinWith('EmailLogClubEvents', fn($q) => $q->where(['EmailLogClubEvents.email_log_id' => $logId]))
            ->orderBy(['ClubEvents.date' => 'ASC'])
            ->all();
        $out = [];
        foreach ($events as $event) {
            if ($event instanceof ClubEvent) {
                $out[] = $event;
            }
        }

        return $out;
    }

    /**
     * @param list<string> $days Y-m-d
     * @return array<string, list<array{id: int, name: string, time: string, url: string, page: string}>>
     */
    public function eventsOn(array $days): array
    {
        $out = [];
        $events = $this->fetchTable('ClubEvents')->find()
            ->where(['ClubEvents.date IN' => $days])
            ->orderBy(['ClubEvents.date' => 'ASC', 'ClubEvents.start_time' => 'ASC'])
            ->all();
        /** @var \App\Model\Entity\ClubEvent $e */
        foreach ($events as $e) {
            $time = $e->start_time !== null ? $e->start_time->i18nFormat(IntlDateFormatter::SHORT) : '';
            $out[$e->date->format('Y-m-d')][] = [
                'id' => $e->id,
                'name' => (string)$e->name,
                'time' => $time,
                'url' => Router::url(
                    ['prefix' => 'Admin/Club', 'plugin' => false, 'controller' => 'Events', 'action' => 'view', $e->id],
                ),
                // The page members answer on, absolute because it goes into an email.
                'page' => Router::url(
                    ['prefix' => false, 'plugin' => false, 'controller' => 'ClubEvents', 'action' => 'view', $e->id],
                    true,
                ),
            ];
        }

        return $out;
    }

    /**
     * Meets overlapping the span, with the days each covers. Meet times are wall-clock.
     *
     * @return list<array{id: int, name: string, url: string, from: string, to: string}>
     */
    public function meetsOn(Date $first, Date $last): array
    {
        $start = new DateTime($first->format('Y-m-d') . ' 00:00:00');
        $end = new DateTime($last->addDays(1)->format('Y-m-d') . ' 00:00:00');
        $meets = $this->fetchTable('Meets')->find()
            ->where(['Meets.start_datetime <' => $end])
            ->where(fn($exp) => $exp->or([
                'Meets.end_datetime >=' => $start,
                $exp->and([$exp->isNull('Meets.end_datetime'), 'Meets.start_datetime >=' => $start]),
            ]))
            ->orderBy(['Meets.start_datetime' => 'ASC'])
            ->all();
        $out = [];
        /** @var \App\Model\Entity\Meet $m */
        foreach ($meets as $m) {
            if ($m->start_datetime === null) {
                continue;
            }
            $out[] = [
                'id' => $m->id,
                'name' => (string)$m->name,
                'url' => Router::url(
                    ['prefix' => 'Admin/Meet', 'plugin' => false, 'controller' => 'Meets', 'action' => 'view', $m->id],
                ),
                'from' => $m->start_datetime->format('Y-m-d'),
                'to' => ($m->end_datetime ?? $m->start_datetime)->format('Y-m-d'),
            ];
        }

        return $out;
    }

    /**
     * The email body for one language: what, when, where, the description, and the event's page.
     */
    private function body(ClubEvent $event, string $locale, string $name, string $placeName, string $url): string
    {
        $when = $event->date->i18nFormat(IntlDateFormatter::FULL, $locale);
        if ($event->start_time !== null) {
            $start = $event->start_time->i18nFormat(IntlDateFormatter::SHORT, $locale);
            $when = $event->end_time !== null
                ? __('{0}, {1} to {2}', $when, $start, $event->end_time->i18nFormat(IntlDateFormatter::SHORT, $locale))
                : __('{0}, {1}', $when, $start);
        }
        $lines = ['<strong>' . h(__('When:')) . '</strong> ' . h($when)];
        if ($placeName !== '') {
            $lines[] = '<strong>' . h(__('Where:')) . '</strong> ' . h($placeName);
        }
        if ((float)$event->cost > 0) {
            // Named, because a command has no currency of its own: it printed "¤12.50".
            $currency = $this->fetchTable('SiteSettings')->currency();
            $cost = Number::currency((float)$event->cost, $currency, ['locale' => $locale]);
            $lines[] = '<strong>' . h(__('Cost:')) . '</strong> ' . h($cost);
        }
        $html = '<p><strong>' . h($name) . '</strong></p><p>' . implode('<br>', $lines) . '</p>';

        $description = self::translated($event, 'description', $locale);
        if ($description !== '') {
            $decoded = html_entity_decode($description, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $html .= (string)HtmlSanitizer::clean($decoded);
        }

        $link = h(__('See the event and let us know if you are coming'));

        return $html . '<p><a href="' . h($url) . '">' . $link . '</a></p>';
    }

    /**
     * A translated field in one language, falling back to the record's own value.
     */
    private static function translated(EntityInterface $entity, string $field, string $locale): string
    {
        $value = null;
        if (method_exists($entity, 'translation')) {
            $value = $entity->translation($locale)->get($field);
        }

        return trim((string)($value ?: $entity->get($field)));
    }

    /**
     * The name of an ISO weekday in the current language.
     */
    private static function weekdayName(int $iso): string
    {
        // 2026-01-05 was a Monday.
        return (new Date('2026-01-05'))->addDays($iso - 1)->i18nFormat('EEEE');
    }
}
