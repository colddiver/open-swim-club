<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Email;

use App\Service\Email\EmailDispatcher;
use App\Service\Email\StoreNotices;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Event\EventManager;
use Cake\I18n\I18n;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\TestEmailTransport;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The emails the site sends by itself: worded for whoever reads them, and one at a time.
 */
class EmailDispatcherTest extends AppTestCase
{
    use EmailFixtureTrait;
    use EmailTrait;

    private const DONE = 'season_registration.completed';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEmail();
        ConnectionManager::get('test')->update('users', ['preferred_language' => 'fr'], ['id' => self::MEMBER]);
        ConnectionManager::get('test')->update('users', ['preferred_language' => 'en'], ['id' => self::EXEC]);
    }

    protected function tearDown(): void
    {
        I18n::setLocale('en');
        $this->unseedEmail();
        parent::tearDown();
    }

    /** A name is text: it must not become a link or a picture in somebody else's inbox. */
    public function testWhatSomebodyTypedIsTextInTheMessageAndAsTypedInTheSubject(): void
    {
        $name = '<a href="https://evil.example">O\'Neil</a>';
        ConnectionManager::get('test')->update('users', ['first_name' => $name], ['id' => self::MEMBER]);
        $this->trigger(99501, self::DONE, ['executives'], ['en' => 'New: {{user.first_name}}'], [], '{{user.first_name}}');

        $this->dispatch();

        $this->assertMailCount(1);
        $this->assertMailContainsHtml('New: &lt;a href=');
        $this->assertMailSubjectContains("O'Neil</a>");
    }

    /** The caller's HTML is still HTML. */
    public function testATableOfItemsIsNotEscaped(): void
    {
        $this->trigger(99501, self::DONE, ['subject'], ['en' => '{{membership.order_recap}}', 'fr' => '{{membership.order_recap}}']);

        $this->dispatch(['tokens' => ['membership.order_recap' => '<table><tr><td>x</td></tr></table>']]);

        $this->assertMailContainsHtml('<table><tr><td>x</td></tr></table>');
    }

    public function testEachReaderGetsTheirOwnLanguage(): void
    {
        $body = '{{membership.order_recap}}|{{season.start_date}}';
        $this->trigger(99501, self::DONE, ['subject', 'executives'], ['en' => $body, 'fr' => $body]);

        $this->dispatch(['tokens' => fn(): array => ['membership.order_recap' => __('Yes')]]);

        $this->assertMailCount(2);
        $this->assertMailContainsAt($this->at('sc-exec@example.test'), 'Yes|');
        $this->assertMailContainsAt($this->at('sc-member@example.test'), 'Oui|');
        $this->assertSame('en', I18n::getLocale(), 'and the site is left as it was');
    }

    /** A store notice knows only an address: the language is the account's. */
    public function testAStoreNoticeIsWordedForTheBuyer(): void
    {
        $body = 'Items{{context.name}}. {{order.notes}}{{order.items}}';
        $this->trigger(99501, 'store_order.cancelled', ['subject'], ['en' => 'EN ' . $body, 'fr' => 'FR ' . $body]);
        $buyer = TableRegistry::getTableLocator()->get('MeetSwimmers')
            ->newEntity(['first_name' => 'Léa', 'email' => 'sc-member@example.test'], ['validate' => false]);

        $sent = StoreNotices::send(
            'store_order.cancelled',
            $this->membership(),
            $buyer,
            [['product' => 'Cap', 'variant' => '<b>Red</b>', 'qty' => 2, 'variant_id' => 0]],
            null,
            "Sorry <script>\nsee you",
        );

        $this->assertTrue($sent);
        $this->assertMailContainsHtml('FR Items');
        $this->assertMailContainsHtml('Sorry &lt;script&gt;');
        $this->assertMailContainsHtml('&lt;b&gt;Red&lt;/b&gt;');
    }

    /** One address that cannot be written to must not keep the others from hearing. */
    public function testTheOthersAreWrittenToWhenOneFails(): void
    {
        ConnectionManager::get('test')->update('users', ['email' => 'not an address'], ['id' => self::MEMBER]);
        $this->trigger(99501, self::DONE, ['subject', 'executives'], ['en' => 'Hi', 'fr' => 'Hi']);

        $this->dispatch();

        $this->assertMailCount(1);
        $this->assertMailSentTo('sc-exec@example.test');
        $this->assertSame(1, (int)$this->value("SELECT COUNT(*) FROM email_logs WHERE status = 'sent'"));
        $this->assertSame(1, (int)$this->value(
            "SELECT COUNT(*) FROM email_logs WHERE status = 'failed' AND sent_to_count = 0 AND error_message <> ''",
        ));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function conditionProvider(): array
    {
        return [
            'another word' => ['{"wizard_step":"store"}', false],
            'the word' => ['{"wizard_step":"4"}', true],
            'yes, for yes' => ['{"is_complete":true}', true],
            'yes, written 1' => ['{"is_complete":"1"}', true],
            'no, for yes' => ['{"is_complete":false}', false],
            'no, for what is not there' => ['{"is_paid":0}', true],
        ];
    }

    #[DataProvider('conditionProvider')]
    public function testAConditionComparesWhatItSays(string $condition, bool $sent): void
    {
        ConnectionManager::get('test')->update(
            'season_memberships',
            ['is_complete' => 1, 'wizard_step' => 4],
            ['id' => self::M_NOW],
        );
        $this->trigger(99501, self::DONE, ['subject'], ['en' => 'Hi', 'fr' => 'Hi'], ['conditions' => $condition]);

        $this->dispatch();

        $this->assertMailCount($sent ? 1 : 0);
    }

    /** The colours and wording of the site are read once for each language, not for each reader. */
    public function testTheSiteIsReadOnceHoweverManyReaders(): void
    {
        $c = ConnectionManager::get('test');
        foreach ([self::COACH, self::STRANGER] as $id) {
            $c->insert('club_executives', ['season_id' => self::NOW, 'user_id' => $id, 'club_executive_role_id' => 99401]);
        }
        $c->update('users', ['preferred_language' => 'en'], ['id IN' => [self::COACH, self::STRANGER]]);
        $this->trigger(99501, self::DONE, ['executives'], ['en' => 'Hi']);
        $reads = 0;
        EventManager::instance()->on('Model.beforeFind', function (EventInterface $event) use (&$reads): void {
            $reads += $event->getSubject()->getAlias() === 'CmsTokens' ? 1 : 0;
        });

        $this->dispatch();

        $this->assertMailCount(3);
        $this->assertSame(1, $reads);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function dispatch(array $context = []): void
    {
        (new EmailDispatcher())->dispatch(self::DONE, $this->membership(), $context);
    }

    private function membership(): EntityInterface
    {
        return TableRegistry::getTableLocator()->get('SeasonMemberships')->get(self::M_NOW);
    }

    /** Which of the messages went to an address. */
    private function at(string $email): int
    {
        foreach ($this->getSentMessages() as $i => $message) {
            if (array_key_exists($email, $message->getTo())) {
                return $i;
            }
        }
        $this->fail('Nothing went to ' . $email);
    }

    /**
     * @return array<int, \Cake\Mailer\Message>
     */
    private function getSentMessages(): array
    {
        return TestEmailTransport::getMessages();
    }
}
