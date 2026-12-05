<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Test\TestCase\AppTestCase;
use App\View\AppView;
use Cake\I18n\I18n;
use Feedback\Model\Entity\FeedbackReport;
use Feedback\Model\Entity\FeedbackReportEvent;
use Feedback\Service\ScreenshotStore;
use RuntimeException;

/**
 * What the Feedback plugin shows a reader is in their language, and a screenshot cannot take the
 * request down (plugin audit F-M1, F-M3, F-M4).
 */
class FeedbackReaderWordsTest extends AppTestCase
{
    protected function tearDown(): void
    {
        I18n::setLocale('en');
        parent::tearDown();
    }

    public function testAnImageThatWouldExhaustMemoryIsRefusedBeforeItIsDecoded(): void
    {
        // A real 1x1 PNG whose header then claims 15,000 x 15,000: 74 bytes that would ask GD for
        // about 900 MB, a fatal error rather than an exception.
        $image = imagecreatetruecolor(1, 1);
        ob_start();
        imagepng($image);
        $png = (string)ob_get_clean();
        $ihdr = pack('N', 15000) . pack('N', 15000) . substr($png, 24, 5);
        $png = substr($png, 0, 16) . $ihdr . pack('N', crc32('IHDR' . $ihdr)) . substr($png, 33);

        // The message pins it to the ceiling: past it, the decode would fail on its own anyway (the
        // pixels are not there), but only after the allocation that kills a normal request.
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('too large');
        ScreenshotStore::put($png, 'paste');
    }

    public function testAReportsHistoryReadsInTheReadersLanguage(): void
    {
        I18n::setLocale('fr');
        $view = new AppView();

        $status = new FeedbackReportEvent(['event_type' => 'status', 'to_value' => 'in_progress']);
        $this->assertSame('État changé à En cours', $view->element('Feedback.event_text', ['event' => $status]));

        $listed = new FeedbackReportEvent(['event_type' => 'publish', 'to_value' => 'listed']);
        $this->assertSame('Affiché au tableau public', $view->element('Feedback.event_text', ['event' => $listed]));
    }

    public function testTheBoardDoesNotPublishATriageHeadline(): void
    {
        I18n::setLocale('fr');
        $view = new AppView();

        $auto = new FeedbackReport([
            'source' => 'auto', 'auto_class' => 'crash', 'page_route' => 'Meets::view',
            'title' => 'RuntimeException in Meets::view',
        ]);
        $this->assertSame('Une erreur sur Meets::view', $view->element('Feedback.board_title', ['report' => $auto]));

        $retitled = new FeedbackReport(['source' => 'auto', 'auto_class' => 'crash', 'public_title' => 'Results page']);
        $this->assertSame('Results page', $view->element('Feedback.board_title', ['report' => $retitled]));

        $person = new FeedbackReport(['source' => 'user', 'title' => 'The <b>results</b> page']);
        $this->assertSame('The &lt;b&gt;results&lt;/b&gt; page', $view->element('Feedback.board_title', ['report' => $person]));
    }
}
