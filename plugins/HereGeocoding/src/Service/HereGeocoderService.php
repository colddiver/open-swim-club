<?php
declare(strict_types=1);

namespace HereGeocoding\Service;

use Cake\Core\Configure;
use Cake\Http\Client;
use Cake\Http\Session;
use Cake\Log\Log;
use Cake\ORM\Locator\LocatorAwareTrait;
use HereGeocoding\Model\Entity\Location;
use Throwable;

/**
 * HereGeocoderService
 *
 * Controller-independent access to the HERE Geocoding & Search API and the
 * Locations table. This is the single source of truth for talking to HERE;
 * HereGeocoderComponent is a thin controller-side wrapper around it, and the
 * post-import bulk geocoding screen uses it directly.
 *
 * The API key must be set in site_settings (key: here_api_key) — AppController
 * loads it into Configure::write('Geocoding.here.apikey', ...) on each request.
 */
class HereGeocoderService
{
    use LocatorAwareTrait;

    private const GEOCODE_URL = 'https://geocode.search.hereapi.com/v1/geocode';
    private const LOOKUP_URL  = 'https://lookup.search.hereapi.com/v1/lookup';

    /** Session key for the locations this visitor picked or typed; see rememberPicked(). */
    private const PICKED_KEY = 'HereGeocoding.picked';

    /** An address the provider cannot fail to know; used only to prove the key works. */
    private const PROBE_QUERY = 'Parliament Hill, Ottawa, Ontario, Canada';

    /**
     * One real lookup with the saved key, classified for the settings page.
     *
     * search() swallows every failure into an empty list, which is right for an autocomplete box
     * and useless for telling a treasurer *why* nothing comes back. This asks once, for an address
     * the provider cannot fail to know, and says which of the ways it can go wrong actually did:
     * no key saved, a key the provider refuses, a plan out of quota, the provider unreachable, or
     * an answer that is simply empty. One metered request per call, so it is never run unasked.
     *
     * @return array{ok: bool, problem: ?string, detail: string, sample: string}
     */
    public function probe(): array
    {
        $apiKey = (string)Configure::read('Geocoding.here.apikey', '');
        if ($apiKey === '') {
            return ['ok' => false, 'problem' => 'missing', 'detail' => '', 'sample' => ''];
        }

        try {
            $response = (new Client(['timeout' => 8]))->get(self::GEOCODE_URL, [
                'q' => self::PROBE_QUERY, 'limit' => 1, 'apiKey' => $apiKey,
            ]);
        } catch (Throwable $e) {
            return ['ok' => false, 'problem' => 'unreachable', 'detail' => $e->getMessage(), 'sample' => ''];
        }

        $json = $response->getJson() ?? [];
        $status = $response->getStatusCode();
        $detail = (string)($json['error_description'] ?? $json['cause'] ?? $json['error'] ?? $json['title'] ?? '');
        $detail = $detail !== '' ? $detail : 'HTTP ' . $status;

        if ($status === 401 || $status === 403) {
            return ['ok' => false, 'problem' => 'invalid', 'detail' => $detail, 'sample' => ''];
        }
        if ($status === 429) {
            return ['ok' => false, 'problem' => 'quota', 'detail' => $detail, 'sample' => ''];
        }
        if (!$response->isOk()) {
            return ['ok' => false, 'problem' => 'error', 'detail' => $detail, 'sample' => ''];
        }

        $first = $json['items'][0] ?? null;
        if (!is_array($first)) {
            $detail = __('HERE answered, but found nothing.');

            return ['ok' => false, 'problem' => 'error', 'detail' => $detail, 'sample' => ''];
        }

        return ['ok' => true, 'problem' => null, 'detail' => '', 'sample' => (string)($first['title'] ?? '')];
    }

