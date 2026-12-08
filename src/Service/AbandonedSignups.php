<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\User;
use Cake\Log\Log;
use Cake\ORM\Locator\LocatorAwareTrait;
use Throwable;

/**
 * Sign-ups that never became members, gathered so a superuser can delete them in one go.
 *
 * The two admin cards -- *registered and cannot sign in* and *started signing up and never
 * finished* -- look back a month. Behind them sit the accounts that left the cards, by the
 * hundred, almost all of them bots. They make the users list hard to read and, worse, make it
 * impossible to tell whether the defences added against bots are working: a new arrival is lost
 * among the old ones. This is the bulk version of the single *Delete* on those cards.
 *
 * Two groups, the same two populations as the cards, with no upper bound on age:
 *
 *  - **unconfirmed** -- {@see \App\Model\Table\UsersTable::findNeverConfirmed()}: never
 *    activated, never signed in, still owing their profile. What `prune_registrations` removes.
 *  - **stalled** -- {@see \App\Model\Table\UsersTable::findStalledProfile()}: confirmed, then
 *    never filled in the profile. A real person can be one of these, so the screen leaves them
 *    unticked and a person decides.
 *
 * On top of the finders, every candidate must be an ordinary member (role `user`, not a
 * superuser), and must **hold nothing** but the drafts of season registrations they started
 * themselves: not paid, not complete, no payment line against them. Such a draft is deleted with
 * the account, so it is not left pointing at a user who no longer exists, as a single *Delete*
 * would leave it. An account that holds anything else -- a payment, an order, a meet entry, a
 * draft the club created for them -- is listed but cannot be selected; it goes through the
 * single *Delete*, which shows what it costs.
 *
 * {@see self::delete()} decides again from the database rather than trusting the ids it is given,
 * so a stale page or a tampered form can only ever delete what the screen would have offered.
 */
class AbandonedSignups
{
    use LocatorAwareTrait;

    /** A confirmation link lasts a week; nothing younger may go, or a live link could be orphaned. */
    public const MIN_DAYS = 7;

    public const DEFAULT_DAYS = 30;

    public const UNCONFIRMED = 'unconfirmed';

    public const STALLED = 'stalled';

    /**
     * The candidates, oldest first, in their two groups.
     *
     * Each row carries `deletable` (whether it may be selected), `drafts` (the ids of the
     * unfinished registrations that go with it) and `holds` (what else it owns, per table, which
     * is why it is not deletable).
     *
     * @param int $olderThanDays Only accounts created at least this many days ago.
     * @return array<string, list<array{user: \App\Model\Entity\User, deletable: bool, drafts: list<string>, holds: array<string,int>}>>
     */
    public function candidates(int $olderThanDays): array
    {
        $olderThanDays = max(self::MIN_DAYS, $olderThanDays);
        $users = $this->fetchTable('Users');

        $groups = [
            self::UNCONFIRMED => $users->find('neverConfirmed', olderThanDays: $olderThanDays),
            self::STALLED => $users->find('stalledProfile', graceHours: $olderThanDays * 24),
        ];

        $found = [];
        foreach ($groups as $kind => $query) {
            $found[$kind] = $query
                ->where([
                    'OR' => [['Users.role' => 'user'], ['Users.role IS' => null]],
                    'Users.is_superuser' => false,
                ])
                ->all()
                ->toList();
        }

        $ids = [];
        foreach ($found as $list) {
            foreach ($list as $user) {
                $ids[] = (string)$user->get('id');
            }
        }

        $holdings = (new UserMergeService($users->getConnection()))->contentSummaries($ids);
        $drafts = $this->draftsByUser($ids);

        $out = [];
        foreach ($found as $kind => $list) {
            $out[$kind] = [];
            foreach ($list as $user) {
                assert($user instanceof User);
                $id = (string)$user->id;
                $holds = $holdings[$id] ?? [];
                $mine = $drafts[$id] ?? [];

                // The user's own drafts are what goes with the account; any other membership row
                // (paid, complete, or made by the club) is something it holds.
                $memberships = ($holds['season_memberships'] ?? 0) - count($mine);
                unset($holds['season_memberships']);
                if ($memberships > 0) {
                    $holds['season_memberships'] = $memberships;
                }

                $out[$kind][] = [
                    'user' => $user,
                    'deletable' => $holds === [],
                    'drafts' => $mine,
                    'holds' => $holds,
                ];
            }
        }

        return $out;
    }

