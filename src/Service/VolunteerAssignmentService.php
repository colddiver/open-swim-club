<?php
declare(strict_types=1);

namespace App\Service;

use Cake\ORM\TableRegistry;

/**
 * VolunteerAssignmentService
 *
 * Handles volunteer slot management: checking availability, assigning volunteers
 * to session + role slots, and computing fill rates.
 */
class VolunteerAssignmentService
{
    /**
     * Check whether a role slot for a session is still available (not fully filled).
     *
     * @param int $meetSessionId
     * @param int $meetRoleId
     * @return bool True if the slot is open.
     */
    public function isSlotAvailable(int $meetSessionId, int $meetRoleId): bool
    {
        $requirementsTable  = TableRegistry::getTableLocator()->get('MeetSessionRoleRequirements');
        $assignmentsTable   = TableRegistry::getTableLocator()->get('MeetVolunteerAssignments');

        $requirement = $requirementsTable->find()
            ->where(['meet_session_id' => $meetSessionId, 'meet_role_id' => $meetRoleId])
            ->first();

        if ($requirement === null) {
            // No requirement defined — slot is always open.
            return true;
        }

        $filled = $assignmentsTable->find()
            ->where(['meet_session_id' => $meetSessionId, 'meet_role_id' => $meetRoleId])
            ->count();

        return $filled < (int)$requirement->required_count;
    }

    /**
     * Assign a volunteer to a session + role slot.
     *
     * Returns the saved entity on success, or null if the slot is full.
     *
     * @param int $meetVolunteerId
     * @param int $meetSessionId
     * @param int $meetRoleId
     * @param string|null $notes Optional notes.
     * @return \App\Model\Entity\MeetVolunteerAssignment|null
     */
    public function assign(int $meetVolunteerId, int $meetSessionId, int $meetRoleId, ?string $notes = null): ?\App\Model\Entity\MeetVolunteerAssignment
    {
        if (!$this->isSlotAvailable($meetSessionId, $meetRoleId)) {
            return null;
        }

        $assignmentsTable = TableRegistry::getTableLocator()->get('MeetVolunteerAssignments');

        // Guard against duplicate assignment.
        $existing = $assignmentsTable->find()
            ->where([
                'meet_volunteer_id' => $meetVolunteerId,
                'meet_session_id'   => $meetSessionId,
            ])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $assignment = $assignmentsTable->newEntity([
            'meet_volunteer_id' => $meetVolunteerId,
            'meet_session_id'   => $meetSessionId,
            'meet_role_id'      => $meetRoleId,
            'notes'             => $notes,
        ]);

        if ($assignmentsTable->save($assignment)) {
            return $assignment;
        }

        return null;
    }

    /**
     * Return fill status for all role requirements in a meet.
     *
     * @param int $meetId
     * @return array<array{session_id: int, session_name: string, role_id: int, role_name: string, required: int, filled: int, available: int}>
     */
    public function fillStatus(int $meetId): array
    {
        $requirementsTable = TableRegistry::getTableLocator()->get('MeetSessionRoleRequirements');
        $assignmentsTable  = TableRegistry::getTableLocator()->get('MeetVolunteerAssignments');

        $requirements = $requirementsTable->find()
            ->contain(['MeetSessions' => ['Meets'], 'MeetRoles'])
            ->matching('MeetSessions', fn($q) => $q->where(['MeetSessions.meet_id' => $meetId]))
            ->all();

        $status = [];

        foreach ($requirements as $req) {
            $filled = $assignmentsTable->find()
                ->where([
                    'meet_session_id' => $req->meet_session_id,
                    'meet_role_id'    => $req->meet_role_id,
                ])
                ->count();

            $status[] = [
                'session_id'   => $req->meet_session_id,
                'session_name' => $req->meet_session->name ?? '#' . $req->meet_session_id,
                'role_id'      => $req->meet_role_id,
                'role_name'    => $req->meet_role->name ?? '#' . $req->meet_role_id,
                'required'     => (int)$req->required_count,
                'filled'       => $filled,
                'available'    => max(0, (int)$req->required_count - $filled),
            ];
        }

        return $status;
    }

    /**
     * Remove a volunteer assignment.
     *
     * @param int $assignmentId
     * @return bool
     */
    public function unassign(int $assignmentId): bool
    {
        $assignmentsTable = TableRegistry::getTableLocator()->get('MeetVolunteerAssignments');
        $assignment = $assignmentsTable->get($assignmentId);
        return (bool)$assignmentsTable->delete($assignment);
    }

    /**
     * Get all open slots (unfilled requirements) for a meet, grouped by session.
     *
     * @param int $meetId
     * @return array<int, array{session_name: string, roles: array<array{role_id: int, role_name: string, available: int}>}>
     */
    public function openSlots(int $meetId): array
    {
        $status = $this->fillStatus($meetId);

        $grouped = [];
        foreach ($status as $row) {
            if ($row['available'] <= 0) {
                continue;
            }
            $sid = $row['session_id'];
            if (!isset($grouped[$sid])) {
                $grouped[$sid] = [
                    'session_name' => $row['session_name'],
                    'roles'        => [],
                ];
            }
            $grouped[$sid]['roles'][] = [
                'role_id'   => $row['role_id'],
                'role_name' => $row['role_name'],
                'available' => $row['available'],
            ];
        }

        return $grouped;
    }
}
