<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Http\ServerRequest;
use Cake\ORM\Entity;
use Feedback\Error\CrashCapture;
use Feedback\Service\Classifier;
use Feedback\Service\SystemReport;
use RuntimeException;

/**
 * A host files a report about something it noticed with nobody watching.
 *
 * Nobody reported it, so nobody's name goes on it, even when the request it happened on had one;
 * it names money, so it is never public; and since there is no account to count it against, the
 * subject and an hourly ceiling are all that bound it.
 */
class FeedbackSystemReportTest extends AppTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // See FeedbackCaptureTest: `default` is mid-transaction under PHPUnit.
        Configure::write('Feedback.captureConnection', 'test');
        Configure::write('Feedback.capture.payment', true);
        $this->wipe();
        CrashCapture::reset();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        CrashCapture::reset();
        Configure::write('Feedback.capture.payment', false);
        Configure::delete('Feedback.captureConnection');
        Configure::delete('Feedback.systemReportsPerHour');
        parent::tearDown();
    }

    public function testItIsFiledPrivateAndInNobodysName(): void
    {
        $request = (new ServerRequest(['url' => '/store/payment-return?payment_intent=pi_x']))
            ->withAttribute('identity', new Entity(['id' => '9c760000-0000-4000-8000-000000000001']));

        $id = SystemReport::file(Classifier::PAYMENT, 'subject-a', 'Title', 'Summary', new RuntimeException('boom'), $request);

        $this->assertNotNull($id);
        $row = $this->rows()[0];
        $this->assertSame(0, (int)$row['is_public']);
        $this->assertNull($row['user_id']);
        $this->assertSame('payment', $row['auto_class']);
        $this->assertSame('RuntimeException', $row['exception_class']);
        $this->assertSame('boom', $row['exception_message']);
    }

    public function testTheSameSubjectIsOneReport(): void
    {
        $first = SystemReport::file(Classifier::PAYMENT, 'subject-a', 'Title', 'Summary');
        $again = SystemReport::file(Classifier::PAYMENT, 'subject-a', 'Title', 'Summary');
        $other = SystemReport::file(Classifier::PAYMENT, 'subject-b', 'Title', 'Summary');

        $this->assertSame($first, $again);
        $this->assertNotSame($first, $other);
        $this->assertCount(2, $this->rows());
    }

    public function testOnlyTheSystemClassesAndOnlyWhenSwitchedOn(): void
    {
        $this->assertNull(SystemReport::file(Classifier::CRASH, 'subject-a', 'Title', 'Summary'));

        Configure::write('Feedback.capture.payment', false);
        $this->assertNull(SystemReport::file(Classifier::PAYMENT, 'subject-a', 'Title', 'Summary'));

        $this->assertSame([], $this->rows());
    }

    public function testNewReportsAreCappedPerHour(): void
    {
        Configure::write('Feedback.systemReportsPerHour', 2);

        SystemReport::file(Classifier::PAYMENT, 'subject-a', 'Title', 'Summary');
        SystemReport::file(Classifier::PAYMENT, 'subject-b', 'Title', 'Summary');
        $third = SystemReport::file(Classifier::PAYMENT, 'subject-c', 'Title', 'Summary');

        $this->assertNull($third);
        $this->assertCount(2, $this->rows());
    }

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        /** @var list<array<string, mixed>> */
        return ConnectionManager::get('test')->selectQuery('*', 'feedback_reports')
            ->where(['auto_class' => 'payment'])
            ->orderBy(['id' => 'ASC'])
            ->execute()->fetchAll('assoc');
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $ids = $conn->selectQuery('id', 'feedback_reports')->where(['auto_class' => 'payment'])
            ->execute()->fetchAll('num');
        if ($ids) {
            $conn->deleteQuery('feedback_report_occurrences')
                ->where(['report_id IN' => array_column($ids, 0)])->execute();
            $conn->deleteQuery('feedback_reports')->where(['auto_class' => 'payment'])->execute();
        }
    }
}
