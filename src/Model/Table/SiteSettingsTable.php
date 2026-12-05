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
        $configured = $this->unhydratedFind()
            ->select(['setting_value'])
            ->where(['setting_key' => 'timezone'])
            ->first()['setting_value'] ?? null;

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
     * The public address of the site (`full_base_url`), without a trailing slash, or null when
     * unset. Absolute URLs and redirects are built on it; see CanonicalHostMiddleware.
     */
    public function fullBaseUrl(): ?string
    {
        $configured = $this->unhydratedFind()
            ->select(['setting_value'])
            ->where(['setting_key' => 'full_base_url'])
            ->first()['setting_value'] ?? null;

        return is_string($configured) && trim($configured) !== '' ? rtrim(trim($configured), '/') : null;
    }

    /**
     * Returns all settings as a flat key => value array.
     */
    public function findAsKeyValue(): array
    {
        $result = [];
        foreach ($this->find('all')->all() as $setting) {
            $result[$setting->setting_key] = $setting->setting_value;
        }
        return $result;
    }
}
