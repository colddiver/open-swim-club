<?php
declare(strict_types=1);

namespace App\Service\Swim\Dto;

use DateTimeImmutable;

class ParsedMeet
{
    /**
     * @param ParsedTimeEntry[] $entries
     */
    public function __construct(
        public readonly string $externalId,
        public readonly string $name,
        public readonly ?DateTimeImmutable $startDate,
        public readonly ?string $location,
        public readonly array $entries = [],
        public readonly ?string $clubCode = null,
    ) {}
}
