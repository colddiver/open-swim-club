<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Service\Email\EmailPreferences;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Service\Email\EmailFixtureTrait;
use Cake\Cache\Cache;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestEmailTransport;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Stopping the newsletters, and getting them again.
 */
class EmailPreferencesControllerTest extends AppTestCase
{
    use EmailFixtureTrait;
    use EmailTrait;
    use IntegrationTestTrait;

    private const PAGE = '/email-preferences';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::clear('rate_limit');
        $this->seedEmail();
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
    }

    protected function tearDown(): void
    {
        $this->unseedEmail();
        Cache::clear('rate_limit');
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testAMemberStopsThemAndGetsThemAgain(): void
    {
        $this->as(self::MEMBER);

        $this->get(self::PAGE);
        $this->assertResponseOk();
        $this->assertResponseContains('sc-member@example.test');
        $this->assertSame([], $this->out(), 'opening the page changes nothing');

        $this->post(self::PAGE, ['newsletters' => '0']);
        $this->assertSame(['sc-member@example.test'], $this->out());
        $this->get('/users/profile');
        $this->assertResponseOk();
        $this->assertResponseContains('/email-preferences');

        $this->post(self::PAGE, ['newsletters' => '1']);
        $this->assertSame([], $this->out());
    }

    /** Somebody with no account, by the link in an email sent to them; what they post cannot say who they are. */
    #[WithoutErrorHandler]
    public function testTheSignedLinkIsForItsAddressOnly(): void
    {
        $this->get(self::PAGE);
        $link = EmailPreferences::urlFor('Guest@example.test');
        $path = (string)parse_url($link, PHP_URL_PATH) . '?' . parse_url($link, PHP_URL_QUERY);

        $this->get($path);
        $this->assertResponseOk();
        $this->assertResponseContains('guest@example.test');
        $this->assertSame([], $this->out());

        $this->post($path, ['newsletters' => '0', 'address' => 'sc-exec@example.test']);
        $this->assertSame(['guest@example.test'], $this->out());

        $this->post(str_replace('guest%40', 'other%40', $path), ['newsletters' => '0']);
        $this->assertSame(['guest@example.test'], $this->out(), 'the key is for another address');
    }

    /** The same words whether the club has the address or not, and the link only to the address itself. */
    #[WithoutErrorHandler]
    public function testAVisitorIsSentTheLink(): void
    {
        $this->get(self::PAGE);
        $this->assertResponseOk();

        $this->post(self::PAGE, ['email' => 'nobody@example.test']);
        $this->assertResponseCode(302);
        $said = $this->said();
        $this->assertMailCount(0);

        $this->post(self::PAGE, ['email' => 'SC-Member@example.test', 'newsletters' => '0']);
        $this->assertSame($said, $this->said());
        $this->assertSame([], $this->out());
        $this->assertMailCount(1);
        $this->assertMailSentTo('sc-member@example.test');
        $this->assertStringContainsString(
            h(EmailPreferences::urlFor('sc-member@example.test')),
            TestEmailTransport::getMessages()[0]->getBodyHtml(),
        );

        foreach (range(1, 5) as $ignored) {
            $this->post(self::PAGE, ['email' => 'sc-member@example.test']);
        }
        $this->assertMailCount(2, 'two in ten minutes, however often it is asked');
        $this->assertSame($said, $this->said());

        $this->post(self::PAGE, ['email' => ['x']]);
        $this->assertResponseCode(302);
    }

    /**
     * @return list<string>
     */
    private function out(): array
    {
        return TableRegistry::getTableLocator()->get('EmailOptOuts')->find()->all()->extract('email')->toList();
    }

    private function said(): string
    {
        return (string)($this->_flashMessages['flash'][0]['message'] ?? '');
    }
}
