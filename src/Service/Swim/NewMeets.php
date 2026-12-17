<?php
declare(strict_types=1);

namespace App\Service\Swim;

use App\Service\Swim\Dto\ParsedMeet;
use Cake\Log\Log;
use Cake\ORM\Locator\LocatorAwareTrait;
use Throwable;

/**
 * What a results service has for a swimmer that is not here yet: read for a member, a coach or the
 * import review alike.
 */
final class NewMeets
{
    use LocatorAwareTrait;

    /**
     * The meets of one identity that the swimmer has no times from, read one at a time.
     *
     * One that cannot be read does not lose the others: it is named, so that whoever asked knows to
     * ask again. A failure to list them at all is thrown.
     *
     * @return array{meets: list<\App\Service\Swim\Dto\ParsedMeet>, notRead: list<string>} `notRead`
     *   by the meet's name.
     */
    public function of(SwimServiceInterface $service, string $userId, string $externalId): array
    {
        /** @var \App\Model\Table\MeetExternalIdsTable $ids */
        $ids = $this->fetchTable('MeetExternalIds');
        $out = ['meets' => [], 'notRead' => []];
        $listed = $service->fetchMeets($externalId);
        // Only what this swimmer has already; another identity of theirs may have other swims there.
        $have = $listed === [] ? [] : $ids->fetchedExternalIdsForUser($userId, $service->getIdentifier());
        foreach ($listed as $meet) {
            if (in_array($meet->externalId, $have, true)) {
                continue;
            }
            try {
                $read = $service->fetchMeet($externalId, $meet->externalId);
            } catch (Throwable $e) {
                Log::warning(
                    sprintf('[SwimService] meet %s not read: %s', $meet->externalId, $e->getMessage()),
                    ['exception' => $e],
                );
                $out['notRead'][] = $meet->name ?: $meet->externalId;
                continue;
            }
            $out['meets'][] = new ParsedMeet(
                externalId: $meet->externalId,
                name: $meet->name ?: $read->name,
                startDate: $meet->startDate ?? $read->startDate,
                location: $meet->location ?? $read->location,
                entries: $read->entries,
                clubCode: $meet->clubCode,
            );
        }

        return $out;
    }
}
