<?php
declare(strict_types=1);

namespace App\Test\TestCase;

use Cake\Datasource\ConnectionManager;

/**
 * A small club's worth of meet results, for the queries that read them: personal bests, meet
 * history, club records, a meet's own results.
 *
 * Two swimmers and four meets, with the rows each of those queries has to leave out -- a relay, an
 * invalid swim, a time of zero, a practice time, a distance off the official grid, a meet with no
 * course, a time swum for another club -- so that pinning what they return pins what they skip.
 *
 * Courses are ids 1 and 2 because SwimmerStats counts short and long course by those ids.
 */
trait SwimResultsFixtureTrait
{
    protected const SC = 1;
    protected const LC = 2;
    protected const MALE = 8721;
    protected const FEMALE = 8722;
    protected const FR = 8721;
    protected const BK = 8722;
    protected const IM = 8723;
    protected const OPEN = 8721;
    protected const YOUTH = 8722;

    /** Autumn Open: short course, named in both languages. */
    protected const AUTUMN = 8721;
    /** Spring Classic: long course, named in English only. */
    protected const SPRING = 8722;
    /** No course recorded. */
    protected const NO_COURSE = 8723;
    /** Winter Sprint: short course, later than the Autumn Open and slower. */
    protected const WINTER = 8724;

    protected const ALEX = '8b872000-0000-4000-8000-000000000001';
    protected const BLAIR = '8b872000-0000-4000-8000-000000000002';

    /** swim_event_definitions.id => [stroke, distance, relay] */
    private const DEFINITIONS = [
        8721 => [self::FR, 50, 0],
        8722 => [self::FR, 100, 0],
        8723 => [self::BK, 50, 0],
        8724 => [self::IM, 200, 0],
        8725 => [self::FR, 50, 1],
        8726 => [self::FR, 25, 0],
    ];

