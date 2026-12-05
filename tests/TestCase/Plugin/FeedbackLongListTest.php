<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Application;
use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Http\MiddlewareQueue;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\ORM\Entity;
use Cake\Routing\Router;
use Feedback\Error\CrashCapture;
use Feedback\Inspector\LongListInspector;
use Feedback\Middleware\PageInspectionMiddleware;
use Feedback\Service\Classifier;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The Feedback plugin reads the pages it serves and files a “Long list” report for a dropdown with
 * more options than anybody should scroll.
 *
 * Three things have to hold for the reports to be worth reading: the count is what a reader scrolls
 * through, whatever drew the list; one field on one page is one report however often it is seen;
 * and a report declined as “that list is fine” stays declined. A fourth is Open Swim Club's own: CakeDC/Users
 * is loaded after the plugin, so the inspector sits outside authentication and has to find out who
 * was signed in from the request the controller ran with.
 */
class FeedbackLongListTest extends AppTestCase
{
    private const USER = '9bc10000-0000-4000-8000-000000000001';
    private const OTHER_USER = '9bc10000-0000-4000-8000-000000000002';

    protected function setUp(): void
    {
        parent::setUp();
        // See FeedbackCaptureTest: `default` is mid-transaction under PHPUnit.
        Configure::write('Feedback.captureConnection', 'test');
        // tests/bootstrap.php switches every class off; this test is about this one.
        Configure::write('Feedback.capture.long_list', true);
        // Ask the database every time; the hour-long memory is a cost saving, not behaviour.
        Configure::write('Feedback.observationCache', false);
        Configure::write('Feedback.inspect.longList', 50);
        $this->wipe();
        CrashCapture::reset();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        CrashCapture::reset();
        Configure::write('Feedback.capture.long_list', false);
        Configure::delete('Feedback.captureConnection');
        Configure::write('Feedback.observationCache', 'default');
        parent::tearDown();
    }

    // ── Counting ──────────────────────────────────────────────────────────────

    /** Options in a group are what the reader scrolls through; the group is not. Datalists count. */
    public function testListsAreCountedWhateverDrewThem(): void
    {
        $html = '<select name="a"><optgroup label="G"><option>1</option><option>2</option></optgroup>'
            . '<option value=3>3</option></select>'
            . "<select id='b' class=\"x\">" . $this->optionTags(4) . '</select>'
            . '<datalist id="orgs">' . str_repeat('<option value="x">', 5) . '</datalist>'
            . '<SELECT>' . $this->optionTags(6) . '</SELECT>';

        $this->assertSame([
            ['subject' => 'a', 'count' => 3],
            ['subject' => 'b', 'count' => 4],
            ['subject' => 'orgs', 'count' => 5],
            ['subject' => 'select #4', 'count' => 6],
        ], LongListInspector::lists($html));
    }

    public function testMoreThanTheThresholdIsLongAndTheThresholdItselfIsNot(): void
    {
        $inspector = new LongListInspector();
        $request = new ServerRequest(['url' => '/admin/swimmers/add']);

        $this->assertSame([], $inspector->inspect($this->select('user_id', 50), $request));
        $found = $inspector->inspect($this->select('user_id', 51), $request);
        $this->assertCount(1, $found);
        $this->assertSame('user_id', $found[0]->subject);
        $this->assertStringContainsString('51', $found[0]->title);

        Configure::write('Feedback.inspect.longList', 0);
        $this->assertSame([], $inspector->inspect($this->select('user_id', 500), $request), '0 switches it off.');
    }

    // ── The middleware ────────────────────────────────────────────────────────

    public function testALongListOnAPageFilesAReport(): void
    {
        $this->serve($this->select('user_id', 60), '/admin/swimmers/add');

        $report = $this->reports()[0] ?? null;
        $this->assertNotNull($report, 'A long select files a report.');
        $this->assertSame('enhancement', $report['kind']);
        $this->assertSame('long_list', $report['auto_class']);
        $this->assertStringContainsString('user_id', $report['title']);
        $this->assertSame('/admin/swimmers/add', $report['page_url']);
    }

    /** Only HTML a signed-in reader asked for: not JSON, not a form post, not an anonymous page. */
    public function testOnlyAPageASignedInReaderAskedForIsRead(): void
    {
        $long = $this->select('user_id', 60);

        $this->serve($long, '/admin/swimmers/add', contentType: 'application/json');
        $this->serve($long, '/admin/swimmers/add', method: 'POST');
        $this->serve($long, '/admin/swimmers/add', userId: null);

        $this->assertSame([], $this->reports());
    }

    /**
     * Outside authentication the request has no identity; the one the controller ran with does.
     *
     * This is how it runs in Open Swim Club: config/plugins.php loads the plugin before Application adds
     * CakeDC/Users, so the plugin's middleware is queued ahead of the one that signs people in.
     */
    public function testTheReaderIsFoundWhenTheInspectorSitsOutsideAuthentication(): void
    {
        $this->serve($this->select('user_id', 60), '/admin/swimmers/add', identityInside: true);

        $this->assertCount(1, $this->reports());
    }

