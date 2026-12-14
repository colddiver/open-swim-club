<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Service\Ai\AiClient;
use App\Service\Ai\AiRefusedException;
use App\Service\Ai\AiUnavailableException;
use App\Service\Ai\Drafting\Surfaces;
use App\Service\Ai\Task\DraftText;
use App\Service\RequestThrottle;
use Cake\Core\Configure;
use Cake\Http\Response;

/**
 * The *Draft with AI* panel on the screens of section 8 of Docs/ai-assistance.md.
 *
 * Under the Admin prefix, so `permissions.php` lets in exactly the people who can open the forms
 * the panel sits on. It answers JSON and writes nothing: the page fills its own fields, and the
 * form's own Save is what stores them.
 */
class AiDraftsController extends AppController
{
    /**
     * Draft a surface's fields in every configured language.
     *
     * POST JSON {surface, notes, current: {field: {locale: text}}, record}
     * → {ok: true, drafts: {locale: {field: text}}} or {ok: false, error}.
     */
    public function draft(): Response
    {
        $this->request->allowMethod('post');
        if (!AiClient::fromSettings()->isEnabled('drafting')) {
            return $this->error(__('AI writing aids are not connected on this site.'), 503);
        }
        $userId = $this->request->getAttribute('identity')?->get('id');
        if (RequestThrottle::forAi()->hit($this->request, (string)($userId ?? ''))) {
            return $this->error(__('Too many requests in a short time. Wait a few minutes, then try again.'), 429);
        }

        $locales = array_values((array)Configure::read('App.configuredLocales', ['en']));
        $surfaces = new Surfaces($locales);
        $surface = $surfaces->get((string)$this->request->getData('surface'));
        if ($surface === null) {
            return $this->error(__('There is no writing aid for this page.'), 422);
        }
        $record = $this->request->getData('record');
        $record = is_numeric($record) ? (int)$record : null;
        $images = [];
        if ($surface->image) {
            if (!AiClient::fromSettings()->settings()->readsImages('drafting')) {
                return $this->error(__('The model connected for writing does not read images.'), 503);
            }
            $images = $surfaces->images($surface->name, $record);
            if ($images === []) {
                return $this->error(__('There is no picture to describe: save one first.'), 422);
            }
        }

        try {
            $drafts = (new DraftText(AiClient::fromSettings()))->draft(
                $surface,
                mb_substr((string)$this->request->getData('notes'), 0, 4000),
                (array)$this->request->getData('current'),
                $locales,
                $surfaces->facts($surface->name, $record),
                $userId,
                $record,
                $images,
            );
        } catch (AiRefusedException $e) {
            return $this->error(self::refusal($e), 422);
        } catch (AiUnavailableException) {
            return $this->error(__('The writing service did not answer. Try again in a moment.'), 503);
        }

        return $this->json(['ok' => true, 'drafts' => $drafts]);
    }

    /**
     * Why nothing was filled, in words for the person at the form.
     */
    private static function refusal(AiRefusedException $e): string
    {
        if ($e->getMessage() === 'Nothing to draft from.') {
            return __('Write a few notes first, or start from some text to improve.');
        }
        if (str_starts_with($e->getMessage(), 'Input too large')) {
            return __('There is too much text to work on in one request. Shorten the notes or the text.');
        }

        // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
        $message = __('The draft did not pass the checks (a missing language, or a token that does not exist), so nothing was filled. Try again.');

        return $message;
    }

    private function error(string $message, int $status): Response
    {
        return $this->json(['ok' => false, 'error' => $message], $status);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function json(array $body, int $status = 200): Response
    {
        return $this->response
            ->withStatus($status)
            ->withType('application/json')
            ->withStringBody((string)json_encode($body, JSON_UNESCAPED_UNICODE));
    }
}
