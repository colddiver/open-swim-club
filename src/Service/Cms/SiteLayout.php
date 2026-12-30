<?php
declare(strict_types=1);

namespace App\Service\Cms;

use Cake\Database\Expression\QueryExpression;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;
use IntlDateFormatter;

/**
 * What stands around a page: its wording and pictures, the theme blocks, the widgets.
 *
 * Read when a layout is about to be drawn, and not before: an answer to an autocomplete has none of
 * it. AppController::beforeRender() decides.
 */
class SiteLayout
{
    use LocatorAwareTrait;

    /** Where a widget may stand. One that says anything else goes at the top. */
    private const ZONES = ['top', 'main-top', 'sidebar-top', 'sidebar-bottom'];

    /**
     * @var array<string, array<string, string>>|null
     */
    private ?array $strings = null;

    /**
     * @param list<string> $locales
     */
    public function __construct(private string $lang, private array $locales)
    {
    }

    /**
     * The value of every placeholder, by language: the stored tokens (Wording says what stands in for a missing one),
     * `img.<name>` as a media item's path, and `site.year`.
     *
     * @return array<string, array<string, string>>
     */
    public function strings(): array
    {
        if ($this->strings !== null) {
            return $this->strings;
        }

        $map = ['en' => [], 'fr' => []];
        $wordings = [];
        foreach (array_unique([...$this->locales, 'en']) as $locale) {
            $wordings[$locale] = new Wording($locale);
        }
        foreach ($this->fetchTable('CmsTokens')->find('translations')->all() as $token) {
            foreach ($wordings as $locale => $wording) {
                $map[$locale][(string)$token->get('token_key')] = $wording->of($token, 'value');
            }
        }
        foreach ($this->pictures() as $locale => $pictures) {
            $map[$locale] = array_merge($map[$locale] ?? [], $pictures);
        }
        foreach ($this->locales as $locale) {
            $map[$locale]['site.year'] = date('Y');
        }

        return $this->strings = $map;
    }

    /**
     * The club's own favicon, from the {{img.favicon}} media token, or null when it has not set one.
     * Null rather than a default: a club that has set an icon must not also be advertising the
     * shipped one (templates/element/favicon.php). It needs the media items, and not the wording.
     */
    public function favicon(): ?string
    {
        $maps = $this->strings ?? $this->pictures();
        $favicon = trim((string)($maps[$this->lang]['img.favicon'] ?? $maps['en']['img.favicon'] ?? ''));

        return $favicon !== '' ? $favicon : null;
    }

    /**
     * The theme blocks by name, filled in. A value may name another ("© {{site.year}} {{site.name}}"
     * is one copyright line, typed once), and `{{menu.<handle>}}` is rendered from the menu, which is
     * how the footer shows the footer menu's links in the reader's language.
     *
     * @return array<string, string>
     */
    public function themeBlocks(): array
    {
        $menus = new MenuTree();
        $blocks = [];
        foreach ($this->fetchTable('CmsThemeBlocks')->find()->all() as $block) {
            $html = (string)($block->get('block_html') ?? $block->get('default_html') ?? '');
            $blocks[(string)$block->get('block_name')] = SiteTokens::expand(
                $html,
                $this->tokens(),
                $menus->tokensIn($html),
            );
        }

        return $blocks;
    }

    /**
     * The widgets to show now, filled in, by where they stand.
     *
     * @return array<string, list<string>>
     */
    public function widgetZones(): array
    {
        $widgets = $this->widgets();
        $meets = $this->meetTokens($this->idsOf($widgets, 'meet_id'));
        $seasons = $this->seasonTokens($this->idsOf($widgets, 'season_id'));

        $packages = new SeasonPackageList();

        $zones = array_fill_keys(self::ZONES, []);
        foreach ($widgets as $widget) {
            $html = (string)$widget->get('html_content');
            if ($html === '') {
                continue;
            }
            $position = (string)$widget->get('position');
            $zone = in_array($position, self::ZONES, true) ? $position : 'top';
            $zones[$zone][] = SiteTokens::expand($html, array_merge(
                $this->tokens(),
                $meets[(int)$widget->get('meet_id')] ?? [],
                $seasons[(int)$widget->get('season_id')] ?? [],
            ), $packages->tokensIn($html, $widget->get('season_id')));
        }

        return $zones;
    }

    /** @return array<string, string> */
    private function tokens(): array
    {
        return $this->strings()[$this->lang] ?? $this->strings()['en'];
    }

    /** @return array<string, array<string, string>> `img.<name>` => path, by language */
    private function pictures(): array
    {
        $map = [];
        $wordings = [];
        foreach ($this->locales as $locale) {
            $wordings[$locale] = new Wording($locale);
        }
        foreach ($this->fetchTable('CmsMediaItems')->find('translations')->all() as $item) {
            foreach ($wordings as $locale => $wording) {
                $name = $wording->of($item, 'name');
                if ($name !== '') {
                    $map[$locale]['img.' . $name] = (string)$item->get('file_path');
                }
            }
        }

        return $map;
    }

