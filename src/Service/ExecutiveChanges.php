<?php
declare(strict_types=1);

namespace App\Service;

use App\Auth\Staff;
use App\Model\Entity\ClubExecutive;
use App\Model\Entity\ClubExecutiveRequest;
use App\Model\Entity\User;
use App\Service\Email\EmailDispatcher;
use ArrayAccess;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Who sits on a season's committee, and who may say so.
 *
 * An executive can open the whole admin area, so one of them could have removed every other, or handed
 * the club to a committee of one. Putting somebody on a committee, or taking them off it, is a
 * superuser's to decide; an executive asks, here, and the superusers are written to. What gives nobody
 * anything and takes nothing away (another role for somebody who is on it) needs no asking.
 *
 * Every screen that changes executives goes through this class, the season wizards included.
 */
final class ExecutiveChanges
{
    use LocatorAwareTrait;

    public const REQUESTED = 'club_executive.requested';
    public const DECIDED = 'club_executive.decided';

    /**
     * @param \ArrayAccess<string, mixed>|null $actor Who is making the change: the request's identity.
     */
    public function __construct(private readonly ?ArrayAccess $actor)
    {
    }

    /**
     * Whether what this person says is done, rather than asked for.
     */
    public function decides(): bool
    {
        return Staff::isSuperuser($this->actor);
    }

    /**
     * Give somebody a role, or ask for it.
     *
     * @return \App\Model\Entity\ClubExecutive|\App\Model\Entity\ClubExecutiveRequest What was made, with its
     *   errors when it was not.
     */
    public function add(int $seasonId, string $userId, int $roleId): ClubExecutive|ClubExecutiveRequest
    {
        if (!$this->decides() && !$this->sits($seasonId, $userId)) {
            return $this->ask($seasonId, $userId, $roleId, ClubExecutiveRequest::ADD);
        }
        $executives = $this->fetchTable('ClubExecutives');
        /** @var \App\Model\Entity\ClubExecutive $seat */
        $seat = $executives->newEntity([
            'season_id' => $seasonId,
            'user_id' => $userId,
            'club_executive_role_id' => $roleId,
        ]);
        $executives->save($seat);

        return $seat;
    }

    /**
     * Take somebody's role away, or ask for it.
     *
     * @param bool|null $leaves Whether they leave the committee; worked out from what else they hold if
     *   not said.
     * @return \App\Model\Entity\ClubExecutive|\App\Model\Entity\ClubExecutiveRequest The seat that is gone, or
     *   what was asked, with its errors when it was not.
     */
    public function remove(ClubExecutive $seat, ?bool $leaves = null): ClubExecutive|ClubExecutiveRequest
    {
        $leaves ??= !$this->fetchTable('ClubExecutives')->exists([
            'season_id' => $seat->season_id,
            'user_id' => $seat->user_id,
            'id !=' => $seat->id,
        ]);
        if (!$this->decides() && $leaves) {
            return $this->ask(
                $seat->season_id,
                $seat->user_id,
                $seat->club_executive_role_id,
                ClubExecutiveRequest::REMOVE,
            );
        }
        if (!$this->fetchTable('ClubExecutives')->delete($seat) && !$seat->hasErrors()) {
            $seat->setError('id', __('The executive could not be removed.'));
        }

        return $seat;
    }

    /**
     * Make the committee this one, as the season wizards do: what is in the list is on it, and what is
     * not is off it, or both are asked for.
     *
     * @param list<array{user: string, role: int}> $listed
     * @return list<\App\Model\Entity\ClubExecutive|\App\Model\Entity\ClubExecutiveRequest> What was made or
     *   asked. One that was refused has errors, and is the last.
     */
    public function set(int $seasonId, array $listed): array
    {
        /** @var array<string, \App\Model\Entity\ClubExecutive> $there */
        $there = $this->fetchTable('ClubExecutives')->find()
            ->where(['ClubExecutives.season_id' => $seasonId])
            ->all()
            ->indexBy(fn($seat): string => $seat->get('user_id') . ':' . $seat->get('club_executive_role_id'))
            ->toArray();
        $asked = [];
        $leaving = [];
        $waiting = $this->fetchTable('ClubExecutiveRequests')->find()
            ->where(['season_id' => $seasonId, 'waiting' => true])
            ->all();
        /** @var \App\Model\Entity\ClubExecutiveRequest $ask */
        foreach ($waiting as $ask) {
            if ($ask->wants === ClubExecutiveRequest::ADD) {
                $asked[$ask->user_id . ':' . $ask->club_executive_role_id] = true;
            } else {
                $leaving[$ask->user_id] = true;
            }
        }
        $wanted = [];
        foreach ($listed as ['user' => $user, 'role' => $role]) {
            $wanted[$user . ':' . $role] = [$user, $role];
        }
        $done = [];
        // Added first: whoever changes role is on the committee throughout.
        foreach (array_diff_key($wanted, $there, $asked) as [$user, $role]) {
            $done[] = $made = $this->add($seasonId, $user, $role);
            if ($made->hasErrors()) {
                return $done;
            }
        }
        foreach (array_diff_key($there, $wanted) as $seat) {
            $leaves = !in_array($seat->user_id, array_column($wanted, 0), true);
            if ($leaves && !$this->decides()) {
                // One request takes somebody off the committee, whatever they hold on it.
                if (isset($leaving[$seat->user_id])) {
                    continue;
                }
                $leaving[$seat->user_id] = true;
            }
            $done[] = $made = $this->remove($seat, $leaves);
            if ($made->hasErrors()) {
                return $done;
            }
        }

        return $done;
    }

