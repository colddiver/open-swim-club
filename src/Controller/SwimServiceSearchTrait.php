<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\Swim\SwimServiceRegistry;
use Cake\Http\Response;
use Cake\Log\Log;
use Throwable;

/**
 * Looking a swimmer up at a swim-time service, for the coaching page and a member's own profile.
 */
trait SwimServiceSearchTrait
{
    /** The answer to the search box: ?service= and ?q=. */
    private function _swimmersAtService(): Response
    {
        $query = trim((string)$this->request->getQuery('q'));
        $service = SwimServiceRegistry::getEnabled(trim((string)$this->request->getQuery('service')));
        if ($service === null || strlen($query) < 2) {
            return $this->_json([]);
        }

        try {
            return $this->_json(array_map(fn($found): array => [
                'id' => $found->externalId,
                'display_name' => $found->displayName,
                'club_code' => $found->clubCode,
            ], $service->searchSwimmers($query)));
        } catch (Throwable $e) {
            Log::error('[SwimService] search failed: ' . $e->getMessage(), ['exception' => $e]);

            return $this->_jsonError(__('The service did not answer as expected. Try again later.'), 502);
        }
    }
}
