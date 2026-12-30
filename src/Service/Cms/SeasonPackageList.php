<?php
declare(strict_types=1);

namespace App\Service\Cms;

use App\Lib\PackageValidity;
use App\Model\Entity\Season;
use App\Model\Entity\SeasonMembershipPackage;
use Cake\I18n\Date;
use Cake\I18n\Number;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\View\View;

/**
 * `{{season.packages}}`: the membership packages on sale today, with their prices, in a page or a widget.
 *
 * Read each time it is shown, by the rules registration itself goes by (a season open for registration, a
 * package between its sale dates), so what the site advertises is what somebody can buy: it changes with a
 * price, and goes over to the next season when that one opens. One whose period is over is left out too,
 * whatever its sale dates say.
 */
final class SeasonPackageList
{
    use LocatorAwareTrait;

    public const TOKEN = 'season.packages';

    private const PATTERN = '/\{\{\s*season\.packages\s*\}\}/';

    /**
     * The list for markup that asks for it, as a placeholder the site renders (SiteTokens::expand()).
     *
     * @param int|null $seasonId The season a widget is about; without one, every season open for registration.
     * @return array<string, string>
     */
    public function tokensIn(string $html, ?int $seasonId = null): array
    {
        return preg_match(self::PATTERN, $html) === 1 ? [self::TOKEN => $this->render($seasonId)] : [];
    }

    /** A page's cleaned content with the list where it is asked for, in place of the paragraph it is in. */
    public function inPage(string $html): string
    {
        $tokens = $this->tokensIn($html);
        if ($tokens === []) {
            return $html;
        }
        $token = substr(self::PATTERN, 1, -1);

        // A table cannot stand in a paragraph: a browser closes it and leaves an empty one on each side.
        return (string)preg_replace_callback(
            '/<p\b[^>]*>(?:\s|&nbsp;|<br\s*\/?>)*' . $token . '(?:\s|&nbsp;|<br\s*\/?>)*<\/p>|' . $token . '/u',
            fn(): string => $tokens[self::TOKEN],
            $html,
        );
    }

    private function render(?int $seasonId): string
    {
        /** @var \App\Model\Table\SiteSettingsTable $settings */
        $settings = $this->fetchTable('SiteSettings');
        $currency = $settings->currency();
        $query = $this->fetchTable('Seasons')->find('openForRegistration')->find('translations');
        if ($seasonId !== null) {
            $query->where(['Seasons.id' => $seasonId]);
        }
        $seasons = [];
        foreach ($query->all() as $season) {
            assert($season instanceof Season);
            $seasons[$season->id] = ['season' => $season, 'packages' => []];
        }
        $today = Date::today();
        foreach ($this->onSale(array_keys($seasons)) as $package) {
            $covers = PackageValidity::window($package, $seasons[$package->season_id]['season']);
            // The fall's, left on sale by its dates until June: nothing of it is left to buy.
            if ($covers['end']->lessThan($today)) {
                continue;
            }
            $seasons[$package->season_id]['packages'][] = [
                'package' => $package,
                'price' => (float)$package->fee > 0
                    ? Number::currency((float)$package->fee, $currency)
                    : __('Complimentary'),
                'covers' => PackageValidity::hasExplicitWindow($package) ? $covers : null,
            ];
        }

        return (new View())->element('blocks/season_packages', [
            'seasons' => array_filter($seasons, fn(array $one): bool => $one['packages'] !== []),
        ]);
    }

    /**
     * @param list<int> $seasonIds
     * @return list<\App\Model\Entity\SeasonMembershipPackage>
     */
    private function onSale(array $seasonIds): array
    {
        if ($seasonIds === []) {
            return [];
        }
        $today = Date::today();
        $out = [];
        $packages = $this->fetchTable('SeasonMembershipPackages')->find('translations')
            ->where([
                'SeasonMembershipPackages.season_id IN' => $seasonIds,
                'SeasonMembershipPackages.is_coach_package' => false,
                'SeasonMembershipPackages.available_start_date <=' => $today,
                'SeasonMembershipPackages.available_end_date >=' => $today,
            ])
            ->orderBy(['SeasonMembershipPackages.fee' => 'ASC', 'SeasonMembershipPackages.id' => 'ASC'])
            ->all();
        foreach ($packages as $package) {
            assert($package instanceof SeasonMembershipPackage);
            $out[] = $package;
        }

        return $out;
    }
}
