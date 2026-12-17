<?php
declare(strict_types=1);

namespace App\Service\Swim;

use App\Service\Swim\Dto\ParsedClub;
use App\Service\Swim\Dto\ParsedClubMeetResults;
use App\Service\Swim\Dto\ParsedClubRosterEntry;
use App\Service\Swim\Dto\ParsedMeet;
use App\Service\Swim\Dto\ParsedSwimmer;
use DateTimeInterface;

interface SwimServiceInterface
{
    public function getIdentifier(): string;

    /**
     * @return ParsedSwimmer[]
     */
    public function searchSwimmers(string $query): array;

    /**
     * Fetch all meets with time entries for the given external swimmer ID.
     *
     * @return ParsedMeet[]
     */
    public function fetchMeets(string $externalId): array;

    /**
     * Fetch a single meet's time entries for the given swimmer.
     */
    public function fetchMeet(string $externalSwimmerId, string $externalMeetId): ParsedMeet;

    /**
     * Whether this service supports searching for clubs by name.
     */
    public function supportsClubSearch(): bool;

    /**
     * Search for clubs whose name contains $query.
     * Returns an empty array if not supported.
     *
     * @return ParsedClub[]
     */
    public function searchClubs(string $query): array;

    /**
     * Whether this service can list a club's swimmers for a season.
     *
     * Where it can, a roster is the cheap way to notice a new swimmer: two requests a
     * season, against one search per member.
     */
    public function supportsClubRoster(): bool;

    /**
     * The club's swimmers for one season.
     *
     * @return ParsedClubRosterEntry[]
     */
    public function fetchClubRoster(string $externalClubId, int $year): array;

    /**
     * Whether this service can return a whole club's results for a meet at once.
     */
    public function supportsClubMeetResults(): bool;

    /**
     * Every result one club recorded at one meet, in a single request.
     *
     * Entries identify swimmers by name — club result pages carry no swimmer id.
     *
     * @param \DateTimeInterface|null $meetDate The meet's last day, so that results still being
     *   posted are read again rather than kept.
     */
    public function fetchClubMeetResults(
        string $externalClubId,
        string $externalMeetId,
        ?DateTimeInterface $meetDate = null,
    ): ParsedClubMeetResults;
}