    /** @return list<\Cake\Datasource\EntityInterface> */
    private function widgets(): array
    {
        /*
         * A group order's banner goes once its deadline has passed. `deadline` is wall-clock -- what
         * somebody typed, in the club's timezone -- so it is compared with a PHP DateTime in PHP's
         * default timezone, which is the club's. SQL NOW() is UTC on this connection and took every
         * banner down three or four hours early.
         */
        $closedOrder = $this->fetchTable('StoreGroupOrders')->subquery()
            ->select(['one' => 1])
            ->where(fn(QueryExpression $exp) => $exp
                ->equalFields('StoreGroupOrders.id', 'CmsWidgets.store_group_order_id')
                ->lte('StoreGroupOrders.deadline', new DateTime(), 'datetime'));
        // A banner for a test meet is shown to nobody (TestMeets).
        $testMeet = $this->fetchTable('Meets')->subquery()
            ->select(['one' => 1])
            ->where(fn(QueryExpression $exp) => $exp
                ->equalFields('Meets.id', 'CmsWidgets.meet_id')
                ->eq('Meets.is_test', true, 'boolean'));

        return array_values($this->fetchTable('CmsWidgets')->find()
            ->where(['is_active' => true])
            ->where(fn(QueryExpression $exp) => $exp->or([
                'CmsWidgets.store_group_order_id IS' => null,
                $exp->notExists($closedOrder),
            ]))
            ->where(fn(QueryExpression $exp) => $exp->or([
                'CmsWidgets.meet_id IS' => null,
                $exp->notExists($testMeet),
            ]))
            ->orderBy(['sort_order' => 'ASC'])
            ->all()
            ->toList());
    }

    /**
     * @param list<\Cake\Datasource\EntityInterface> $widgets
     * @return list<int>
     */
    private function idsOf(array $widgets, string $field): array
    {
        return array_values(array_unique(array_filter(
            array_map(fn(EntityInterface $widget): int => (int)$widget->get($field), $widgets),
        )));
    }

    /**
     * @param list<int> $ids
     * @return array<int, array<string, string>>
     */
    private function meetTokens(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $french = $this->lang === 'fr';
        $timezone = $this->fetchTable('SiteSettings')->timezone();
        $out = [];
        foreach ($this->fetchTable('Meets')->find('translations')->where(['Meets.id IN' => $ids])->all() as $meet) {
            $id = (int)$meet->get('id');
            $out[$id] = [
                'meet.name' => $this->translated($meet, 'name'),
                'meet.description' => $this->translated($meet, 'description'),
                'meet.start_date' => $this->day($meet->get('start_datetime')),
                'meet.end_date' => $this->day($meet->get('end_datetime')),
                // With a short time, in the club's timezone: LONG alone printed seconds and "UTC".
                'meet.registration_deadline' => (string)$meet->get('registration_deadline')?->i18nFormat(
                    [IntlDateFormatter::LONG, IntlDateFormatter::SHORT],
                    $timezone,
                ),
                'meet.register_url' => '/meets/register/' . $id,
                'meet.volunteer_url' => '/meets/volunteer/' . $id,
                // The wording is a CMS token, edited in the admin; what is written here is for an
                // install that has no such token yet.
                'meet.register_by_label' => $this->label(
                    'meet.register_by_label',
                    $french ? 'Inscription avant le :' : 'Register by:',
                ),
                'meet.register_label' => $this->label(
                    'meet.register_label',
                    $french ? "S'inscrire (nageur)" : 'Register as Swimmer',
                ),
                'meet.volunteer_label' => $this->label('meet.volunteer_label', $french ? 'Bénévole' : 'Volunteer'),
            ];
        }

        return $out;
    }

    /**
     * @param list<int> $ids
     * @return array<int, array<string, string>>
     */
    private function seasonTokens(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $out = [];
        $found = $this->fetchTable('Seasons')->find('translations')->where(['Seasons.id IN' => $ids])->all();
        foreach ($found as $season) {
            $id = (int)$season->get('id');
            $out[$id] = [
                'season.name' => $this->translated($season, 'name'),
                'season.description' => $this->translated($season, 'description'),
                'season.start_date' => $this->day($season->get('start_date')),
                'season.end_date' => $this->day($season->get('end_date')),
                'season.register_url' => '/seasons/register/' . $id,
            ];
        }

        return $out;
    }

    private function translated(EntityInterface $entity, string $field): string
    {
        return (new Wording($this->lang))->of($entity, $field);
    }

    private function day(mixed $date): string
    {
        return $date ? (string)$date->i18nFormat(IntlDateFormatter::LONG) : '';
    }

    private function label(string $key, string $fallback): string
    {
        $value = (string)($this->strings()[$this->lang][$key] ?? $this->strings()['en'][$key] ?? '');

        return trim($value) !== '' ? $value : $fallback;
    }
}