    /**
     * Write to the superusers about what was just asked: once, however much it was. Call it when what
     * asked is saved.
     *
     * @param iterable<\App\Model\Entity\ClubExecutive|\App\Model\Entity\ClubExecutiveRequest> $made
     * @return int How many of them are requests.
     */
    public function announce(iterable $made): int
    {
        $requests = [];
        foreach ($made as $change) {
            if ($change instanceof ClubExecutiveRequest && !$change->hasErrors()) {
                $requests[] = $change;
            }
        }
        if ($requests !== []) {
            (new EmailDispatcher())->dispatch(self::REQUESTED, $requests[0], [
                'actor_id' => $requests[0]->created_by,
                'force' => true,
            ]);
        }

        return count($requests);
    }

    /**
     * Do what was asked, and tell who asked.
     *
     * @return bool False when it was decided already.
     * @throws \Cake\ORM\Exception\PersistenceFailedException
     */
    public function approve(int $requestId): bool
    {
        $do = function (ClubExecutiveRequest $request): void {
            $executives = $this->fetchTable('ClubExecutives');
            $seat = [
                'season_id' => $request->season_id,
                'user_id' => $request->user_id,
                'club_executive_role_id' => $request->club_executive_role_id,
            ];
            if ($request->wants === ClubExecutiveRequest::ADD && !$executives->exists($seat)) {
                $executives->saveOrFail($executives->newEntity($seat));
            }
            if ($request->wants === ClubExecutiveRequest::REMOVE) {
                // Off the committee, whatever role they were given since it was asked.
                unset($seat['club_executive_role_id']);
                $executives->deleteManyOrFail($executives->find()->where($seat)->all());
            }
        };

        return $this->decide($requestId, ClubExecutiveRequest::APPROVED, $do);
    }

    /**
     * Leave the committee as it is, and tell who asked.
     *
     * @return bool False when it was decided already.
     */
    public function refuse(int $requestId): bool
    {
        return $this->decide($requestId, ClubExecutiveRequest::REFUSED);
    }

    /**
     * Take a request back: any executive may, since any may ask.
     *
     * @return bool False when it was decided already.
     */
    public function withdraw(int $requestId): bool
    {
        return $this->decide($requestId, ClubExecutiveRequest::WITHDRAWN);
    }

    private function sits(int $seasonId, string $userId): bool
    {
        return $this->fetchTable('ClubExecutives')->exists(['season_id' => $seasonId, 'user_id' => $userId]);
    }

    private function ask(int $seasonId, string $userId, int $roleId, string $wants): ClubExecutiveRequest
    {
        $requests = $this->fetchTable('ClubExecutiveRequests');
        /** @var \App\Model\Entity\ClubExecutiveRequest $request */
        $request = $requests->newEntity([
            'season_id' => $seasonId,
            'user_id' => $userId,
            'club_executive_role_id' => $roleId,
            'wants' => $wants,
        ]);
        $requests->save($request);

        return $request;
    }

    /**
     * @param (callable(\App\Model\Entity\ClubExecutiveRequest): void)|null $do
     */
    private function decide(int $requestId, string $status, ?callable $do = null): bool
    {
        $requests = $this->fetchTable('ClubExecutiveRequests');
        $decided = $requests->getConnection()->transactional(
            function () use ($requests, $requestId, $status, $do): ?ClubExecutiveRequest {
                /** @var \App\Model\Entity\ClubExecutiveRequest|null $request */
                $request = $requests->find()
                    ->where(['id' => $requestId, 'waiting' => true])
                    ->epilog('FOR UPDATE')
                    ->first();
                if ($request === null) {
                    return null;
                }
                if ($do !== null) {
                    $do($request);
                }
                $request->status = $status;
                $request->waiting = null;
                $request->decided_at = DateTime::now();
                $request->decided_by = $this->actor['id'] ?? null;

                return $requests->saveOrFail($request);
            },
        );
        if ($decided === null) {
            return false;
        }
        $asker = $this->fetchTable('Users')->find()->where(['Users.id IS' => $decided->created_by])->first();
        if ($status !== ClubExecutiveRequest::WITHDRAWN && $asker instanceof User && $asker->active) {
            (new EmailDispatcher())->dispatch(self::DECIDED, $decided, [
                'actor_id' => $decided->decided_by,
                'force' => true,
                'subject' => [
                    'email' => $asker->email,
                    'name' => (string)$asker->get('full_name'),
                    'locale' => $asker->preferred_language,
                ],
            ]);
        }

        return true;
    }
}
