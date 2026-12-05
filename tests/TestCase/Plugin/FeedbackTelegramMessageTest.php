<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\ORM\Entity;
use Feedback\Service\TelegramNotifier;

/**
 * What a report looks like when it arrives in the chat.
 *
 * The message is the whole product here — one screenful on somebody's phone, shared with a bot
 * that is expected to act on it without asking anybody anything. So it is pinned rather than
 * described: the application names itself first, an automatic report says which kind of failure it
 * was, and nothing that goes out can exceed what Telegram will accept.
 */
class FeedbackTelegramMessageTest extends AppTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('Feedback.appName', 'openswimclub');
        Configure::write('Feedback.telegram', [
            'enabled' => true,
            'botToken' => '123:abc',
            'chatId' => '-1001',
            'threadId' => null,
            'baseUrl' => 'https://club.example/',
        ]);
    }

    protected function tearDown(): void
    {
        Configure::delete('Feedback.appName');
        Configure::delete('Feedback.telegram');
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function report(array $fields = []): Entity
    {
        return new Entity($fields + [
            'id' => 412,
            'reference' => 'FB-0412',
            'kind' => 'bug',
            'auto_class' => null,
            'status' => 'new',
            'title' => 'Something is broken',
            'summary' => 'The registration button does nothing after I select a swim group.',
            'page_url' => '/register/meet/42',
            'page_title' => 'Spring Invitational — Register',
            'occurrence_count' => 1,
            'affected_users' => 1,
        ]);
    }

    public function testTheApplicationNamesItselfBeforeAnythingElse(): void
    {
        $message = TelegramNotifier::message($this->report());

        $this->assertStringStartsWith(
            '[openswimclub] FB-0412 · bug · new',
            $message,
            'one shared chat carries every application, so the first four characters say which',
        );
        $this->assertStringContainsString("\nSomething is broken", $message);
        $this->assertStringEndsWith("\n\n#openswimclub", $message, 'the hashtag is what makes the chat filterable');
    }

    /**
     * `bug` is true of every automatic report and so says nothing; `crash` says what happened.
     */
    public function testAnAutomaticReportLeadsWithWhatFailed(): void
    {
        $message = TelegramNotifier::message($this->report([
            'auto_class' => 'crash',
            'exception_message' => 'Unknown column "nope" in field list',
        ]));

        $this->assertStringStartsWith('[openswimclub] FB-0412 · crash · new', $message);
        $this->assertStringContainsString(
            'Unknown column "nope" in field list',
            $message,
            'for a crash the summary is boilerplate the capture wrote; the exception is the news',
        );
    }

    public function testOnePersonOnceSaysNothingAboutCounts(): void
    {
        $this->assertStringNotContainsString('Seen ', TelegramNotifier::message($this->report()));
    }

    public function testSomethingManyPeopleHitSaysSo(): void
    {
        $message = TelegramNotifier::message($this->report([
            'occurrence_count' => 3,
            'affected_users' => 2,
        ]));

        $this->assertStringContainsString('Seen 3 time(s) by 2 person/people.', $message);
    }

    /**
     * The URL is where they were; the title is only what their browser said the page was called,
     * so the message says so rather than letting it read as a fact about the application.
     */
    public function testWhereItHappened(): void
    {
        $this->assertStringContainsString(
            'Where: /register/meet/42 — "Spring Invitational — Register" (page title, reporter-supplied)',
            TelegramNotifier::message($this->report()),
        );
    }

    public function testAReportWithNoPageSaysNothingAboutOne(): void
    {
        $message = TelegramNotifier::message($this->report([
            'kind' => 'feature',
            'page_url' => null,
            'page_title' => null,
        ]));

        $this->assertStringNotContainsString('Where:', $message);
    }

    public function testTheLinkGoesToTriage(): void
    {
        $this->assertStringContainsString(
            'https://club.example/feedback/triage/view/412',
            TelegramNotifier::message($this->report()),
            'one trailing slash in the configured base URL must not become two in the link',
        );
    }

    /**
     * Everything a brief holds that a notification has no business carrying is offered, not sent.
     */
    public function testTheFullBriefIsOfferedWhenThereIsMore(): void
    {
        $plain = TelegramNotifier::message($this->report());
        $this->assertStringNotContainsString('format=md', $plain);

        $detailed = TelegramNotifier::message($this->report([
            'steps' => "1. open the page\n2. press Register",
        ]));
        $this->assertStringContainsString(
            'Full brief: https://club.example/feedback/triage/view/412?format=md',
            $detailed,
        );
    }

    /**
     * Telegram refuses a message over 4096 characters outright, and a reporter can paste a
     * novel — so the body is cut to fit rather than the send failing.
     */
    public function testALongReportIsTrimmedToSomethingTelegramWillAccept(): void
    {
        $message = TelegramNotifier::message($this->report([
            'summary' => str_repeat('a very long sentence about the thing that broke. ', 400),
        ]));

        $this->assertLessThanOrEqual(TelegramNotifier::MAX_MESSAGE, mb_strlen($message));
        $this->assertStringContainsString('…', $message, 'a cut is shown as one');
        $this->assertStringContainsString(
            'https://club.example/feedback/triage/view/412',
            $message,
            'the link survives the trim — it is the part that leads anywhere',
        );
    }

    /**
     * A name Telegram would not treat as one tag is reduced to one that it will, rather than
     * tagging the first word and leaving the rest as prose.
     */
    public function testTheHashtagIsSomethingTelegramCanSearch(): void
    {
        Configure::write('Feedback.appName', 'mss tracker');

        $this->assertStringEndsWith("\n\n#msstracker", TelegramNotifier::message($this->report()));
    }

    public function testNothingIsSentWithoutSomewhereToSendIt(): void
    {
        $this->assertTrue(TelegramNotifier::enabled());

        Configure::write('Feedback.telegram.chatId', '');
        $this->assertFalse(TelegramNotifier::enabled(), 'half a deployment sends nothing');

        Configure::write('Feedback.telegram.chatId', '-1001');
        Configure::write('Feedback.appName', null);
        $this->assertFalse(
            TelegramNotifier::enabled(),
            'a message that cannot say which application it came from is worse than no message',
        );
    }

    public function testTheFeatureIsOffUntilAHostSaysOtherwise(): void
    {
        Configure::write('Feedback.telegram', null);

        $this->assertFalse(TelegramNotifier::enabled());
    }
}
