<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Swim;

use App\Service\Swim\Dto\ParsedMeet;
use App\Service\Swim\Dto\ParsedTimeEntry;
use App\Service\Swim\SwimServiceRegistry;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use DateTimeImmutable;

/**
 * Two members, a strange distance (333 m free, so it is nobody else's), and meets named in both
 * languages. Everything is in block 993xx or belongs to the two members.
 */
trait SwimImportFixtureTrait
{
    protected const WREN = '9cb95300-0000-4000-8000-000000000001';
    protected const ROBIN = '9cb95300-0000-4000-8000-000000000002';
    protected const AGE_GROUP = 99301;
    protected const POOL_FREE = 99301;
    protected const OPEN_WATER_FREE = 99302;
    protected const MEET = 99301;
    protected const OTHER_MEET = 99302;

    /**
     * @var array<string, list<int>>
     */
    private array $seeded = [];

    protected function seedSwimImport(): void
    {
        $this->wipeSwimImport();
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $this->ensureRows('swim_genders', [
            ['id' => 1, 'applies_to_individuals' => 1, 'applies_to_events' => 1],
            ['id' => 2, 'applies_to_individuals' => 1, 'applies_to_events' => 1],
        ]);
        $this->ensureRows('swim_strokes', [
            ['id' => 1, 'code' => 'FR'], ['id' => 2, 'code' => 'BK'], ['id' => 5, 'code' => 'IM'],
        ]);
        $this->ensureRows('swim_courses', [['id' => 1, 'distance' => 25], ['id' => 2, 'distance' => 50]]);
        $this->ensureRows('swim_event_types', [['id' => 1], ['id' => 2]]);
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en","fr"]']);
        $c->insert('swim_age_groups', ['id' => self::AGE_GROUP, 'min_age' => 41, 'max_age' => 43]);
        // The open-water one is the later row: a cache keyed by distance and stroke alone ends on it.
        foreach ([self::POOL_FREE => 1, self::OPEN_WATER_FREE => 2] as $id => $type) {
            $c->insert('swim_event_definitions', [
                'id' => $id, 'swim_event_type_id' => $type, 'swim_stroke_id' => 1, 'distance' => 333,
                'is_custom_distance' => 0, 'is_relay' => 0,
            ]);
            $c->insert('swim_events', ['id' => $id, 'swim_event_definition_id' => $id, 'swim_gender_id' => 2]);
        }
        foreach ([self::WREN => 'Wren', self::ROBIN => 'Robin'] as $id => $first) {
            $c->insert('users', [
                'id' => $id, 'username' => 'import-' . strtolower($first), 'password' => 'x', 'role' => 'user',
                'email' => 'import-' . strtolower($first) . '@example.test', 'is_superuser' => 0, 'active' => 1,
                'first_name' => $first, 'last_name' => 'Importer', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
    }

    protected function wipeSwimImport(): void
    {
        $c = ConnectionManager::get('test');
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        $users = [self::WREN, self::ROBIN];
        $entries = array_column($c->selectQuery('swim_time_entry_id', 'swim_time_entry_swimmers')
            ->where(['user_id IN' => $users])->execute()->fetchAll('num'), 0);
        $meets = [self::MEET, self::OTHER_MEET, ...array_column($c->selectQuery('meet_id', 'meet_external_ids')
            ->where(['service_identifier LIKE' => 'fake%'])->execute()->fetchAll('num'), 0)];
        if ($entries) {
            $meets = [...$meets, ...array_filter(array_column($c->selectQuery('meet_id', 'swim_time_entries')
                ->where(['id IN' => $entries])->execute()->fetchAll('num'), 0))];
            $c->deleteQuery('swim_time_entry_splits')->where(['swim_time_entry_id IN' => $entries])->execute();
            $c->deleteQuery('swim_time_entry_swimmers')->where(['swim_time_entry_id IN' => $entries])->execute();
            $c->deleteQuery('swim_time_entries')->where(['id IN' => $entries])->execute();
        }
        $sessions = array_column($c->selectQuery('id', 'user_import_sessions')
            ->where(['user_id IN' => $users])->execute()->fetchAll('num'), 0);
        if ($sessions) {
            $c->deleteQuery('staged_swim_time_entries')->where(['import_session_id IN' => $sessions])->execute();
            $c->deleteQuery('staged_meets')->where(['import_session_id IN' => $sessions])->execute();
            $c->deleteQuery('user_import_sessions')->where(['id IN' => $sessions])->execute();
        }
        $c->deleteQuery('user_swim_services')->where(['service_identifier LIKE' => 'fake%'])->execute();
        $c->deleteQuery('meet_external_ids')->where(['service_identifier LIKE' => 'fake%'])->execute();
        $c->deleteQuery('swim_service_clubs')->where(['service_identifier LIKE' => 'fake%'])->execute();
        $c->deleteQuery('content_translations')->where(['model' => 'Meets', 'foreign_key IN' => $meets])->execute();
        $c->deleteQuery('meets')->where(['id IN' => $meets])->execute();
        $c->deleteQuery('swim_events')
            ->where(['swim_event_definition_id IN' => [self::POOL_FREE, self::OPEN_WATER_FREE]])->execute();
        $c->deleteQuery('swim_event_definitions')
            ->where(['id IN' => [self::POOL_FREE, self::OPEN_WATER_FREE]])->execute();
        $c->deleteQuery('swim_age_groups')->where(['id' => self::AGE_GROUP])->execute();
        $c->deleteQuery('users')->where(['id IN' => $users])->execute();
        $c->deleteQuery('site_settings')->where(['setting_key' => 'locales'])->execute();
        foreach ($this->seeded as $table => $ids) {
            $c->deleteQuery($table)->where(['id IN' => $ids])->execute();
        }
        $this->seeded = [];
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
        SwimServiceRegistry::forgetSettings();
    }

    protected function meetRow(int $id, string $start, string $en, string $fr, ?int $courseId = 1): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('meets', [
            'id' => $id, 'start_datetime' => $start, 'is_externally_hosted' => 1, 'is_published' => 1,
            'swim_course_id' => $courseId, 'age_rule' => 'age_on_dec31',
        ]);
        foreach (['en' => $en, 'fr' => $fr] as $locale => $name) {
            $c->insert('content_translations', [
                'locale' => $locale, 'model' => 'Meets', 'foreign_key' => $id, 'field' => 'name', 'content' => $name,
            ]);
        }
    }

    protected function swim(
        ?int $time = 30000,
        ?string $code = null,
        string $stroke = 'Free',
        string $course = 'SC',
        ?string $swimmer = null,
    ): ParsedTimeEntry {
        return new ParsedTimeEntry(
            rawEventString: '333m ' . $stroke,
            course: $course,
            time: $time,
            seedTime: null,
            place: 1,
            distanceMetres: 333,
            strokeName: $stroke,
            ageGroupRaw: '41-43',
            genderRaw: 'W',
            invalidReasonCode: $code,
            swimmerName: $swimmer,
        );
    }

    protected function parsedMeet(string $id, string $name, string $day, ParsedTimeEntry ...$swims): ParsedMeet
    {
        return new ParsedMeet($id, $name, new DateTimeImmutable($day), null, $swims, 'RAC');
    }

    /**
     * @return list<array<string, mixed>> The member's times, in the order they were written.
     */
    protected function timesOf(string $userId): array
    {
        return TableRegistry::getTableLocator()->get('SwimTimeEntries')->unhydratedFind()
            ->innerJoinWith('SwimTimeEntrySwimmers', fn($q) => $q->where(['SwimTimeEntrySwimmers.user_id' => $userId]))
            ->orderBy(['SwimTimeEntries.id' => 'ASC'])
            ->all()->toList();
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function ensureRows(string $table, array $rows): void
    {
        $c = ConnectionManager::get('test');
        foreach ($rows as $row) {
            if (!$c->selectQuery('id', $table)->where(['id' => $row['id']])->execute()->fetch()) {
                $c->insert($table, $row);
                $this->seeded[$table][] = (int)$row['id'];
            }
        }
    }
}
