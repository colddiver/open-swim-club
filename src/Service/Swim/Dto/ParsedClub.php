<?php
declare(strict_types=1);

namespace App\Service\Swim\Dto;

class ParsedClub
{
    public function __construct(
        public readonly string  $externalId,
        public readonly string  $name,
        public readonly ?string $city = null,
    ) {}
}