    /** Loading the plugin puts the inspector in the queue; the host adds nothing. */
    public function testLoadingThePluginIsAllItTakes(): void
    {
        $app = new Application(CONFIG);
        $app->bootstrap();
        $app->pluginBootstrap();
        $queue = $app->pluginMiddleware($app->middleware(new MiddlewareQueue()));

        $found = false;
        foreach ($queue as $middleware) {
            $found = $found || $middleware instanceof PageInspectionMiddleware;
        }
        $this->assertTrue($found);
    }

    // ── One report per field per page ─────────────────────────────────────────

    public function testOneFieldOnOnePageIsOneReport(): void
    {
        $this->serve($this->select('user_id', 60), '/admin/swimmers/add');
        CrashCapture::reset();
        $this->serve($this->select('user_id', 60), '/admin/swimmers/add', userId: self::OTHER_USER);

        $reports = $this->reports();
        $this->assertCount(1, $reports);
        $this->assertSame(2, (int)$reports[0]['occurrence_count']);
        $this->assertSame(2, (int)$reports[0]['affected_users']);

        $this->serve($this->select('season_id', 60), '/admin/swimmers/add');
        $this->assertCount(2, $this->reports(), 'Another field on the page is another report.');
    }

    /** Declining one is the answer “that list is fine”: it is not reopened as a regression. */
    public function testADeclinedReportStaysDeclined(): void
    {
        $this->serve($this->select('user_id', 60), '/admin/swimmers/add');
        $this->setReportStatus('declined');
        CrashCapture::reset();

        $this->serve($this->select('user_id', 60), '/admin/swimmers/add', userId: self::OTHER_USER);

        $reports = $this->reports();
        $this->assertCount(1, $reports);
        $this->assertSame(1, (int)$reports[0]['occurrence_count']);
    }

    /** Resolving one says the list was fixed; a list that grows long again is a regression. */
    public function testAResolvedReportComesBackAsARegression(): void
    {
        $this->serve($this->select('user_id', 60), '/admin/swimmers/add');
        $this->setReportStatus('resolved');
        CrashCapture::reset();

        $this->serve($this->select('user_id', 60), '/admin/swimmers/add', userId: self::OTHER_USER);

        $reports = $this->reports();
        $this->assertCount(2, $reports);
        $this->assertStringStartsWith('[regression]', $reports[1]['title']);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function optionTags(int $n): string
    {
        $out = '';
        for ($i = 1; $i <= $n; $i++) {
            $out .= '<option value="' . $i . '">Option ' . $i . '</option>';
        }

        return $out;
    }

    private function select(string $name, int $n): string
    {
        return '<html><body><form><select name="' . $name . '">' . $this->optionTags($n) . '</select></form></body></html>';
    }

    /**
     * Pass a page through the inspector.
     *
     * With `$identityInside`, the identity is only on the request the handler sees — the request
     * the middleware is given has none, as when authentication runs after it.
     */
    private function serve(
        string $html,
        string $url,
        ?string $userId = self::USER,
        string $method = 'GET',
        string $contentType = 'text/html',
        bool $identityInside = false,
    ): void {
        $request = new ServerRequest(['url' => $url, 'environment' => ['REQUEST_METHOD' => $method]]);
        $signedIn = $userId !== null ? $request->withAttribute('identity', new Entity(['id' => $userId])) : $request;
        $response = (new Response())->withType($contentType === 'text/html' ? 'html' : 'json')->withStringBody($html);
        $handler = new class ($response, $signedIn) implements RequestHandlerInterface {
            public function __construct(private ResponseInterface $response, private ServerRequest $inner)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                // What BaseApplication::handle() does with the request the controller gets.
                Router::setRequest($this->inner);

                return $this->response;
            }
        };

        (new PageInspectionMiddleware())->process($identityInside ? $request : $signedIn, $handler);
    }

    private function setReportStatus(string $status): void
    {
        ConnectionManager::get('test')->execute(
            'UPDATE feedback_reports SET status = ? WHERE auto_class = ?',
            [$status, Classifier::LONG_LIST],
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function reports(): array
    {
        return ConnectionManager::get('test')->execute(
            'SELECT * FROM feedback_reports WHERE auto_class = ? ORDER BY id',
            [Classifier::LONG_LIST],
        )->fetchAll('assoc');
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute(
            'DELETE o FROM feedback_report_occurrences o JOIN feedback_reports r ON r.id = o.report_id WHERE r.auto_class = ?',
            [Classifier::LONG_LIST],
        );
        $conn->execute('DELETE FROM feedback_reports WHERE auto_class = ?', [Classifier::LONG_LIST]);
    }
}
