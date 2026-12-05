<?php
declare(strict_types=1);

namespace App\Service\Swim\Dto;

/**
 * Every result one club recorded at one meet, from a single request.
 *
 * This is the cheap way to import: the per-swimmer endpoint costs one request per
 * swimmer per meet, where this costs one request per meet however many swimmers took
 * part. Entries carry the swimmer's name rather than a service id, because the club
 * result pages identify swimmers by name only.
 */
class ParsedClubMeetResults
{
    /**
     * @param ParsedTimeEntry[] $entries Individual results; each carries swimmerName.
     * @param array<int, array{event: string, swimmers: array<int, string>, time: ?int, place: ?int}> $relays
     */
    public function __construct(
        public readonly string $externalMeetId,
        public readonly string $externalClubId,
        public readonly array  $entries = [],
        public readonly array  $relays = [],
    ) {}

    /**
     * Distinct swimmer names appearing in the individual results.
     *
     * @return array<int, string>
     */
    public function swimmerNames(): array
    {
        $names = [];
        foreach ($this->entries as $entry) {
            $name = trim((string)$entry->swimmerName);
            if ($name !== '') {
                $names[$name] = $name;
            }
        }

        return array_values($names);
    }
}
