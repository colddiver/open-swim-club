<?php
declare(strict_types=1);

namespace Feedback\Service;

use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Throwable;

/**
 * Who may see and do what.
 *
 * The plugin must not know about the host's roles, so triage permission arrives as a callable in
 * `Feedback.canTriage`. This app wires it to `App\Service\Rbac`; another app wires it to whatever
 * it has.
 *
 * The default when nothing is configured is **superuser only**. That is deliberate: a host that
 * has not thought about it yet gets the narrow answer rather than an open admin panel.
 */
class Access
{
    /** Can this identity triage — change status, assign, publish, delete? */
    public static function canTriage(mixed $identity): bool
    {
        if ($identity === null) {
            return false;
        }

        $check = Configure::read('Feedback.canTriage');
        if (is_callable($check)) {
            try {
                return (bool)$check($identity);
            } catch (Throwable) {
                // A host callable that throws must not open the panel. Denying is the safe answer
                // and the only one that cannot be exploited by breaking the host's role lookup.
                return false;
            }
        }

        return self::isSuperuser($identity);
    }

    /**
     * Can the person behind a stored `user_id` triage?
     *
     * `canTriage()` above answers about an identity — the thing the request is signed in as. This
     * answers about a row: `feedback_reports.user_id` is a soft reference with no foreign key,
     * because the plugin has no idea what a user is in the host, and there is no request signed in
     * as the reporter when a build asks about their report hours later.
     *
     * So the host turns the id back into something `canTriage()` understands:
     *
     *     Configure::write('Feedback.userIdentity', fn(string $id) => $usersTable->get($id));
     *
     * The rule itself stays in one place. This resolves *who*; `Feedback.canTriage` still decides
     * *whether*, so the two cannot drift into disagreeing about the same person.
     *
     * Without a resolver the answer is false — the same narrow default the rest of this class
     * takes, and the one that cannot leak an affirmative about somebody nobody has identified.
     */
    public static function canTriageUserId(?string $userId): bool
    {
        if ($userId === null || $userId === '') {
            return false;
        }

        $resolver = Configure::read('Feedback.userIdentity');
        if (!is_callable($resolver)) {
            return false;
        }

        try {
            $identity = $resolver($userId);
        } catch (Throwable) {
            // A host resolver that throws must not answer yes. Same reasoning as canTriage().
            return false;
        }

        return self::canTriage($identity);
    }

    /**
     * Is this somebody the rate limit should leave alone?
     *
     * The limit exists to bound a stuck script, and the people who run the club are the ones most
     * likely to file six things in a sitting because they have just sat down to go through the
     * site. Throttling them is the limit working against its own purpose. Defaults to whoever may
     * triage; the host widens it with a `Feedback.isTrusted` callable.
     */
    public static function isTrusted(mixed $identity): bool
    {
        if ($identity === null) {
            return false;
        }

        $check = Configure::read('Feedback.isTrusted');
        if (is_callable($check)) {
            try {
                return (bool)$check($identity);
            } catch (Throwable) {
                // A host callable that throws must not exempt anybody: the fallback is the limit
                // applying, which is the state the plugin is safe in.
                return false;
            }
        }

        return self::canTriage($identity);
    }

    /**
     * Can this identity read the whole of a report — the narrative, screenshots, stack trace?
     *
     * The reporter always can, whatever its status. A tool that swallows reports gets used once.
     */
    public static function canReadFully(mixed $identity, EntityInterface $report): bool
    {
        if ($identity === null) {
            return false;
        }
        if (self::canTriage($identity)) {
            return true;
        }

        $userId = self::userId($identity);

        return $userId !== null && (string)$report->get('user_id') === $userId;
    }

    /** The identity's primary key, as a string, or null. */
    public static function userId(mixed $identity): ?string
    {
        if ($identity === null) {
            return null;
        }

        try {
            $id = $identity->get('id');
        } catch (Throwable) {
            return null;
        }

        return $id === null || $id === '' ? null : (string)$id;
    }

    /** Something to show beside a report in triage. Never shown on the board. */
    public static function displayName(mixed $identity): ?string
    {
        if ($identity === null) {
            return null;
        }

        try {
            $name = trim(
                (string)($identity->get('first_name') ?? '') . ' ' . (string)($identity->get('last_name') ?? ''),
            );

            return $name !== '' ? $name : (string)($identity->get('username') ?? '');
        } catch (Throwable) {
            return null;
        }
    }

    private static function isSuperuser(mixed $identity): bool
    {
        try {
            return (bool)$identity->get('is_superuser');
        } catch (Throwable) {
            return false;
        }
    }
}
