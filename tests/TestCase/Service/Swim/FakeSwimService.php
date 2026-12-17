<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Swim;

use App\Service\Swim\Dto\ParsedClubMeetResults;
use App\Service\Swim\Dto\ParsedMeet;
use App\Service\Swim\SwimServiceInterface;
use DateTimeInterface;
use RuntimeException;

/**
 * A results service that answers what a test gives it, and keeps what it was asked.
 */
class FakeSwimService implements SwimServiceInterface
{
    /**
     * @var array<string, array<\App\Service\Swim\Dto\ParsedMeet>> By swimmer id.
     */
    public array $meets = [];

    /**
     * @var array<string, array<\App\Service\Swim\Dto\ParsedTimeEntry>> Club results by meet id.
     */
    public array $clubResults = [];

    /**
     * @var array<\App\Service\Swim\Dto\ParsedSwimmer>
     */
    public array $swimmers = [];

    /**
     * @var array<\App\Service\Swim\Dto\ParsedClubRosterEntry>
     */
    public array $roster = [];

    /**
     * @var list<int> Seasons whose roster cannot be read.
     */
    public array $rosterFails = [];

    /**
     * @var list<string> Meets that cannot be read.
     */
    public array $meetFails = [];

    /**
     * @var list<string>
     */
    public array $asked = [];

    public function __construct(private readonly string $identifier)
    {
    }

    public function getIdentifier(): string
    {
        return $this->identifier;
    }

    /**
     * @return array<\App\Service\Swim\Dto\ParsedSwimmer>
     */
    public function searchSwimmers(string $query): array
    {
        return $this->swimmers;
    }

    /**
     * @return array<\App\Service\Swim\Dto\ParsedMeet>
     */
    public function fetchMeets(string $externalId): array
    {
        $this->asked[] = 'meets ' . $externalId;

        return $this->meets[$externalId] ?? [];
    }

    public function fetchMeet(string $externalSwimmerId, string $externalMeetId): ParsedMeet
    {
        $this->asked[] = 'meet ' . $externalMeetId . ' of ' . $externalSwimmerId;
        if (in_array($externalMeetId, $this->meetFails, true)) {
            throw new RuntimeException('HTTP 503');
        }
        foreach ($this->meets[$externalSwimmerId] ?? [] as $meet) {
            if ($meet->externalId === $externalMeetId) {
                return $meet;
            }
        }

        throw new RuntimeException('no such meet');
    }

    public function supportsClubSearch(): bool
    {
        return false;
    }

    /**
     * @return array<\App\Service\Swim\Dto\ParsedClub>
     */
    public function searchClubs(string $query): array
    {
        return [];
    }

    public function supportsClubRoster(): bool
    {
        return $this->roster !== [];
    }

    /**
     * @return array<\App\Service\Swim\Dto\ParsedClubRosterEntry>
     */
    public function fetchClubRoster(string $externalClubId, int $year): array
    {
        $this->asked[] = 'roster ' . $year;
        if (in_array($year, $this->rosterFails, true)) {
            throw new RuntimeException('HTTP 503');
        }

        return $this->roster;
    }

    public function supportsClubMeetResults(): bool
    {
        return true;
    }

    public function fetchClubMeetResults(
        string $externalClubId,
        string $externalMeetId,
        ?DateTimeInterface $meetDate = null,
    ): ParsedClubMeetResults {
        $this->asked[] = 'club ' . $externalMeetId;
        if (!isset($this->clubResults[$externalMeetId])) {
            throw new RuntimeException('HTTP 404');
        }

        return new ParsedClubMeetResults($externalMeetId, $externalClubId, $this->clubResults[$externalMeetId]);
    }
}
