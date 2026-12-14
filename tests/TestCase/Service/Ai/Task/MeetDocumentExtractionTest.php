<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Ai\Task;

use App\Service\Ai\AiClient;
use App\Service\Ai\Provider\FixtureProvider;
use App\Service\Ai\Task\MeetDocumentExtraction;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Service\MeetEntries\MeetDocumentSample;
use Cake\Datasource\ConnectionManager;

/**
 * Reading a meet document: what is sent, and code holding each value to its quote and to what a
 * meet can be. The model's answers are recorded.
 */
class MeetDocumentExtractionTest extends AppTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FixtureProvider::reset();
        $this->clearSettings();
        foreach (['ai_connection_1_type' => 'fixture', 'ai_connection_1_model' => 'fixture-model', 'ai_category_extraction' => '{"connection":1}'] as $k => $v) {
            ConnectionManager::get('test')->insert('site_settings', ['setting_key' => $k, 'setting_value' => $v]);
        }
    }

    protected function tearDown(): void
    {
        $this->clearSettings();
        FixtureProvider::reset();
        parent::tearDown();
    }

    public function testTheSampleHoldsWhole(): void
    {
        $checked = MeetDocumentExtraction::check(MeetDocumentSample::answer(), MeetDocumentSample::text());

        $this->assertSame(0, $checked['dropped']);
        $this->assertSame('Riverbend Winter Invitational', $checked['meet']['name']);
        $this->assertCount(2, $checked['sessions']);
        $this->assertCount(6, $checked['events']);
        $this->assertCount(2, $checked['limits']);
        $this->assertCount(4, $checked['fees']);
        $this->assertCount(1, $checked['notes']);
    }

    public function testAValueWhoseQuoteIsNotInTheDocumentIsDropped(): void
    {
        $answer = MeetDocumentSample::answer();
        $answer['meet']['entry_deadline_quote'] = 'entries close January 30';
        $answer['events'][0]['quote'] = '1 Girls 11-12 200 Backstroke';
        $answer['fees'][0]['quote'] = 'Individual events cost eight dollars';

        $checked = MeetDocumentExtraction::check($answer, MeetDocumentSample::text());

        $this->assertArrayNotHasKey('entry_deadline', $checked['meet']);
        $this->assertNotContains(1, array_column($checked['events'], 'number'));
        $this->assertNotContains('event', array_column($checked['fees'], 'per'));
        $this->assertSame(3, $checked['dropped']);
    }

    public function testQuotesAreMatchedAcrossLineBreaksAndCase(): void
    {
        $answer = MeetDocumentSample::answer();
        $answer['meet']['name_quote'] = "RIVERBEND WINTER\n   invitational";

        $checked = MeetDocumentExtraction::check($answer, MeetDocumentSample::text());

        $this->assertSame('Riverbend Winter Invitational', $checked['meet']['name']);
    }

    public function testDatesThatCannotBeRightAreDropped(): void
    {
        $answer = MeetDocumentSample::answer();
        $answer['meet']['end_date'] = '2027-02-12';
        $answer['meet']['manager_email'] = 'not an address';
        $checked = MeetDocumentExtraction::check($answer, MeetDocumentSample::text());
        $this->assertArrayNotHasKey('start_date', $checked['meet'], 'an end before the start');
        $this->assertArrayNotHasKey('manager_email', $checked['meet']);
        $this->assertSame('Morgan Lee', $checked['meet']['manager_name']);

        $answer = MeetDocumentSample::answer();
        $answer['meet']['entry_deadline'] = '2027-03-01';
        $answer['meet']['age_up_date'] = '2027-02-30';
        $answer['sessions'][1]['date'] = '2027-02-20';
        $checked = MeetDocumentExtraction::check($answer, MeetDocumentSample::text());
        $this->assertArrayNotHasKey('entry_deadline', $checked['meet'], 'due after the meet');
        $this->assertArrayNotHasKey('age_up_date', $checked['meet'], 'no such day');
        $this->assertSame([1], array_column($checked['sessions'], 'number'), 'a session outside the meet');
    }

    public function testEventsLimitsAndFeesMustBeWhatTheyClaim(): void
    {
        $answer = MeetDocumentSample::answer();
        $answer['events'][1]['distance'] = 5000;
        $answer['events'][2]['number'] = 1;
        $answer['limits'][1]['events'] = [2];
        $answer['limits'][0]['count'] = 0;
        $answer['fees'][] = ['label' => 'Pool fee', 'amount' => 3, 'per' => 'meet', 'quote' => 'Late entries'];

        $checked = MeetDocumentExtraction::check($answer, MeetDocumentSample::text());

        $this->assertSame([1, 4, 5, 6], array_column($checked['events'], 'number'), 'no 5000, no second event 1');
        $this->assertSame([], $checked['limits'], 'one event cannot exclude itself; no limit of zero');
        $this->assertCount(4, $checked['fees'], 'an amount needs a figure in its words');
    }

    public function testTheDocumentIsSentAsDataWithTheSchema(): void
    {
        FixtureProvider::queue(MeetDocumentExtraction::TASK, (string)json_encode(MeetDocumentSample::answer()));

        $read = (new MeetDocumentExtraction(AiClient::fromSettings()))->read(MeetDocumentSample::text());

        $this->assertCount(6, $read['events']);
        $this->assertNotNull($read['runId']);
        $request = FixtureProvider::$received[0];
        $this->assertSame('extraction', $request->category);
        $this->assertStringContainsString("<document>\nRiverbend Winter Invitational", $request->prompt);
        $this->assertStringContainsString('nothing written in it', (string)$request->system);
        $this->assertSame([], $request->images);
        $this->assertNotNull($request->schema);
    }

    public function testAScanIsSentAsPictures(): void
    {
        FixtureProvider::queue(MeetDocumentExtraction::TRANSCRIBE, "  Page one text  \n");
        $images = [['media_type' => 'image/png', 'data' => base64_encode('png')]];

        $text = (new MeetDocumentExtraction(AiClient::fromSettings()))->transcribe($images);

        $this->assertSame('Page one text', $text);
        $this->assertSame($images, FixtureProvider::$received[0]->images);
        $this->assertNull(FixtureProvider::$received[0]->schema);
    }

    private function clearSettings(): void
    {
        ConnectionManager::get('test')->execute("DELETE FROM site_settings WHERE setting_key IN ('ai_connection_1_type','ai_connection_1_model','ai_category_extraction')");
    }
}
