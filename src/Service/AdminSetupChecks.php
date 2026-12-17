<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Table\SiteSettingsTable;
use App\Service\Email\CampaignCheck;
use App\Service\Swim\SwimServiceRegistry;
use Cake\ORM\TableRegistry;
use Throwable;

/**
 * Configuration gaps that make a feature fail quietly, surfaced to admins.
 *
 * These are not validation errors — nothing is broken from the app's point of view.
 * They are settings that are simply absent, where the consequence is a feature that
 * accepts input and discards it. An empty swim_age_groups is the case that prompted
 * this: every swimmer's time needs an age group (only a relay has none), so every
 * path that records a time silently dropped everything, and nothing said so.
 *
 * Each check is one cheap indexed count. Add one only when the failure is genuinely
 * silent — a banner that cries about things an admin can already see becomes wallpaper,
 * and then the real warning goes unread too.
 */
class AdminSetupChecks
{
    /**
     * @return array<int, array{id: string, title: string, detail: string, url: string, action: string}>
     */
    public static function all(bool $isSuperuser = false): array
    {
        $issues = [];

        $checks = [
            self::ageGroups(),
            self::ownClubCode(),
            self::announcedEvents(),
            $isSuperuser ? self::executivesToDecide() : null,
            $isSuperuser ? self::siteAddress() : null,
        ];
        foreach ($checks as $issue) {
            if ($issue !== null) {
                $issues[] = $issue;
            }
        }

        return $issues;
    }

    /**
     * An executive asked for somebody to be added to the committee, or removed, and waits. Only a superuser
     * can answer, so only a superuser is told.
     *
     * @return array{id: string, title: string, detail: string, url: string, action: string}|null
     */
    private static function executivesToDecide(): ?array
    {
        $waiting = TableRegistry::getTableLocator()->get('ClubExecutiveRequests')->find()
            ->where(['waiting' => true])
            ->count();
        if ($waiting === 0) {
            return null;
        }

        return [
            'id' => 'executive_requests_waiting',
            'title' => __n(
                '{0} change to the executives waits for you.',
                '{0} changes to the executives wait for you.',
                $waiting,
                $waiting,
            ),
            'detail' => __('An executive asked for it, and only a superuser can decide.'),
            'url' => '/admin/club/executive-requests',
            'action' => __('Decide'),
        ];
    }

    /**
     * Without its own address, the site builds the link of a password reset on the name the request asked
     * for, which whoever sends the request chooses.
     *
     * @return array{id: string, title: string, detail: string, url: string, action: string}|null
     */
    private static function siteAddress(): ?array
    {
        $settings = TableRegistry::getTableLocator()->get('SiteSettings');
        if (!$settings instanceof SiteSettingsTable || $settings->fullBaseUrl() !== null) {
            return null;
        }

        return [
            'id' => 'site_address_missing',
            'title' => __('The site does not know its own address.'),
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            'detail' => __('Links in emails, a password reset among them, can be made to lead to another site until the Public Base URL is set.'),
            'url' => '/admin/site-settings',
            'action' => __('Set the address'),
        ];
    }

    /**
     * No age groups means no time can be recorded at all.
     *
     * The importer skips any result whose age band it cannot resolve, and the meet
     * timekeeper sheet falls back to an id that does not exist — in both cases the times
     * are simply not saved.
     *
     * There is deliberately no seed and no default set. Bands are a club's own
     * convention: masters swim five-year bands from 18, age-group clubs use single
     * years, and a migration inserting one of those would impose it on every install.
     * /admin/swim/age-groups generates either style or takes them one at a time, so this
     * banner is the mechanism — do not replace it with seeded data.
     */
    private static function ageGroups(): ?array
    {
        if (self::count('SwimAgeGroups') > 0) {
            return null;
        }

        return [
            'id'     => 'swim_age_groups_empty',
            'title'  => __('No age groups are set up.'),
            'detail' => __('Swim times cannot be recorded without them — results entered at a meet or imported from a service are discarded rather than saved. Set the bands your club uses; there is no default.'),
            'url'    => '/admin/swim/age-groups',
            'action' => __('Set up age groups'),
        ];
    }

    /**
     * A swim service is on but we have not said which club code is ours.
     *
     * Eligibility then falls open and every imported time counts towards club records,
     * including the ones a member swam for another club.
     */
    private static function ownClubCode(): ?array
    {
        $enabled = SwimServiceRegistry::enabled();
        if (!$enabled) {
            return null;
        }

        try {
            $codes = TableRegistry::getTableLocator()->get('SwimServiceClubs')->ownClubCodes();
        } catch (Throwable) {
            return null;
        }
        if ($codes) {
            return null;
        }

        return [
            'id'     => 'swim_own_club_missing',
            'title'  => __('No club code is marked as ours.'),
            'detail' => __('Every imported time counts towards club records until one is, including times a member swam for another club.'),
            'url'    => '/admin/swim/service-clubs',
            'action' => __('Set the club code'),
        ];
    }

    /**
     * Club events that went out in a group email and never reached the calendar.
     *
     * Silent in the way the others are: the email went, people came, and the event is missing
     * from its page, the RSVP, the next newsletter and the season's record, with nothing on any
     * screen to say so. Only findings of a model reading sent emails count (CampaignCheck), so
     * a club without AI never sees this. It goes when each one is created, linked or dismissed.
     */
    private static function announcedEvents(): ?array
    {
        try {
            $count = (new CampaignCheck())->countOutstanding();
        } catch (Throwable) {
            return null;
        }
        if ($count === 0) {
            return null;
        }

        return [
            'id'     => 'announced_events_missing',
            'title'  => __n(
                'A group email announced a club event or extra practice that is not in the calendar.',
                'Group emails announced {0} club events or extra practices that are not in the calendar.',
                $count,
                $count,
            ),
            'detail' => __(
                'Members cannot say they are coming, and the newsletter and the season leave it out. '
                . 'Create it, say which event it is, or dismiss it.',
            ),
            'url'    => '/admin/email/announced-events',
            'action' => __('Review them'),
        ];
    }

    /**
     * Row count, treating an unreadable table as "nothing to report".
     *
     * A missing table means migrations have not run, which the setup wizard already
     * handles — complaining here would only add noise to a half-built database.
     */
    private static function count(string $table): int
    {
        try {
            return TableRegistry::getTableLocator()->get($table)->find()->count();
        } catch (Throwable) {
            return 1;
        }
    }
}
