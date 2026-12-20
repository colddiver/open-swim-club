<?php
declare(strict_types=1);

namespace App\Service\MeetEntries;

use App\Model\Entity\Meet;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * What a meet asks of a swimmer that the club knows already of its own: the club, its code, and the
 * swimmer's number with the governing body. Only swimmers from elsewhere are asked for them.
 */
final class MemberDetails
{
    use LocatorAwareTrait;

    public function __construct(private readonly Meet $meet)
    {
    }

    /**
     * A member's details for the meet, or null for somebody who is not a member: of the season the
     * meet is in, or of the club today when the meet falls between two.
     *
     * @return array{club_name: string|null, club_code: string|null, registration_number: string|null, is_registered_with_governing_body: bool}|null
     */
    public function of(string $userId): ?array
    {
        /** @var \App\Model\Table\SeasonMembershipsTable $memberships */
        $memberships = $this->fetchTable('SeasonMemberships');
        $season = $this->meet->start_datetime === null ? null : $this->fetchTable('Seasons')
            ->find('covering', day: new Date($this->meet->start_datetime->format('Y-m-d')))
            ->first();
        $isMember = ($season !== null && $memberships->isMemberOf($userId, (int)$season->get('id')))
            || $memberships->isMemberNow($userId);
        if (!$isMember) {
            return null;
        }

        /** @var \App\Model\Table\SwimServiceClubsTable $clubs */
        $clubs = $this->fetchTable('SwimServiceClubs');
        $named = $clubs->find()->where(['is_own_club' => true, 'club_name IS NOT' => null])->first();
        $number = (new ClubEntryExport($this->meet))->memberIds([$userId])[$userId] ?? null;
        // Nobody can correct these on the form, so what the meet's columns cannot hold is left out.
        $number = $number !== null && preg_match('/^[A-Za-z0-9]{1,20}$/', $number) === 1 ? strtoupper($number) : null;
        $code = $clubs->ownClubCodes()[0] ?? null;
        $yearId = $season?->get('club_governing_body_year_id');
        /** @var \App\Model\Table\ClubGoverningBodyRegistrationsTable $filings */
        $filings = $this->fetchTable('ClubGoverningBodyRegistrations');

        return [
            'club_name' => $named !== null ? mb_substr((string)$named->get('club_name'), 0, 150) : null,
            'club_code' => $code !== null && mb_strlen($code) <= 10 ? $code : null,
            'registration_number' => $number,
            'is_registered_with_governing_body' => $yearId !== null
                ? $filings->isFiled($userId, (int)$yearId)
                : $number !== null,
        ];
    }
}
