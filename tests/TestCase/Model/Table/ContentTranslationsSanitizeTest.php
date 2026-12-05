<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\I18n;
use Cake\ORM\TableRegistry;

/**
 * Rich-text fields are cleaned on the way in (audit finding F7).
 *
 * Every translated value lands in content_translations, so ContentTranslationsTable is the one
 * chokepoint: a script does not survive a save of a rich-text field, in the default language or a
 * translation, while a plain-text field (a name) is left exactly as typed.
 */
class ContentTranslationsSanitizeTest extends AppTestCase
{
    /**
     * @var list<int>
     */
    private array $seasonIds = [];

    protected function tearDown(): void
    {
        $conn = ConnectionManager::get('test');
        foreach ($this->seasonIds as $id) {
            $conn->execute('DELETE FROM seasons WHERE id = ' . $id);
            $conn->execute("DELETE FROM content_translations WHERE model = 'Seasons' AND foreign_key = '" . $id . "'");
        }
        I18n::setLocale('en');
        parent::tearDown();
    }

    public function testAScriptDoesNotSurviveASave(): void
    {
        $seasons = TableRegistry::getTableLocator()->get('Seasons');
        $season = $seasons->newEntity([
            'start_date' => '2027-01-01', 'end_date' => '2027-12-31',
            'name' => 'Winter <script>x()</script>',
            'description' => '<p>Swim <strong>fast</strong>.</p><script>steal()</script>',
        ]);
        $seasons->saveOrFail($season);
        $id = (int)$season->id;
        $this->seasonIds[] = $id;

        $this->assertStringNotContainsString('<script', (string)$this->stored($id, 'description', 'en'));
        $this->assertStringContainsString('<strong>fast</strong>', (string)$this->stored($id, 'description', 'en'));
        // A plain-text field is not rich text: it is stored verbatim, escaped at output like always.
        $this->assertStringContainsString('<script>x()</script>', (string)$this->stored($id, 'name', 'en'));
    }

    public function testAScriptInATranslationDoesNotSurviveEither(): void
    {
        $seasons = TableRegistry::getTableLocator()->get('Seasons');
        $season = $seasons->newEntity([
            'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'description' => '<p>English</p>',
        ]);
        $seasons->saveOrFail($season);
        $id = (int)$season->id;
        $this->seasonIds[] = $id;

        I18n::setLocale('fr');
        $season = $seasons->get($id);
        $season->set('description', '<p>Français</p><img src=x onerror="alert(1)">');
        $seasons->saveOrFail($season);

        $this->assertStringNotContainsString('onerror', (string)$this->stored($id, 'description', 'fr'));
    }

    private function stored(int $id, string $field, string $locale): ?string
    {
        $row = ConnectionManager::get('test')->execute(
            'SELECT content FROM content_translations '
            . 'WHERE model = ? AND field = ? AND foreign_key = ? AND locale = ?',
            ['Seasons', $field, (string)$id, $locale],
        )->fetch('assoc');

        return $row['content'] ?? null;
    }
}
