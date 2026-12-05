<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Event\Event;
use Cake\Http\ServerRequest;
use Cake\I18n\DateTime;
use Cake\ORM\Entity;
use Cake\Routing\Exception\MissingRouteException;
use Feedback\Error\CrashCapture;
use RuntimeException;

/**
 * The capture's two time windows are as wide as they say, in a club that is not on UTC.
 *
 * `occurred_at` and `created` are written as UTC. The one-minute occurrence limit and the
 * one-hour broken-link cap used to measure "a minute ago" with `date()`, which is PHP's default
 * timezone -- the club's (config/bootstrap.php) -- so in Halifax each window reached three or four
 * hours back, and a repeat occurrence half an hour later went uncounted.
 *
 * The suite runs on UTC, where the two clocks agree and the mistake cannot be seen, so these tests
 * move PHP's default timezone for their duration.
 */
class FeedbackCaptureWindowsTest extends AppTestCase
{
    private const USER = '9b991000-0000-4000-8000-000000000001';

    private string $timezone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('America/Halifax');

        // See FeedbackCaptureTest: `default` is mid-transaction under PHPUnit.
        Configure::write('Feedback.captureConnection', 'test');
        Configure::write('Feedback.capture', ['crash' => true, 'blocked_action' => true, 'broken_link' => 'all']);
        Configure::write('Feedback.autoReportsPerUserPerHour', 0);
        $this->wipe();
        CrashCapture::reset();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        CrashCapture::reset();
        Configure::delete('Feedback.captureConnection');
        Configure::delete('Feedback.autoReportsPerUserPerHour');
        Configure::delete('Feedback.brokenLinkCap');
        date_default_timezone_set($this->timezone);
        parent::tearDown();
    }

    public function testARepeatHalfAnHourLaterIsCountedAsAnotherOccurrence(): void
    {
        CrashCapture::handle($this->crash());
        CrashCapture::reset();
        $this->assertSame(1, $this->occurrenceCount());

        // The first one happened half an hour ago, not just now.
        ConnectionManager::get('test')->execute(
            'UPDATE feedback_report_occurrences SET occurred_at = ?',
            [$this->utcAgo('-30 minutes')],
        );

        CrashCapture::handle($this->crash());

        $this->assertSame(
            2,
            $this->occurrenceCount(),
            'Thirty minutes is outside a one-minute window, whatever timezone PHP is in.',
        );
    }

    public function testARepeatWithinTheMinuteIsStillNotCounted(): void
    {
        CrashCapture::handle($this->crash());
        CrashCapture::reset();
        CrashCapture::handle($this->crash());

        $this->assertSame(1, $this->occurrenceCount());
    }

    public function testBrokenLinksFiledTwoHoursAgoDoNotCountAgainstThisHoursCap(): void
    {
        Configure::write('Feedback.brokenLinkCap', 2);
        $conn = ConnectionManager::get('test');
        foreach ([99911, 99912] as $id) {
            $conn->insert('feedback_reports', [
                'id' => $id, 'kind' => 'bug', 'source' => 'auto', 'auto_class' => 'broken_link',
                'status' => 'new', 'title' => 'Dead link ' . $id, 'is_public' => 1,
                'fingerprint' => 'fp-' . $id,
                'created' => $this->utcAgo('-2 hours'), 'modified' => $this->utcAgo('-2 hours'),
            ]);
        }

        CrashCapture::handle($this->deadLink('/no-such-page-at-all'));

        $this->assertSame(
            3,
            (int)$conn->execute(
                "SELECT COUNT(*) c FROM feedback_reports WHERE auto_class = 'broken_link'",
            )->fetch('assoc')['c'],
            'The cap is per hour; two hours ago is not this hour.',
        );
    }

    public function testBrokenLinksFiledThisHourStillCountAgainstTheCap(): void
    {
        Configure::write('Feedback.brokenLinkCap', 2);
        $conn = ConnectionManager::get('test');
        foreach ([99913, 99914] as $id) {
            $conn->insert('feedback_reports', [
                'id' => $id, 'kind' => 'bug', 'source' => 'auto', 'auto_class' => 'broken_link',
                'status' => 'new', 'title' => 'Dead link ' . $id, 'is_public' => 1,
                'fingerprint' => 'fp-' . $id,
                'created' => $this->utcAgo('-10 minutes'), 'modified' => $this->utcAgo('-10 minutes'),
            ]);
        }

        CrashCapture::handle($this->deadLink('/another-page-that-is-not-there'));

        $this->assertSame(
            2,
            (int)$conn->execute(
                "SELECT COUNT(*) c FROM feedback_reports WHERE auto_class = 'broken_link'",
            )->fetch('assoc')['c'],
        );
    }

    /**
     * The same failure each time it is called: one exception object, so one fingerprint. Two
     * `new` calls would carry two different traces from the two lines of this test that made them.
     */
    private function crash(): Event
    {
        static $exception = null;
        $exception ??= new RuntimeException('the same failure, twice');
        $request = (new ServerRequest(['url' => '/meets/view/4172']))
            ->withAttribute('identity', new Entity(['id' => self::USER]));

        return new Event('Exception.beforeRender', null, [
            'exception' => $exception,
            'request' => $request,
        ]);
    }

    private function deadLink(string $path): Event
    {
        return new Event('Exception.beforeRender', null, [
            'exception' => new MissingRouteException(['url' => $path]),
            'request' => new ServerRequest(['url' => $path]),
        ]);
    }

    private function utcAgo(string $offset): string
    {
        return (new DateTime($offset))->setTimezone('UTC')->format('Y-m-d H:i:s');
    }

    private function occurrenceCount(): int
    {
        return (int)ConnectionManager::get('test')
            ->execute('SELECT COUNT(*) c FROM feedback_report_occurrences')
            ->fetch('assoc')['c'];
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM feedback_report_occurrences');
        $conn->execute('DELETE FROM feedback_reports');
    }
}
