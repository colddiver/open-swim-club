<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Behavior;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\I18n;
use Cake\ORM\TableRegistry;

/**
 * Every translated table keeps its translations in one table, `content_translations`, told apart
 * by `model`. A record's id is only unique within its own model, so a translation is found by
 * model, id, language and field together.
 *
 * CakePHP 5.4.4 left the model out when it looked for the translation a save should update. Giving
 * a meet its English name then overwrote the English name of whatever other record had the same id
 * (an email trigger, a place), and the meet got none. 5.4.5 puts the model back; this keeps it so.
 */
class TranslationsStayWithTheirModelTest extends AppTestCase
{
    private const ID = 97501;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->insert('meets', [
            'id' => self::ID, 'is_externally_hosted' => 1, 'has_club_registration' => 1,
            'start_datetime' => '2026-11-14 08:00:00', 'is_published' => 0, 'age_rule' => 'age_on_dec31',
        ]);
        $c->insert('content_translations', ['model' => 'Meets', 'foreign_key' => self::ID, 'field' => 'name', 'locale' => 'fr', 'content' => 'Omnium d’automne']);
        // Another model's record under the same id, with a translation in the language about to be added.
        $c->insert('content_translations', ['model' => 'EmailTriggers', 'foreign_key' => self::ID, 'field' => 'name', 'locale' => 'en', 'content' => 'Untouched']);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        I18n::setLocale(I18n::getDefaultLocale());
        parent::tearDown();
    }

    public function testAddingALanguageLeavesOtherModelsAlone(): void
    {
        I18n::setLocale('fr');
        $meets = TableRegistry::getTableLocator()->get('Meets');
        $meet = $meets->find('translations')->where(['Meets.id' => self::ID])->firstOrFail();
        $meet = $meets->patchEntity($meet, ['_translations' => ['en' => ['name' => 'Fall Open']]]);
        $meets->saveOrFail($meet);

        $this->assertSame(
            ['EmailTriggers' => 'Untouched', 'Meets' => 'Fall Open'],
            $this->englishNames(),
            'the meet has its English name, and the email trigger keeps its own',
        );
    }

    /**
     * @return array<string, string> model => content, for the English names under the test id.
     */
    private function englishNames(): array
    {
        $rows = ConnectionManager::get('test')->selectQuery(['model', 'content'], 'content_translations')
            ->where(['foreign_key' => self::ID, 'field' => 'name', 'locale' => 'en'])
            ->orderBy(['model' => 'ASC'])
            ->execute()
            ->fetchAll('assoc');

        return array_column($rows, 'content', 'model');
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->deleteQuery('content_translations')
            ->where(['foreign_key' => self::ID, 'model IN' => ['Meets', 'EmailTriggers']])
            ->execute();
        $c->deleteQuery('meets')->where(['id' => self::ID])->execute();
    }
}
