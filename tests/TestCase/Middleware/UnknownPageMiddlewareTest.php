<?php
declare(strict_types=1);

namespace App\Test\TestCase\Middleware;

use App\Error\UnknownPageException;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Service\Email\EmailFixtureTrait;
use Cake\Core\Configure;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * An address that leads nowhere is not found, whoever asks, and one that exists still asks to sign in.
 */
class UnknownPageMiddlewareTest extends AppTestCase
{
    use EmailFixtureTrait;
    use IntegrationTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedEmail();
    }

    protected function tearDown(): void
    {
        $this->unseedEmail();
        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function nowhere(): array
    {
        return [
            'what a crawler kept of the old site' => ['/news/index/practices/view/81/memberships/join/3/sort:title'],
            'no such controller' => ['/nothing-here/at/all'],
            'no such action' => ['/meets/nothing-here'],
            'under admin' => ['/admin/nothing-here'],
            'a method every controller has' => ['/meets/initialize'],
            'a method that is nobody else\'s' => ['/meets/_open-to'],
        ];
    }

    #[DataProvider('nowhere')]
    #[WithoutErrorHandler]
    public function testNobodyIsAskedToSignInForNothing(string $address): void
    {
        $this->get($address);
        $this->assertResponseCode(404, 'not signed in');

        $this->as(self::SUPER);
        $this->get($address);
        $this->assertResponseCode(404, 'signed in');
    }

    /** @return array<string, array{string}> */
    public static function somewhere(): array
    {
        return [
            'the admin area' => ['/admin'],
            'an admin screen' => ['/admin/email/templates'],
            'the profile' => ['/profile'],
            'a plugin\'s screen' => ['/feedback/triage'],
        ];
    }

    #[DataProvider('somewhere')]
    #[WithoutErrorHandler]
    public function testAPageThatIsThereStillAsksToSignIn(string $address): void
    {
        $this->get($address);

        $this->assertRedirectContains('/login');
    }

    public function testCrawlersDoNotFillTheLog(): void
    {
        $this->assertContains(UnknownPageException::class, (array)Configure::read('Error.skipLog'));
    }
}
