<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use App\Test\TestCase\AppTestCase;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Datasource\ConnectionManager;

/**
 * The report names a translation written while another table's record was saved, and nothing else.
 */
class TranslationDamageReportCommandTest extends AppTestCase
{
    use ConsoleIntegrationTestTrait;

    private const ID = 97502;

    /**
     * @var list<int>
     */
    private array $rows = [];

    protected function setUp(): void
    {
        parent::setUp();
        $c = ConnectionManager::get('test');
        // An email trigger's name, rewritten by a meet's save; and a meet's, written by its own.
        foreach ([['EmailTriggers', 'Fall Open', 'meets'], ['Meets', 'Omnium', 'meets']] as [$model, $content, $parent]) {
            $c->insert('content_translations', [
                'model' => $model, 'foreign_key' => self::ID, 'field' => 'name', 'locale' => 'en', 'content' => $content,
            ]);
            $id = (int)$c->getDriver()->lastInsertId();
            $this->rows[] = $id;
            $c->insert('audit_logs', [
                'transaction_key' => 'tdr-' . $id, 'type' => 'update', 'source' => 'content_translations',
                'primary_key' => (string)$id, 'parent_source' => $parent, 'original' => '[]',
                'changed' => '{"foreign_key":' . self::ID . '}', 'meta' => '{"url":"/admin/meet/entry-files/match/x"}',
                'user_name' => 'Report Tester', 'created' => gmdate('Y-m-d H:i:s'),
            ]);
        }
    }

    protected function tearDown(): void
    {
        $c = ConnectionManager::get('test');
        $c->deleteQuery('audit_logs')->where(['transaction_key LIKE' => 'tdr-%'])->execute();
        if ($this->rows) {
            $c->deleteQuery('content_translations')->where(['id IN' => $this->rows])->execute();
        }
        parent::tearDown();
    }

    public function testItNamesTheRowAnotherRecordsSaveWrote(): void
    {
        $this->exec('translation_damage_report');

        $this->assertExitSuccess();
        $this->assertOutputContains('EmailTriggers #' . self::ID . ' name [en] now reads "Fall Open"');
        $this->assertOutputContains('written while saving meets #' . self::ID);
        $this->assertOutputNotContains('Meets #' . self::ID . ' name [en]', 'a meet’s own save is not damage');
    }
}
