<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Datasource\EntityInterface;
use Cake\I18n\Time;
use DateTimeImmutable;
use DateTimeZone;
use IntlDateFormatter;

/**
 * Who may take attendance, run the stopwatch, or enter and delete times at a practice, and when.
 *
 * One place decides, because two would drift: the page hides a button while the endpoint
 * behind it stays open, and the hiding is the only thing anyone tests. Every answer here is
 * consumed by both the view and the actions.
 *
 * Times are compared in the club's own timezone. A practice stores plain wall clock — 19:00
 * means 19:00 at the pool — while PHP runs on App.defaultTimezone, which is UTC unless
 * someone changed it. Comparing the two directly would open the stopwatch three hours early
 * in Atlantic Canada, so the practice's date and time are read as club-local and compared
 * against club-local now.
 */
final class PracticeAccess
{
    /** Attendance opens shortly before the practice, so a coach can set up. */
    public const ATTENDANCE_OPENS_MINUTES_BEFORE = 15;

    /** The stopwatch tolerates a few minutes either side of the scheduled hour. */
    public const STOPWATCH_BUFFER_MINUTES = 5;

    public function __construct(
        private readonly EntityInterface $practice,
        private readonly DateTimeZone $timezone,
        /** Coach, club executive, admin or superuser. */
        private readonly bool $isLeader,
        /** Holds a membership for this practice's season, finished or paid: SeasonMembershipsTable::isMemberOf(). */
        private readonly bool $isMember,
        private readonly ?DateTimeImmutable $now = null,
    ) {}

    public function now(): DateTimeImmutable
    {
        return $this->now ?? new DateTimeImmutable('now', $this->timezone);
    }

    public function timezone(): DateTimeZone
    {
        return $this->timezone;
    }

    /** Coach, club executive, admin or superuser. Carries no time window of its own. */
    public function isLeader(): bool
    {
        return $this->isLeader;
    }

    /**
     * Who is at the practice, in which lane, and their times: names, for the people they swim with.
     * An account is not enough, because anybody can make one.
     */
    public function canSeeSwimmers(): bool
    {
        return $this->isLeader || $this->isMember;
    }

    /**
     * The practice's scheduled start, read as club-local wall clock.
     *
     * Null when the schedule is incomplete — there is then no window to be inside, and
     * every gate below closes rather than guessing.
     */
    public function start(): ?DateTimeImmutable
    {
        return $this->moment('start_time');
    }

    /**
     * When the practice finishes, which is not always on the day it started.
     *
     * A row carries a date and two wall-clock times, so a session running 21:00 to 00:30 stores an
     * end *earlier* than its start. Read literally that is a practice twenty-three hours long and
     * already over, and it dropped out of both the attendance panel and the stopwatch -- the very
     * case OngoingPractice looks at yesterday's date to catch. An end at or before the start means
     * the clock went round, so it belongs to the next day.
     */
    public function end(): ?DateTimeImmutable
    {
        $end = $this->moment('end_time');
        $start = $this->start();
        if ($end === null || $start === null || $end > $start) {
            return $end;
        }

        return $end->modify('+1 day');
    }

    public function attendanceOpensAt(): ?DateTimeImmutable
    {
        return $this->start()?->modify('-' . self::ATTENDANCE_OPENS_MINUTES_BEFORE . ' minutes');
    }

    public function stopwatchOpensAt(): ?DateTimeImmutable
    {
        return $this->start()?->modify('-' . self::STOPWATCH_BUFFER_MINUTES . ' minutes');
    }

    public function stopwatchClosesAt(): ?DateTimeImmutable
    {
        return $this->end()?->modify('+' . self::STOPWATCH_BUFFER_MINUTES . ' minutes');
    }

    /**
     * Taking attendance: leaders only, from shortly before the practice onwards.
     *
     * It stays open afterwards on purpose. Attendance is routinely tidied up after the
     * fact, and a coach who forgot to mark someone should not have to wait a week.
     */
    public function canManageAttendance(): bool
    {
        if (!$this->isLeader || $this->isCancelled()) {
            return false;
        }
        $opens = $this->attendanceOpensAt();

        return $opens !== null && $this->now() >= $opens;
    }

    /**
     * The stopwatch: leaders and registered members, during the practice only.
     *
     * Bounded at both ends, unlike attendance — a time recorded is a time swum, so there is
     * no reason to be entering them a day later.
     */
    public function canUseStopwatch(): bool
    {
        if (!($this->isLeader || $this->isMember) || $this->isCancelled()) {
            return false;
        }
        $opens  = $this->stopwatchOpensAt();
        $closes = $this->stopwatchClosesAt();
        if ($opens === null || $closes === null) {
            return false;
        }
        $now = $this->now();

        return $now >= $opens && $now <= $closes;
    }

