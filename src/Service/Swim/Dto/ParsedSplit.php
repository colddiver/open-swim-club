<?php
declare(strict_types=1);

namespace App\Service\Swim\Dto;

class ParsedSplit
{
    public function __construct(
        public readonly int $distance,
        public readonly int $lapTime,
        public readonly int $cumulativeTime,
    ) {}
}
