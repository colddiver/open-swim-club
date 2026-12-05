<?php
declare(strict_types=1);

namespace App\Service\Swim\Dto;

class ParsedRecord
{
    public function __construct(
        public readonly string  $gender,          // "M" or "W"
        public readonly int     $minAge,
        public readonly ?int    $maxAge,           // null for 105+
        public readonly int     $distance,
        public readonly string  $stroke,           // "Free", "Back", etc.
        public readonly string  $course,           // "SCM" or "LCM"
        public readonly string  $holderName,
        public readonly int $time, // centiseconds
        public readonly bool    $isCurrent         = true,
        public readonly ?string $holderClub        = null,
        public readonly ?string $meetName          = null,
        public readonly ?string $recordDate        = null, // "Y-m-d" or null
        public readonly ?int    $recordYear        = null,
        public readonly ?string $holderExternalId  = null,
    ) {}
}
