<?php
declare(strict_types=1);

namespace Feedback\Service;

use Cake\Core\Configure;
use Throwable;

/**
 * The roles somebody held when they filed a report or when a failure happened to them.
 *
 * Most of what triage gets wrong about a refused action is *who* was refused. "Action refused at
 * Admin/Seasons::edit" reads as a bug or as the rules working depending entirely on whether the
 * person was an executive, and a report a member files about a screen they should never have been
 * offered is a different report from the same words typed by a coach.
 *
 * The plugin does not know what a role is in its host, so the host answers:
 *
 *     Configure::write('Feedback.userRoles', fn($identity): array => ['coach', 'member']);
 *
 * Whatever it answers is recorded as it was at that moment — on the report, and on each
 * occurrence — because a host's roles are often not stored facts but derived ones (a coach *for
 * this season*), and asking again later answers a different question.
 *
 * ## What a label may be
 *
 * Short machine tokens: lower case letters, digits, `_`, `-`, `.` and `:`, up to 32 characters,
 * at most 12 of them, in the order given, duplicates dropped. Anything else is discarded rather
 * than repaired. They are shown in triage and carried in the agent brief and the API as they are,
 * so a label is not a place for a name, a season title or anything else a person typed.
 *
 * ## Nothing here throws
 *
 * This runs inside crash handling, where the host's role lookup can itself be what fails — a
 * database that has gone away, a query that is part of the bug. A callable that throws records no
 * roles; the report is filed anyway.
 */
final class Roles
{
    /** The longest label kept. */
    public const LABEL_MAX = 32;

    /** How many labels are kept. */
    public const COUNT_MAX = 12;

    /** The column width the encoded list must fit. */
    private const ENCODED_MAX = 255;

    private const LABEL_SHAPE = '/^[a-z0-9][a-z0-9_.:-]*$/';

    /**
     * The identity's roles, encoded for the column, or null when there is nothing to record.
     *
     * @param mixed $identity Whatever the request is signed in as.
     */
    public static function of(mixed $identity): ?string
    {
        if ($identity === null) {
            return null;
        }

        $resolver = Configure::read('Feedback.userRoles');
        if (!is_callable($resolver)) {
            return null;
        }

        try {
            $answer = $resolver($identity);
        } catch (Throwable) {
            return null;
        }

        return is_iterable($answer) ? self::encode($answer) : null;
    }

    /**
     * A list of labels as the column holds it: comma-separated, normalised, null when empty.
     *
     * @param iterable<mixed> $labels
     */
    public static function encode(iterable $labels): ?string
    {
        $kept = [];
        $length = 0;
        foreach ($labels as $label) {
            if (count($kept) >= self::COUNT_MAX) {
                break;
            }
            if (!is_string($label)) {
                continue;
            }
            $label = strtolower(trim($label));
            if (
                $label === ''
                || strlen($label) > self::LABEL_MAX
                || preg_match(self::LABEL_SHAPE, $label) !== 1
                || in_array($label, $kept, true)
            ) {
                continue;
            }
            $added = strlen($label) + ($kept ? 1 : 0);
            if ($length + $added > self::ENCODED_MAX) {
                break;
            }
            $kept[] = $label;
            $length += $added;
        }

        return $kept ? implode(',', $kept) : null;
    }

    /**
     * The column's value as a list. Tolerant of anything, since it reads a stored string.
     *
     * @return list<string>
     */
    public static function decode(mixed $stored): array
    {
        if (!is_string($stored) || $stored === '') {
            return [];
        }

        $encoded = self::encode(explode(',', $stored));

        return $encoded === null ? [] : explode(',', $encoded);
    }

    /** A stored or logged value put back into the column's shape. */
    public static function normalise(mixed $stored): ?string
    {
        return self::encode(self::decode($stored));
    }

    /**
     * How many occurrences happened to each combination of roles, most frequent first.
     *
     * For a report that collects many people this is the question a permission bug answers: a
     * refusal that every `member` hits and no `coach` does is a rule, not an accident. An
     * occurrence with nothing recorded is counted under the empty string.
     *
     * @param iterable<mixed> $occurrences Entities or arrays with a `user_roles` value.
     * @return array<string, int> Encoded role list => count.
     */
    public static function tally(iterable $occurrences): array
    {
        $counts = [];
        foreach ($occurrences as $occurrence) {
            $stored = is_array($occurrence)
                ? ($occurrence['user_roles'] ?? null)
                : (is_object($occurrence) && method_exists($occurrence, 'get') ? $occurrence->get('user_roles') : null);
            $key = implode(',', self::decode($stored));
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        arsort($counts);

        return $counts;
    }
}
