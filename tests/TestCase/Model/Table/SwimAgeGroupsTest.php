<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Entity\User;
use App\Model\Table\SwimAgeGroupsTable;
use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\I18n\DateTime;

/**
 * Which age group somebody is in: by the club's setting, for the season they are registering in, and
 * the same one wherever it is asked.
 */
class SwimAgeGroupsTest extends AppTestCase
{
    private mixed $policy;

    /**
     * @var list<array<string, mixed>>
     */
    private array $had = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = Configure::read('App.ageGroupPolicy');
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        $this->had = $c->execute('SELECT id, min_age, max_age FROM swim_age_groups')->fetchAll('assoc');
        $c->execute('DELETE FROM swim_age_groups');
        // The eldest has the lowest id, and the two overlap at 25.
        $c->insert('swim_age_groups', ['id' => 99401, 'min_age' => 25, 'max_age' => 29]);
        $c->insert('swim_age_groups', ['id' => 99402, 'min_age' => 18, 'max_age' => 25]);
        $c->execute('SET FOREIGN_KEY_CHECKS=1');
        DateTime::setTestNow(new DateTime('2027-02-01 12:00:00'));
    }

    protected function tearDown(): void
    {
        DateTime::setTestNow();
        Configure::write('App.ageGroupPolicy', $this->policy);
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        $c->execute('DELETE FROM swim_age_groups');
        foreach ($this->had as $row) {
            $c->insert('swim_age_groups', $row);
        }
        $c->execute('SET FOREIGN_KEY_CHECKS=1');
        parent::tearDown();
    }

    /** Registering for one season in September and in February gave two different groups. */
    public function testTheSeasonsYearDecidesNotTheDayOfRegistering(): void
    {
        Configure::write('App.ageGroupPolicy', 'dec31');
        // 25 on 31 December 2026, 26 a year later.
        $born = new Date('2001-06-01');
        $this->assertSame(99402, $this->ageGroups()->idForDateOfBirth($born, new Date('2026-09-01')));
        $this->assertSame(99401, $this->ageGroups()->idForDateOfBirth($born));
    }

    public function testTheSettingIsFollowed(): void
    {
        Configure::write('App.ageGroupPolicy', 'registration_date');
        // 25 today, 26 by the end of the year.
        $born = new Date('2001-06-01');
        $this->assertSame(99402, $this->ageGroups()->idForDateOfBirth($born, new Date('2026-09-01')));
        $user = new User(['date_of_birth' => $born]);
        $this->assertSame(99402, $user->age_group_id);
    }

    public function testNoBirthdayIsNoGroup(): void
    {
        $this->assertNull($this->ageGroups()->idForDateOfBirth(null));
        $user = new User([]);
        $this->assertNull($user->age_group_id);
    }

    private function ageGroups(): SwimAgeGroupsTable
    {
        $groups = $this->getTableLocator()->get('SwimAgeGroups');
        assert($groups instanceof SwimAgeGroupsTable);

        return $groups;
    }
}
