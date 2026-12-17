<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Auth\Staff;
use App\Controller\AppController;
use App\Lib\WebAddress;
use App\Service\Ai\AiClient;
use App\Service\Ai\AiRefusedException;
use App\Service\Ai\AiUnavailableException;
use App\Service\Ai\Drafting\CodeSurfaces;
use App\Service\Ai\Drafting\Surfaces;
use App\Service\Ai\Task\CodeNotEdited;
use App\Service\Ai\Task\DraftText;
use App\Service\Ai\Task\EditCode;
use App\Service\Cms\StyleTokens;
use App\Service\ContentTokens;
use App\Service\RequestThrottle;
use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\I18n\I18n;

/**
 * The *Draft with AI* and *Edit with AI* panels on the screens of section 8 of Docs/ai-assistance.md.
 *
 * Under the Admin prefix, so `permissions.php` lets in exactly the people who can open the forms
 * the panels sit on. It answers JSON, and what a model writes is not stored: the page fills its own
 * fields, and the form's own Save is what stores them. The exception is wording(), which stores the
 * new wording of a change when the person presses *Use this change*.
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
        $notNow = $this->notNow();
        if ($notNow !== null) {
            return $notNow;
        }
        $userId = $this->request->getAttribute('identity')?->get('id');
        $locales = self::locales();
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

        return $this->_json(['ok' => true, 'drafts' => $drafts]);
    }

    /**
     * Change the code in a code editor as asked for in words.
     *
     * POST JSON {surface, record, request, code}
     * → {ok: true, code, changed, cleaned, summary, wording: [{key, type, values}], styles}
     * or {ok: false, error}. `styles` is the stylesheet with its tokens filled in, for the preview.
     */
    public function code(): Response
    {
        $this->request->allowMethod('post');
        $notNow = $this->notNow();
        if ($notNow !== null) {
            return $notNow;
        }
        $locales = self::locales();
        $record = $this->request->getData('record');
        $record = is_numeric($record) ? (int)$record : null;
        $surface = (new CodeSurfaces($locales))->get((string)$this->request->getData('surface'), $record);
        if ($surface === null) {
            return $this->error(__('There is no writing aid for this page.'), 422);
        }
        $identity = $this->request->getAttribute('identity');

        try {
            $change = (new EditCode(AiClient::fromSettings()))->edit(
                $surface,
                mb_substr((string)$this->request->getData('request'), 0, 4000),
                (string)$this->request->getData('code'),
                $locales,
                I18n::getLocale(),
                Staff::isSuperuser($identity),
                $identity?->get('id'),
                $record,
            );
        } catch (AiRefusedException $e) {
            return $this->error(self::whyNoChange($e), 422);
        } catch (AiUnavailableException) {
            return $this->error(__('The writing service did not answer. Try again in a moment.'), 503);
        }
        if ($surface->language === 'css') {
            $change['styles'] = (new StyleTokens())->resolve($change['code']);
        }

        return $this->_json(['ok' => true] + $change);
    }

    /**
     * Store the new wording of a change that is being used, as tokens of its block, before the code
     * that names them goes into the editor: the same as *Insert link*.
     *
     * POST JSON {surface, record, wording: [{key, type, values: {locale: text}}]} → {ok}.
     */
    public function wording(): Response
    {
        $this->request->allowMethod('post');
        $locales = self::locales();
        $owner = (new CodeSurfaces($locales))
            ->get((string)$this->request->getData('surface'), (int)$this->request->getData('record'))?->owner;
        $wording = array_filter((array)$this->request->getData('wording'), 'is_array');
        $keys = array_map(fn(array $item): string => (string)($item['key'] ?? ''), $wording);
        $tokens = new ContentTokens();
        // Only ever a new token, and only one of this block's: what is there already is not changed here.
        $pattern = '/^' . preg_quote((string)$owner?->prefix, '/') . '\.a[0-9a-f]{6}\.[a-z0-9-]+$/D';
        $others = preg_grep($pattern, $keys, PREG_GREP_INVERT);
        if ($owner === null || $keys === [] || $others !== [] || $tokens->ownersOf($keys) !== []) {
            return $this->error(__('The new wording could not be saved. Ask for the change again.'), 422);
        }

        $save = function () use ($wording, $locales, $tokens, $owner): bool {
            foreach ($wording as $item) {
                $values = [];
                foreach ($locales as $locale) {
                    $value = $item['values'][$locale] ?? '';
                    $values[$locale] = is_string($value) ? $value : '';
                }
                $type = ($item['type'] ?? '') === 'url' ? 'url' : 'text';
                if ($type === 'url') {
                    $values = array_map([WebAddress::class, 'safe'], $values);
                }
                if (!$tokens->write((string)$item['key'], $values, $type, $owner->tag, $owner->label)) {
                    return false;
                }
            }

            return true;
        };
        if (!$this->fetchTable('CmsTokens')->getConnection()->transactional($save)) {
            return $this->error(__('The new wording could not be saved. Ask for the change again.'), 422);
        }

        return $this->_json(['ok' => true]);
    }

    /**
     * Why a request cannot be made now, or null when it can.
     */
    private function notNow(): ?Response
    {
        if (!AiClient::fromSettings()->isEnabled('drafting')) {
            return $this->error(__('AI writing aids are not connected on this site.'), 503);
        }
        $userId = $this->request->getAttribute('identity')?->get('id');
        if (RequestThrottle::forAi()->hit($this->request, (string)($userId ?? ''))) {
            return $this->error(__('Too many requests in a short time. Wait a few minutes, then try again.'), 429);
        }

        return null;
    }

    /** @return list<string> */
    private static function locales(): array
    {
        return array_values((array)Configure::read('App.configuredLocales', ['en']));
    }

    /**
     * Why a change to some code was not made, in words for the person who asked.
     */
    private static function whyNoChange(AiRefusedException $e): string
    {
        // phpcs:disable Generic.Files.LineLength.TooLong -- translatable sentences
        if ($e instanceof CodeNotEdited) {
            return match ($e->reason) {
                CodeNotEdited::SCRIPT => __('The change needed a script, a form or something else that runs on the page, which this panel does not add. Nothing was changed.'),
                CodeNotEdited::ADDRESS => __('The change used an address you did not give, so nothing was changed. Write the full address in your request and try again.'),
                CodeNotEdited::REQUIRED => __('The change lost a part the code cannot do without, so nothing was changed. Try again, or ask for less at once.'),
                default => __('The change did not pass the checks (it could not be placed, left something open, or used a token that does not exist), so nothing was changed. Try again, or say it another way.'),
            };
        }
        if ($e->getMessage() === 'Nothing asked.') {
            return __('Say what should change first.');
        }
        if (str_starts_with($e->getMessage(), 'Input too large')) {
            return __('There is too much code here to work on in one request.');
        }

        return __('The change could not be read, so nothing was changed. Try again.');
        // phpcs:enable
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
        return $this->_json(['ok' => false, 'error' => $message], $status);
    }
}
