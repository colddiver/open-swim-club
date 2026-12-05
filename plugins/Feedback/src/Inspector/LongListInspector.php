<?php
declare(strict_types=1);

namespace Feedback\Inspector;

use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use Feedback\Service\Classifier;

/**
 * A dropdown with more options than anybody should scroll through.
 *
 * Past a few dozen entries a `<select>` stops being a way to choose and becomes a way to scroll; a
 * reader who knows what they want would type it. Which lists grow that long is not known when a
 * form is written — it depends on how much the installation holds — so the page is read as it is
 * served, and a list over the threshold is reported the first time somebody is shown it.
 *
 * Counts the `<option>`s of every `<select>` and `<datalist>` (an option inside an `<optgroup>`
 * counts; the group does not). Reads markup, so it sees a select whatever drew it — a form helper,
 * a hand-written loop, a fragment fetched into a page. It cannot see one a script builds later.
 *
 * `Feedback.inspect.longList` is the threshold: more than this many options is long. 0 or false
 * switches it off.
 */
class LongListInspector implements InspectorInterface
{
    /** The threshold when the host sets none. */
    public const DEFAULT_THRESHOLD = 50;

    public static function threshold(): int
    {
        $value = Configure::read('Feedback.inspect.longList');
        if ($value === false) {
            return 0;
        }

        return is_numeric($value) ? max(0, (int)$value) : self::DEFAULT_THRESHOLD;
    }

    /**
     * @inheritDoc
     */
    public function inspect(string $html, ServerRequest $request): array
    {
        $threshold = self::threshold();
        if ($threshold <= 0 || stripos($html, '<option') === false) {
            return [];
        }

        $path = $request->getUri()->getPath();
        $out = [];
        foreach (self::lists($html) as $list) {
            if ($list['count'] <= $threshold) {
                continue;
            }
            $out[] = new Observation(
                Classifier::LONG_LIST,
                $list['subject'],
                sprintf('Long list at %s: %s (%d options)', $path, $list['subject'], $list['count']),
                __d(
                    'feedback',
                    'The {0} dropdown on {1} offered {2} options, more than the {3} a reader should have to scroll through. '
                        . 'Replace it with a search, so a reader can type part of a name or a code instead.',
                    $list['subject'],
                    $path,
                    $list['count'],
                    $threshold,
                ),
            );
        }

        return $out;
    }

    /**
     * Every select and datalist on the page: what it is called and how many options it offers.
     *
     * A regular expression rather than a DOM parser: it runs on real requests, the shapes it looks
     * for are simple, and a page with a malformed tag somewhere is still a page whose lists can be
     * counted.
     *
     * @return list<array{subject: string, count: int}>
     */
    public static function lists(string $html): array
    {
        preg_match_all('~<(select|datalist)\b([^>]*)>(.*?)</\1\s*>~is', $html, $matches, PREG_SET_ORDER);

        $out = [];
        foreach ($matches as $i => $m) {
            $attrs = $m[2];
            $subject = self::attribute($attrs, 'name') ?? self::attribute($attrs, 'id') ?? strtolower($m[1]) . ' #' . ($i + 1);
            $out[] = [
                'subject' => $subject,
                'count' => preg_match_all('~<option\b~i', $m[3]),
            ];
        }

        return $out;
    }

    private static function attribute(string $attrs, string $name): ?string
    {
        if (preg_match('~\b' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $attrs, $m)) {
            $value = html_entity_decode($m[1] !== '' ? $m[1] : ($m[2] ?? '') . ($m[3] ?? ''), ENT_QUOTES | ENT_HTML5);

            return $value !== '' ? $value : null;
        }

        return null;
    }
}