    /**
     * Entering a time by hand, or correcting one: leaders only, from the start of the practice on.
     *
     * The stopwatch closes with the practice because a time recorded is a time swum. A time a coach
     * wrote on a clipboard was swum too, and is typed in afterwards, so this one opens when the
     * practice starts and does not close — the way attendance does not.
     */
    public function canEnterTimes(): bool
    {
        if (!$this->isLeader || $this->isCancelled()) {
            return false;
        }
        $start = $this->start();

        return $start !== null && $this->now() >= $start;
    }

    /**
     * Deleting a time: leaders only, at any time.
     *
     * Swimmers time each other with the stopwatch, and a time saved against the wrong name is for a
     * coach to remove — a member who could delete could delete anybody's time.
     */
    public function canDeleteTimes(): bool
    {
        return $this->isLeader;
    }

    /**
     * Looking up the season's swimmers: whoever is taking attendance or holding the stopwatch.
     *
     * The stopwatch's save form searches for the swimmer it timed. The search was gated on
     * attendance alone, so a member could open the stopwatch, time somebody, and never save it.
     */
    public function canSearchSwimmers(): bool
    {
        return $this->canManageAttendance() || $this->canUseStopwatch() || $this->canEnterTimes();
    }

    /** Why entering times is unavailable to a leader, or null when it is available. */
    public function enterTimesUnavailableReason(): ?string
    {
        if ($this->canEnterTimes()) {
            return null;
        }
        if ($this->isCancelled()) {
            return __('This practice was cancelled.');
        }
        if (!$this->isLeader) {
            return __('Only coaches, executives and administrators can enter times by hand.');
        }
        $start = $this->start();
        if ($start === null) {
            return __('This practice has no scheduled time yet.');
        }

        return __('Times can be entered from {0}, when the practice starts.', $this->localTime($start));
    }

    /**
     * Why attendance is unavailable, phrased for whoever is looking at it.
     *
     * Null when it is available. A blank space where a button should be is the one outcome
     * worth avoiding — someone will report it as broken.
     */
    public function attendanceUnavailableReason(): ?string
    {
        if ($this->canManageAttendance()) {
            return null;
        }
        if ($this->isCancelled()) {
            return __('This practice was cancelled.');
        }
        if (!$this->isLeader) {
            return __('Only coaches, executives and administrators can take attendance.');
        }
        $opens = $this->attendanceOpensAt();
        if ($opens === null) {
            return __('This practice has no scheduled time yet.');
        }

        return __('Attendance opens at {0}, {1} minutes before the practice starts.',
            $this->localTime($opens), self::ATTENDANCE_OPENS_MINUTES_BEFORE);
    }

    /** Why the stopwatch is unavailable, or null when it is available. */
    public function stopwatchUnavailableReason(): ?string
    {
        if ($this->canUseStopwatch()) {
            return null;
        }
        if ($this->isCancelled()) {
            return __('This practice was cancelled.');
        }
        if (!($this->isLeader || $this->isMember)) {
            return __('The stopwatch is for registered swimmers, coaches and executives.');
        }
        $opens  = $this->stopwatchOpensAt();
        $closes = $this->stopwatchClosesAt();
        if ($opens === null || $closes === null) {
            return __('This practice has no scheduled time yet.');
        }
        if ($this->now() < $opens) {
            return __('The stopwatch opens at {0}.', $this->localTime($opens));
        }

        return __('The stopwatch closed at {0}.', $this->localTime($closes));
    }

    /** For the "is this set up correctly?" line on the page. */
    public function nowLabel(): string
    {
        return $this->localTime($this->now()) . ' — ' . $this->timezone->getName();
    }

    private function isCancelled(): bool
    {
        return (bool)$this->practice->get('is_cancelled');
    }

    /**
     * Combines the practice's date with one of its times, in the club's timezone.
     *
     * Both come out of the ORM as separate values carrying whatever zone PHP is running in,
     * so only their formatted wall clock is used.
     */
    private function moment(string $timeField): ?DateTimeImmutable
    {
        $date = $this->practice->get('date');
        $time = $this->practice->get($timeField);
        if ($date === null || $time === null) {
            return null;
        }

        try {
            return new DateTimeImmutable(
                $date->format('Y-m-d') . ' ' . $time->format('H:i:s'),
                $this->timezone
            );
        } catch (\Throwable) {
            return null;
        }
    }

    private function localTime(DateTimeImmutable $moment): string
    {
        return (string)(new Time($moment))->i18nFormat(IntlDateFormatter::SHORT);
    }
}
