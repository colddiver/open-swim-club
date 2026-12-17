<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * SiteSettings Model
 *
 * @method \App\Model\Entity\SiteSetting newEmptyEntity()
 * @method \App\Model\Entity\SiteSetting newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SiteSetting> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SiteSetting get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SiteSetting findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SiteSetting patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SiteSetting> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SiteSetting|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SiteSetting saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SiteSetting>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SiteSetting>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SiteSetting>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SiteSetting> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SiteSetting>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SiteSetting>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SiteSetting>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SiteSetting> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class SiteSettingsTable extends Table
{
    /**
     * Every setting, once remember() has read them; null when they are to be read from the database.
     *
     * @var array<string, string|null>|null
     */
    private ?array $remembered = null;

    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('site_settings');
        $this->setDisplayField('setting_key');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('setting_key')
            ->maxLength('setting_key', 100)
            ->requirePresence('setting_key', 'create')
            ->notEmptyString('setting_key');

        $validator
            ->scalar('setting_value')
            ->allowEmptyString('setting_value');

        return $validator;
    }

    /**
     * The club's timezone, as configured in the settings.
     *
     * Practice dates and times are stored as plain wall clock -- a 19:00 practice is 19:00
     * where the club swims -- so anything comparing them to "now" has to say which zone
     * that is. PHP itself runs on App.defaultTimezone, which is UTC out of the box and is
     * not what the setup wizard writes here, so the two are not interchangeable.
     *
     * Falls back to the application default when unset or unrecognised, rather than
     * throwing: a bad timezone string should not take a page down.
     */
    public function timezone(): \DateTimeZone
    {
        $configured = $this->value('timezone');

        if (is_string($configured) && $configured !== '') {
            try {
                return new \DateTimeZone($configured);
            } catch (\Throwable) {
                // fall through to the default below
            }
        }

        return new \DateTimeZone(date_default_timezone_get());
    }

    /** Now, in the club's timezone. */
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', $this->timezone());
    }

    /**
     * The currency the club works in, as chosen in the settings: what cards are charged in and what
     * amounts are shown in. Everything that names a currency reads it here.
     */
    public function currency(): string
    {
        $configured = $this->value('currency');

        return is_string($configured) && preg_match('/^[A-Z]{3}$/', $configured) === 1 ? $configured : 'CAD';
    }

    /**
     * The languages the site is in, the club's main one first (English and French until it chooses).
     *
     * @return non-empty-list<string>
     */
    public function locales(): array
    {
        $chosen = json_decode((string)$this->value('locales'), true);
        $chosen = is_array($chosen) ? array_values(array_filter($chosen, is_string(...))) : [];

        return $chosen ?: ['en', 'fr'];
    }

    /**
     * The public address of the site (`full_base_url`), without a trailing slash, or null when
     * unset. Absolute URLs and redirects are built on it; see CanonicalHostMiddleware.
     */
    public function fullBaseUrl(): ?string
    {
        $configured = $this->value('full_base_url');

        return is_string($configured) && trim($configured) !== '' ? rtrim(trim($configured), '/') : null;
    }

    /**
     * Returns all settings as a flat key => value array.
     *
     * @return array<string, string|null>
     */
    public function findAsKeyValue(): array
    {
        return $this->remembered ?? $this->unhydratedFind()
            ->select(['setting_key', 'setting_value'])
            ->all()
            ->combine('setting_key', 'setting_value')
            ->toArray();
    }

    /**
     * Read every setting, and answer from that until one is saved: a page asks for them a dozen
     * times. AppController::initialize() does this as each request begins; a command, which may run
     * for long beside a site that is being changed, reads them as it goes.
     *
     * @return array<string, string|null>
     */
    public function remember(): array
    {
        $this->remembered = null;

        return $this->remembered = $this->findAsKeyValue();
    }

    public function afterSave(): void
    {
        $this->remembered = null;
    }

    public function afterDelete(): void
    {
        $this->remembered = null;
    }

    /** One setting, or null when it is not there. */
    private function value(string $key): ?string
    {
        if ($this->remembered !== null) {
            return $this->remembered[$key] ?? null;
        }

        return $this->unhydratedFind()
            ->select(['setting_value'])
            ->where(['setting_key' => $key])
            ->first()['setting_value'] ?? null;
    }
}