    /**
     * Search for addresses and places matching $query.
     * Returns the raw items array from the HERE API response.
     *
     * @param string $query       Free-text search string.
     * @param string $lang        BCP-47 language tag (e.g. 'en', 'fr').
     * @param int    $limit       Maximum number of results (1–100).
     * @param string $countryCode ISO 3166-1 alpha-3 code to restrict results (e.g. 'CAN').
     *                            Empty string means no restriction.
     */
    public function search(string $query, string $lang = 'en', int $limit = 10, string $countryCode = ''): array
    {
        $apiKey = Configure::read('Geocoding.here.apikey', '');
        if (empty($apiKey) || strlen(trim($query)) < 2) {
            return [];
        }

        $params = [
            'q'      => $query,
            'lang'   => $lang,
            'limit'  => $limit,
            'apiKey' => $apiKey,
        ];

        // Restrict results to a specific country when requested.
        // HERE API accepts: in=countryCode:CAN
        if (!empty($countryCode)) {
            $params['in'] = 'countryCode:' . strtoupper($countryCode);
        }

        $http = new Client();
        try {
            $response = $http->get(self::GEOCODE_URL, $params);
            $json = $response->getJson();
            if (!$response->isOk()) {
                Log::error('[HereGeocoding] geocode HTTP ' . $response->getStatusCode() . ': ' . json_encode($json));
            }

            return $json['items'] ?? [];
        } catch (\Exception $e) {
            Log::error('[HereGeocoding] geocode exception: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * Look up a single HERE item by its HERE id in a specific language.
     * Returns the decoded JSON object, or null on failure.
     *
     * @param string $hereId item.id returned by search().
     * @param string $lang   BCP-47 language tag.
     */
    public function lookup(string $hereId, string $lang = 'en'): ?array
    {
        $apiKey = Configure::read('Geocoding.here.apikey', '');
        if (empty($apiKey)) {
            return null;
        }

        $http = new Client();
        try {
            $response = $http->get(self::LOOKUP_URL, [
                'id'     => $hereId,
                'lang'   => $lang,
                'apiKey' => $apiKey,
            ]);
            $json = $response->getJson();
            // An error is a JSON body too: a 401 or a 429 used to come back here as the item, and was
            // saved as an address with no id, no coordinates and no name.
            if (!$response->isOk() || !is_array($json) || !isset($json['id'])) {
                Log::error('[HereGeocoding] lookup HTTP ' . $response->getStatusCode() . ': ' . json_encode($json));

                return null;
            }

            return $json;
        } catch (\Exception $e) {
            Log::error('[HereGeocoding] lookup exception: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * Find an existing Location by HERE id, or create it by fetching all
     * configured locales from the HERE API.
     *
     * Every language of a new location is looked up from HERE by its id, never taken from the
     * browser: locations are shared by HERE id, so a forged item for a real id was what everybody
     * who later picked that address got.
     *
     * @param string   $hereId            item.id from HERE API.
     * @param string[] $configuredLocales Ordered list of app locales, e.g. ['en','fr'].
     * @param string|null $fullPostalCode  The member's full postal code, when known.
     *   HERE often returns only the 3-char FSA for Canadian addresses; a fuller
     *   code supplied here is stored on the (shared, deduped) location instead —
     *   never downgrading a code already more complete than this one.
     * @return \HereGeocoding\Model\Entity\Location|null
     */
    public function fetchAndSave(
        string  $hereId,
        array   $configuredLocales,
        ?string $fullPostalCode = null
    ): ?Location {
        $locationsTable = $this->getTableLocator()->get('HereGeocoding.Locations');

        /** @var \HereGeocoding\Model\Entity\Location|null $existing */
        $existing = $locationsTable->find()
            ->where(['here_id' => $hereId])
            ->first();

        if ($existing !== null) {
            // Upgrade the shared location's postal code if the member gave a
            // more complete one than we have on file.
            $preferred = self::preferredPostal($fullPostalCode, $existing->postal_code);
            if ($preferred !== $existing->postal_code) {
                $existing->postal_code = $preferred;
                $locationsTable->save($existing);
            }

            return $existing;
        }

        // ── Determine primary locale data ───────────────────────────────────
        $primaryLocale = $configuredLocales[0] ?? 'en';

        $primaryData = $this->lookup($hereId, $primaryLocale);
        if ($primaryData === null) {
            return null;
        }

        // ── Build entity (physical fields only) ─────────────────────────────
        $location = $locationsTable->newEmptyEntity();
        $this->populateFromItem($location, $primaryData);
        $location->postal_code = self::preferredPostal($fullPostalCode, $location->postal_code);

        // ── Collect translations for ALL configured locales ──────────────────
        // With defaultLocale => '' every locale (including primary) must go
        // through _translations so it lands in the correct content_translations row.
        $patchTranslations = [];
        foreach ($configuredLocales as $locale) {
            $localeData = $locale === $primaryLocale ? $primaryData : $this->lookup($hereId, $locale);
            if (!empty($localeData)) {
                $patchTranslations[$locale] = $this->translatableFields($localeData);
            }
        }

        if (!empty($patchTranslations)) {
            $locationsTable->patchEntity($location, ['_translations' => $patchTranslations]);
        }

        if ($locationsTable->save($location)) {
            return $location;
        }
        // Another request saved the same place first (a double click, a second tab): that row is the
        // answer to this one too.
        $winner = $locationsTable->find()->where(['Locations.here_id' => $hereId])->first();
        if ($winner instanceof Location) {
            return $winner;
        }
        Log::error('[HereGeocoding] could not save location ' . $hereId . ': ' . json_encode($location->getErrors()));

        return null;
    }

    /**
     * Create a MANUAL (non-geocoded) location from address parts the member
     * typed, for when HERE can't find the real address (e.g. a new street it
     * doesn't carry yet). It has no here_id and no coordinates — just the typed
     * street/city/state/postal as its label + translations — so it displays and
     * registers like any other location, minus the map point. Not deduplicated
     * (no here_id), so each manual entry is its own row.
     *
     * @param array{street?:string,city?:string,state?:string,postal_code?:string,country_code?:string,house_number?:string} $parts
     * @param string[] $configuredLocales
     */
    public function createManualLocation(array $parts, array $configuredLocales): ?Location
    {
        // Cut to what the columns hold: typed text past them was an SQL error and a bare 500.
        $street  = mb_substr(trim((string)($parts['street'] ?? '')), 0, 150);
        $city    = mb_substr(trim((string)($parts['city'] ?? '')), 0, 80);
        $state   = mb_substr(trim((string)($parts['state'] ?? '')), 0, 80);
        $postal  = mb_substr(trim((string)($parts['postal_code'] ?? '')), 0, 20);
        $country = strtoupper(trim((string)($parts['country_code'] ?? '')));
        $country = preg_match('/^[A-Z]{2,3}$/', $country) === 1 ? $country : '';

        // Need at least a street or a city to be meaningful.
        if ($street === '' && $city === '') {
            return null;
        }

        // Human-readable label, e.g. "12 Millstream Road, Riverbend, NB E0A 0A0".
        $label = implode(', ', array_filter([
            $street,
            $city,
            trim($state . ' ' . $postal),
        ], fn($p) => trim((string)$p) !== ''));

        // A short (<=3 char) state is treated as a code; anything longer is a name.
        $stateCode = ($state !== '' && strlen($state) <= 3) ? strtoupper($state) : null;

        $locationsTable = $this->getTableLocator()->get('HereGeocoding.Locations');
        $location = $locationsTable->newEmptyEntity();
        $location->here_id      = null;
        $location->result_type  = 'manual';
        $location->house_number = isset($parts['house_number'])
            ? mb_substr((string)$parts['house_number'], 0, 50)
            : null;
        $location->postal_code  = $postal !== '' ? $postal : null;
        $location->country_code = $country !== '' ? $country : null;
        $location->state_code   = $stateCode;
        $location->lat          = null;
        $location->lng          = null;

        // The member typed one version; use it for every configured locale.
        // Drop null/empty fields so we don't write blank translation rows.
        $fields = array_filter([
            'label'  => $label,
            'title'  => $street !== '' ? $street : $label,
            'street' => $street !== '' ? $street : null,
            'city'   => $city !== '' ? $city : null,
            'state'  => $stateCode === null && $state !== '' ? $state : null,
        ], fn($v) => $v !== null && $v !== '');

        $translations = [];
        foreach ($configuredLocales as $locale) {
            $translations[$locale] = $fields;
        }
        $locationsTable->patchEntity($location, ['_translations' => $translations]);

        if ($locationsTable->save($location)) {
            return $location;
        }
        Log::error('[HereGeocoding] could not save a manual location: ' . json_encode($location->getErrors()));

        return null;
    }

    /**
     * Note that this session picked or typed this location, so a form may then save it.
     *
     * Locations are shared rows, and a form posts only the id. Taken as posted, any member could
     * save any id to their own profile and read the address back, so stepping through the ids
     * listed every family's address on file.
     */
    public static function rememberPicked(Session $session, int $locationId): void
    {
        $picked = (array)$session->read(self::PICKED_KEY);
        $picked[] = $locationId;
        $session->write(self::PICKED_KEY, array_slice(array_values(array_unique($picked)), -20));
    }

    /**
     * Whether a posted location id may be saved: the one already held, or one this session picked.
     */
    public static function mayUse(Session $session, mixed $postedId, mixed $currentId): bool
    {
        if ($postedId === null || $postedId === '') {
            return true;
        }
        if ($currentId !== null && (string)$postedId === (string)$currentId) {
            return true;
        }

        return in_array((int)$postedId, (array)$session->read(self::PICKED_KEY), true);
    }

    /**
     * Choose between a candidate postal code (typically the member's entry) and
     * the one already on the location. Prefers the more complete code, and on a
     * tie trusts the candidate — but never downgrades a fuller existing code to
     * a shorter one (HERE's 3-char FSA vs. a full 6-char code). Public + static
     * so callers can preview what will be persisted before saving.
     */
    public static function preferredPostal(?string $candidate, ?string $current): ?string
    {
        $c = strtoupper(preg_replace('/\s+/', '', (string)$candidate));
        $u = strtoupper(preg_replace('/\s+/', '', (string)$current));

        if ($c === '') {
            return $current;
        }
        if ($u === '') {
            return $candidate;
        }

        return strlen($c) >= strlen($u) ? $candidate : $current;
    }

    /**
     * Set only the physical (non-translatable) fields on a Location entity.
     * Translatable fields (title, label, street, city, etc.) are handled
     * separately via _translations so they land in content_translations.
     */
    private function populateFromItem(Location $entity, array $item): void
    {
        $addr = $item['address'] ?? [];
        $pos  = $item['position'] ?? [];

        $entity->here_id      = $item['id'] ?? null;
        $entity->result_type  = $item['resultType'] ?? null;
        $entity->house_number = $addr['houseNumber'] ?? null;
        $entity->postal_code  = $addr['postalCode'] ?? null;
        $entity->country_code = $addr['countryCode'] ?? null;
        $entity->state_code   = $addr['stateCode'] ?? null;
        $entity->lat          = isset($pos['lat']) ? (float)$pos['lat'] : null;
        $entity->lng          = isset($pos['lng']) ? (float)$pos['lng'] : null;
    }

    /**
     * Extract only the translatable fields from a HERE item for use with
     * TranslateBehavior's _translations patch structure.
     */
    private function translatableFields(array $item): array
    {
        $addr = $item['address'] ?? [];

        return [
            'title'        => $item['title'] ?? null,
            'label'        => $addr['label'] ?? null,
            'country_name' => $addr['countryName'] ?? null,
            'state'        => $addr['state'] ?? null,
            'county'       => $addr['county'] ?? null,
            'city'         => $addr['city'] ?? null,
            'district'     => $addr['district'] ?? null,
            'street'       => $addr['street'] ?? null,
        ];
    }
}
