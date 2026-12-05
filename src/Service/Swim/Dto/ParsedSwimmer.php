<?php
declare(strict_types=1);

namespace App\Service\Swim\Dto;

class ParsedSwimmer
{
    public function __construct(
        public readonly string $externalId,
        public readonly string $displayName,
        public readonly string $clubCode = '',
    ) {}
}