    /**
     * Delete those of `$userIds` that are deletable candidates now, with their drafts.
     *
     * Each account in its own transaction, so one that fails does not take the others back with
     * it. Through the ORM, so the photo clean-up runs and Change History records each deletion.
     *
     * @param list<string> $userIds What the screen posted.
     * @param int $olderThanDays The age the screen was showing.
     * @return array{accounts: int, drafts: int, skipped: int, failed: int}
     */
    public function delete(array $userIds, int $olderThanDays): array
    {
        $wanted = array_flip(array_map('strval', $userIds));
        $result = ['accounts' => 0, 'drafts' => 0, 'skipped' => 0, 'failed' => 0];

        $eligible = [];
        foreach ($this->candidates($olderThanDays) as $kind => $rows) {
            foreach ($rows as $row) {
                $id = (string)$row['user']->id;
                if (isset($wanted[$id]) && $row['deletable']) {
                    $eligible[$id] = $row + ['kind' => $kind];
                }
            }
        }
        $result['skipped'] = count($wanted) - count($eligible);

        $users = $this->fetchTable('Users');
        $memberships = $this->fetchTable('SeasonMemberships');
        $conn = $users->getConnection();

        foreach ($eligible as $id => $row) {
            $user = $row['user'];
            try {
                $conn->transactional(function () use ($users, $memberships, $user, $row): void {
                    foreach ($row['drafts'] as $draftId) {
                        // Through the entity, so its practices, rebates and group history go too.
                        $memberships->deleteOrFail($memberships->get($draftId));
                    }
                    $users->deleteOrFail($user);
                });
            } catch (Throwable $e) {
                $result['failed']++;
                Log::error(sprintf('[AbandonedSignups] Could not delete %s.', $id), ['exception' => $e]);
                continue;
            }

            $result['accounts']++;
            $result['drafts'] += count($row['drafts']);
            Log::info(sprintf(
                '[AbandonedSignups] Deleted %s sign-up %s (%s, %s), created %s, with %d unfinished registration(s).',
                $row['kind'],
                $user->username,
                $user->email,
                $id,
                $user->created?->format('Y-m-d'),
                count($row['drafts']),
            ));
        }

        return $result;
    }

    /**
     * The registrations each user started and abandoned: their own, not paid, not complete, and
     * with no payment line against them.
     *
     * @param list<string> $userIds
     * @return array<string, list<string>> user id => membership ids
     */
    private function draftsByUser(array $userIds): array
    {
        if (!$userIds) {
            return [];
        }

        $memberships = $this->fetchTable('SeasonMemberships');
        $items = $this->fetchTable('PaymentItems');
        $paid = $items->find()
            ->select(['PaymentItems.id'])
            ->where(['PaymentItems.model' => 'SeasonMemberships'])
            ->where(fn($exp) => $exp->equalFields('PaymentItems.foreign_key', 'SeasonMemberships.id'));

        $query = $memberships->unhydratedFind();
        $rows = $query
            ->select(['SeasonMemberships.id', 'SeasonMemberships.user_id'])
            ->where([
                'SeasonMemberships.user_id IN' => $userIds,
                'SeasonMemberships.is_paid' => false,
                'SeasonMemberships.is_complete' => false,
                // A draft the club made for somebody is not one they abandoned.
                'OR' => [
                    'SeasonMemberships.created_by IS' => null,
                    $query->expr()->equalFields('SeasonMemberships.created_by', 'SeasonMemberships.user_id'),
                ],
            ])
            ->where(fn($exp) => $exp->notExists($paid))
            ->all();

        $out = [];
        foreach ($rows as $row) {
            $out[(string)$row['user_id']][] = (string)$row['id'];
        }

        return $out;
    }
}
