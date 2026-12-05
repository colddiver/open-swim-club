<?php
declare(strict_types=1);

namespace Feedback\Service;

/**
 * What a token is allowed to do.
 *
 * ## Why these and not one
 *
 * A single `write` scope would be simpler and would make every token as dangerous as the most
 * dangerous thing any token needs to do. The split is by blast radius rather than by tidiness: a
 * deployment pipeline needs to move a report to `released` and say so, and that is all it needs.
 * Giving it the ability to decline a report as well costs nothing today and is the difference
 * between a leaked CI variable being an embarrassment and it being someone's bug report quietly
 * closed as "works as intended".
 *
 * ## What is deliberately absent
 *
 * **Publishing.** `is_public` decides whether a report appears on the public board, and whether a
 * complaint is aired is an editorial judgement, not a deployment step.
 *
 * **Screenshots.** A screenshot is a picture of whatever the reporter had on screen — the reason
 * they are stored outside webroot in the first place. No token reads one; a credential that lives
 * in CI must not be an exfiltration path for them.
 *
 * **Deletion.** Nothing here deletes anything. The API can move a report through its life; it
 * cannot end it.
 */
class ApiScopes
{
    /** Read a report: its narrative, its status, its trail. Never its screenshots. */
    public const REPORTS_READ = 'reports:read';

    /** Move a report's status, and give the decline reason that some statuses require. */
    public const REPORTS_STATUS = 'reports:status';

    /** Post a note — the reply the reporter reads, or an internal one they do not. */
    public const REPORTS_NOTE = 'reports:note';

    /** Set the resolution: what was actually done, in prose. */
    public const REPORTS_RESOLUTION = 'reports:resolution';

    /**
     * How many signed-in people are using the host right now, as a number and nothing else.
     *
     * Not about reports at all: it is here because a deployment already holds a token for this
     * API, and a second credential system for one count would be worse than a scope that sits a
     * little apart. Its own scope, so the pipeline that asks it can be given nothing else.
     */
    public const ACTIVITY_READ = 'activity:read';

    /** @var list<string> Every scope, in the order the settings page offers them. */
    public const ALL = [
        self::REPORTS_READ,
        self::REPORTS_STATUS,
        self::REPORTS_NOTE,
        self::REPORTS_RESOLUTION,
        self::ACTIVITY_READ,
    ];

    /**
     * What each one lets a caller do, for the page that hands them out.
     *
     * Translated here rather than in the template because the API's own refusals name a scope too,
     * and a caller reading "you need reports:status" should see the same words the person who
     * granted it saw.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::REPORTS_READ => __d(
                'feedback',
                'Read reports — the narrative, the status and the trail, never the screenshots',
            ),
            self::REPORTS_STATUS => __d(
                'feedback',
                'Move a report through its statuses, including closing it with a reason',
            ),
            self::REPORTS_NOTE => __d('feedback', 'Post a note on a report, to the reporter or internally'),
            self::REPORTS_RESOLUTION => __d('feedback', 'Record what was done to fix it'),
            self::ACTIVITY_READ => __d(
                'feedback',
                'Count the people signed in and active recently — a number, never who they are',
            ),
        ];
    }

    /**
     * Keep only the scopes this tool knows, once each, in a stable order.
     *
     * Unknown scopes are dropped rather than refused: a stored row naming a scope a later version
     * removed should lose that permission, not become unusable.
     *
     * @param list<string>|string $scopes Space-separated, or already split.
     * @return list<string>
     */
    public static function clean(array|string $scopes): array
    {
        $given = is_string($scopes) ? preg_split('/\s+/', trim($scopes)) ?: [] : $scopes;
        $given = array_map(static fn(mixed $s): string => trim((string)$s), $given);

        return array_values(array_filter(
            self::ALL,
            static fn(string $known): bool => in_array($known, $given, true),
        ));
    }
}
