<?php
declare(strict_types=1);

namespace App\Service;

use Cake\ORM\TableRegistry;

/**
 * What to call the governing body on screen.
 *
 * A club registers with one body -- Swimming New Brunswick, Swim Ontario -- and that is the name
 * its registrar recognises. "Governing Body" is what the *schema* calls it, and showing that on a
 * membership beside a Yes or No tells a reader nothing they did not already know.
 *
 * Two questions, because they have different answers when a club changes body between years: what
 * this season registers with, and what the club registers with generally. Screens that belong to a
 * season ask the first; screens that do not ask the second.
 *
 * Configuration screens are the exception and should keep the generic word: *Add Governing Body*
 * is about the concept, and naming one there would be circular.
 */
class GoverningBodyName
{
    /**
     * @var array<string, string|null>
     */
    private static array $cache = [];

    /** The body this season registers with, or null when it has no governing-body year. */
    public static function forSeason(?int $seasonId): ?string
    {
        if ($seasonId === null) {
            return null;
        }

        $key = 'season:' . $seasonId;
        if (!array_key_exists($key, self::$cache)) {
            $name = TableRegistry::getTableLocator()->get('Seasons')->find()
                ->contain(['ClubGoverningBodyYears' => ['ClubGoverningBodies']])
                ->where(['Seasons.id' => $seasonId])
                ->first()
                ?->get('club_governing_body_year')?->get('club_governing_body')?->get('name');

            self::$cache[$key] = $name !== null && $name !== '' ? (string)$name : null;
        }

        return self::$cache[$key];
    }

    /**
     * The club's own body, for screens that belong to no season.
     *
     * The most recently added when more than one is configured, which is the same answer the
     * season screens fall back to.
     */
    public static function forClub(): ?string
    {
        if (!array_key_exists('club', self::$cache)) {
            $body = TableRegistry::getTableLocator()->get('ClubGoverningBodies')->find('translations')
                ->orderBy(['ClubGoverningBodies.id' => 'DESC'])
                ->first();

            $name = $body?->get('name');
            self::$cache['club'] = $name !== null && $name !== '' ? (string)$name : null;
        }

        return self::$cache['club'];
    }

    /** The season's body, falling back to the club's. */
    public static function forSeasonOrClub(?int $seasonId): ?string
    {
        return self::forSeason($seasonId) ?? self::forClub();
    }

    /**
     * What to call a swimmer's number with the body: "Swim PEI registration number", or the generic
     * words when no body is configured. In Canada it is also the swimmer's REMS ID -- the provinces
     * and Swimming Canada register through the same system -- but the label names the body the
     * club actually deals with, as every other governing-body screen does.
     */
    public static function numberLabel(): string
    {
        $name = self::forClub();

        return $name !== null
            ? __('{0} registration number', $name)
            : __('Governing-body registration number');
    }

    /** Only for tests, which build a club and a season per case. */
    public static function forget(): void
    {
        self::$cache = [];
    }
}
