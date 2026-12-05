<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Event\Event;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\ServerRequest;
use Cake\ORM\Entity;
use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;
use Cake\Routing\Router;
use Feedback\Error\CrashCapture;

/**
 * The headline of an automatic report is written by the application, not by the address bar.
 *
 * The title used to be `sprintf('… in %s', $request->getUri()->getPath())`, so whatever somebody
 * put in a URL became a sentence on the triage board in the application's own voice. `Dead link to
 * /Your-account-is-suspended-call-555-0100` is a phishing line that Open Swim Club appears to be saying, and
 * it arrives there by being typed.
 *
 * The route answers instead. What the browser asked for is still kept — in `page_url`, where it is
 * evidence rather than prose.
 */
class FeedbackAutoHeadlineTest extends AppTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // See FeedbackCaptureTest: named explicitly because `default` is mid-transaction under
        // PHPUnit and the capture rightly refuses to write into a doomed one.
        Configure::write('Feedback.captureConnection', 'test');
        Configure::write('Feedback.capture', [
            'crash' => true,
            'blocked_action' => true,
            'broken_link' => 'authenticated',
        ]);
        $this->wipe();
        CrashCapture::reset();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        CrashCapture::reset();
        Configure::delete('Feedback.captureConnection');
        parent::tearDown();
    }

    public function testTheHeadlineNamesTheRouteRatherThanTheSentenceInThePath(): void
    {
        $this->routes(withFallbacks: true);

        CrashCapture::handle($this->refusalOf(
            '/meets/view/4172/Your-account-is-suspended-call-555-0100-to-restore-it',
        ));

        $row = $this->lastReport();

        $this->assertSame('Action refused at Meets::view', $row['title']);
        $this->assertStringNotContainsString('suspended', $row['title']);
        $this->assertStringContainsString(
            'Your-account-is-suspended',
            (string)$row['page_url'],
            'The URL itself is the evidence and must still be recorded — just not as the headline.',
        );
    }

    public function testAPathThatRoutesNowhereIsNormalisedIntoTheHeadline(): void
    {
        // No fallbacks: nothing but the one connected route parses, which is the state a path
        // reaches when it is genuinely rot.
        $this->routes(withFallbacks: false);

        CrashCapture::handle($this->refusalOf(
            '/orders/4172/items/9981/note/Call 555-0100 now or your account will be closed for good',
        ));

        $title = (string)$this->lastReport()['title'];

        $this->assertStringStartsWith('Action refused at /orders/{n}/items/{n}/note/', $title);
        $this->assertStringEndsWith('…', $title, 'A long path is cut short rather than narrated.');
        // The prefix is 'Action refused at ' (18) plus at most PATH_HEADLINE_MAX (60) and the
        // ellipsis. Pinned as a number because the point of the cap is that there is one.
        $this->assertLessThanOrEqual(79, mb_strlen($title));
    }

    public function testAFallbackRouteThatNamesNothingRealIsNotTreatedAsARoute(): void
    {
        // `fallbacks()` parses `/{controller}/{action}/*` out of anything with two segments, so a
        // route matching is not on its own a statement that a controller exists.
        $this->routes(withFallbacks: true);

        CrashCapture::handle($this->refusalOf('/a<script>alert(1)</script>/b'));

        $row = $this->lastReport();

        $this->assertSame('Action refused at /a-script-alert-{n}-/script-/b', $row['title']);
        $this->assertStringNotContainsString('<', $row['title']);
    }

    /** The application's shape of routes: one real one, and optionally the catch-all Open Swim Club has. */
    private function routes(bool $withFallbacks): void
    {
        Router::createRouteBuilder('/')->scope('/', function (RouteBuilder $builder) use ($withFallbacks): void {
            $builder->setRouteClass(DashedRoute::class);
            $builder->connect('/meets/view/*', ['controller' => 'Meets', 'action' => 'view']);
            if ($withFallbacks) {
                $builder->fallbacks();
            }
        });
    }

    /** The event CakePHP's exception trap dispatches, for a signed-in user being refused. */
    private function refusalOf(string $path): Event
    {
        $request = (new ServerRequest(['url' => $path]))
            ->withAttribute('identity', new Entity(['id' => 'someone']));

        return new Event('Exception.beforeRender', null, [
            'exception' => new ForbiddenException(),
            'request' => $request,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function lastReport(): array
    {
        $row = ConnectionManager::get('test')->execute(
            'SELECT title, page_url, page_route FROM feedback_reports ORDER BY id DESC LIMIT 1',
        )->fetch('assoc');

        $this->assertIsArray($row, 'Nothing was recorded; the report went to the fallback log.');

        return $row;
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM feedback_report_occurrences');
        $conn->execute('DELETE FROM feedback_reports');
    }
}
