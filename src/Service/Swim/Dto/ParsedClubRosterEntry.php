<?php
declare(strict_types=1);

namespace App\Service\Swim\Dto;

/**
 * One swimmer on a club's roster for a season, as the service reports it.
 *
 * The age is the swimmer's age that season, which with the season year implies a
 * birth year — the strongest corroborating signal available when deciding whether a
 * roster name is one of our members.
 */
class ParsedClubRosterEntry
{
    public function __construct(
        public readonly string  $displayName,
        public readonly int     $year,
        public readonly ?int    $age = null,
        public readonly ?string $gender = null,
        public readonly int     $meetCount = 0,
        public readonly int     $swimCount = 0,
        public readonly ?float  $points = null,
    ) {}

    /**
     * Birth year implied by the age reported for this season.
     *
     * Approximate by one year either way: a service reporting age as of a meet date
     * cannot be reconciled to a birth date without knowing which meet.
     */
    public function impliedBirthYear(): ?int
    {
        return $this->age === null ? null : $this->year - $this->age;
    }
}
