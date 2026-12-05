<?php
declare(strict_types=1);

namespace App\Service\Swim\Dto;

class ParsedTimeEntry
{
    /**
     * @param ParsedSplit[] $splits
     */
    public function __construct(
        public readonly string $rawEventString,
        public readonly string $course,
        public readonly ?int $time,
        public readonly ?int $seedTime,
        public readonly ?int $place,
        /** Lookup key: distance (int), stroke name (string) */
        public readonly ?int $distanceMetres,
        public readonly ?string $strokeName,
        public readonly ?string $ageGroupRaw,
        public readonly ?string $genderRaw,
        public readonly array $splits = [],
        public readonly ?string $invalidReasonCode = null,
        /** Set only by club-wide result pages, which identify swimmers by name. */
        public readonly ?string $swimmerName = null,
    ) {}
}