    protected function seedSwimResults(): void
    {
        $this->wipeSwimResults();
        $conn = ConnectionManager::get('test');
        $translate = fn(string $model, int $id, string $field, string $locale, string $content) => $conn->insert(
            'content_translations',
            ['model' => $model, 'foreign_key' => $id, 'field' => $field, 'locale' => $locale, 'content' => $content],
        );

        foreach ([self::MALE => 'M', self::FEMALE => 'F'] as $id => $letter) {
            $conn->insert('swim_genders', ['id' => $id, 'applies_to_individuals' => 1, 'applies_to_events' => 1]);
            $translate('SwimGenders', $id, 'acronym', 'en', $letter);
        }
        $conn->insert('swim_courses', ['id' => self::SC, 'distance' => 25]);
        $conn->insert('swim_courses', ['id' => self::LC, 'distance' => 50]);
        foreach ([self::FR => ['FR', 'Freestyle', 'Libre'], self::BK => ['BK', 'Backstroke', 'Dos'], self::IM => ['IM', 'Individual Medley', 'QNI']] as $id => [$code, $en, $fr]) {
            $conn->insert('swim_strokes', ['id' => $id, 'code' => $code]);
            $translate('SwimStrokes', $id, 'name', 'en', $en);
            $translate('SwimStrokes', $id, 'name', 'fr', $fr);
        }
        $conn->insert('swim_age_groups', ['id' => self::OPEN, 'min_age' => 18, 'max_age' => 120]);
        $conn->insert('swim_age_groups', ['id' => self::YOUTH, 'min_age' => 11, 'max_age' => 17]);
        $conn->insert('swim_event_types', ['id' => 8721]);
        foreach (self::DEFINITIONS as $id => [$stroke, $distance, $relay]) {
            $conn->insert('swim_event_definitions', [
                'id' => $id, 'swim_event_type_id' => 8721, 'swim_stroke_id' => $stroke,
                'distance' => $distance, 'is_custom_distance' => 0, 'is_relay' => $relay,
            ]);
            $conn->insert('swim_events', ['id' => $id, 'swim_event_definition_id' => $id, 'swim_gender_id' => self::MALE]);
        }

        foreach ([self::ALEX => ['Alex', 'Arsenault'], self::BLAIR => ['Blair', 'Boudreau']] as $id => [$first, $last]) {
            $conn->insert('users', [
                'id' => $id, 'username' => 'sr-' . strtolower($first), 'email' => 'sr-' . strtolower($first) . '@example.invalid',
                'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
                'first_name' => $first, 'last_name' => $last, 'swim_gender_id' => self::MALE,
                'date_of_birth' => '1990-05-05', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }

        $meets = [
            self::AUTUMN => [self::SC, '2025-11-15 09:00:00', ['en' => 'Autumn Open', 'fr' => "Omnium d'automne"]],
            self::SPRING => [self::LC, '2026-03-07 10:00:00', ['en' => 'Spring Classic']],
            self::NO_COURSE => [null, '2026-05-01 09:00:00', ['en' => 'No Course Meet']],
            self::WINTER => [self::SC, '2026-01-20 18:30:00', ['en' => 'Winter Sprint', 'fr' => "Sprint d'hiver"]],
        ];
        foreach ($meets as $id => [$course, $start, $names]) {
            $conn->insert('meets', [
                'id' => $id, 'is_externally_hosted' => 1, 'has_club_registration' => 0,
                'swim_course_id' => $course, 'start_datetime' => $start, 'is_published' => 1,
                'age_rule' => 'age_on_dec31',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
            foreach ($names as $locale => $name) {
                $translate('Meets', $id, 'name', $locale, $name);
            }
        }

        $conn->insert('swim_service_clubs', [
            'id' => 8721, 'service_identifier' => 'test', 'club_code' => 'RBS', 'is_own_club' => 1,
        ]);

        // [id, swimmer, meet, definition, date, time, extra columns]
        $entries = [
            [8721, self::ALEX, self::AUTUMN, 8721, '2025-11-15', 3050, ['place' => 2, 'is_personal_best' => 1, 'club_code' => 'RBS']],
            // Faster, but swum for another club: no club record.
            [8722, self::BLAIR, self::AUTUMN, 8721, '2025-11-15', 2990, ['place' => 1, 'club_code' => 'OTH', 'counts_for_club_records' => 0]],
            [8723, self::ALEX, self::AUTUMN, 8723, '2025-11-15', 3500, ['club_code' => 'RBS']],
            [8724, self::ALEX, self::AUTUMN, 8724, '2025-11-15', 16000, ['club_code' => 'RBS']],
            // A relay leg.
            [8725, self::ALEX, self::AUTUMN, 8725, '2025-11-15', 2800, ['club_code' => 'RBS']],
            // Disqualified.
            [8726, self::ALEX, self::AUTUMN, 8721, '2025-11-15', 2000, ['is_valid' => 0, 'club_code' => 'RBS']],
            // Off the official grid.
            [8727, self::ALEX, self::AUTUMN, 8726, '2025-11-15', 1400, ['club_code' => 'RBS']],
            [8728, self::ALEX, self::SPRING, 8721, '2026-03-07', 3100, ['club_code' => 'RBS']],
            [8729, self::ALEX, self::SPRING, 8722, '2026-03-07', 6800, ['club_code' => 'RBS', 'sub_event_name' => 'Timed final']],
            [8730, self::BLAIR, self::SPRING, 8723, '2026-03-07', 3300, ['club_code' => 'RBS']],
            // No time.
            [8731, self::ALEX, self::SPRING, 8721, '2026-03-07', 0, ['club_code' => 'RBS']],
            [8732, self::ALEX, self::NO_COURSE, 8721, '2026-05-01', 2950, []],
            // Not at a meet at all.
            [8733, self::ALEX, null, 8721, '2026-02-01', 1000, ['swim_course_id' => self::SC]],
            [8734, self::ALEX, self::WINTER, 8721, '2026-01-20', 3200, ['club_code' => 'RBS']],
        ];
        foreach ($entries as [$id, $swimmer, $meet, $definition, $date, $time, $extra]) {
            $conn->insert('swim_time_entries', $extra + [
                'id' => $id, 'swim_age_group_id' => self::OPEN, 'swim_gender_id' => self::MALE,
                'meet_id' => $meet, 'swim_event_id' => $definition, 'date' => $date, 'time' => $time,
                'is_valid' => 1,
            ]);
            $conn->insert('swim_time_entry_swimmers', ['swim_time_entry_id' => $id, 'user_id' => $swimmer]);
        }
    }

    protected function wipeSwimResults(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM swim_time_entry_swimmers WHERE swim_time_entry_id BETWEEN 8721 AND 8799');
        $conn->execute('DELETE FROM swim_time_entries WHERE id BETWEEN 8721 AND 8799');
        $conn->execute('DELETE FROM swim_service_clubs WHERE id = 8721');
        $conn->execute('DELETE FROM meet_swimmers WHERE meet_id BETWEEN 8721 AND 8799');
        $conn->execute('DELETE FROM meets WHERE id BETWEEN 8721 AND 8799');
        $conn->execute("DELETE FROM users WHERE id LIKE '8b872000-%'");
        $conn->execute('DELETE FROM swim_events WHERE id BETWEEN 8721 AND 8799');
        $conn->execute('DELETE FROM swim_event_definitions WHERE id BETWEEN 8721 AND 8799');
        $conn->execute('DELETE FROM swim_event_types WHERE id = 8721');
        $conn->execute('DELETE FROM swim_age_groups WHERE id IN (8721, 8722)');
        $conn->execute('DELETE FROM swim_strokes WHERE id BETWEEN 8721 AND 8723');
        $conn->execute('DELETE FROM swim_courses WHERE id IN (1, 2)');
        $conn->execute('DELETE FROM swim_genders WHERE id IN (8721, 8722)');
        $conn->execute(
            "DELETE FROM content_translations WHERE (model IN ('Meets', 'SwimStrokes', 'SwimGenders') "
            . 'AND foreign_key BETWEEN 8721 AND 8799)',
        );
    }
}
