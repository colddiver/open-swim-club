<?php
declare(strict_types=1);

namespace App\Model\Entity;


class ClubCoachSeasonPractice extends AppEntity
{
    protected array $_accessible = [
        'club_coach_id'     => true,
        'season_practice_id' => true,
        'coach_fee'         => true,
        'is_paid'           => true,
        'club_coach'        => true,
        'season_practice'   => true,
    ];
}
