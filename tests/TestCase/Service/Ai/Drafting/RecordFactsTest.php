<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Ai\Drafting;

use App\Service\Ai\Drafting\RecordFacts;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;

/**
 * What a drafted meet announcement or product description is told about its record
 * (Docs/ai-assistance.md, section 8): the record's own public fields, and nothing else.
 */
class RecordFactsTest extends AppTestCase
{
    private const MEET = 96301;
    private const PRODUCT = 96302;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testAMeetGivesItsDatesSessionsAndFeesButNoPersonAndNoClubMoney(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('meets', [
            'id' => self::MEET, 'is_externally_hosted' => 0, 'has_club_registration' => 1, 'is_published' => 1,
            'age_rule' => 'age_on_dec31',
            'start_datetime' => '2027-01-16 08:00:00', 'end_datetime' => '2027-01-17 17:00:00',
            'registration_deadline' => '2027-01-05 23:59:00',
            'manager_name' => 'Pat Example', 'manager_email' => 'pat@example.invalid',
            'club_charge_percent' => 5, 'per_meet_sanction_fee' => 120,
        ]);
        $c->insert('content_translations', ['locale' => 'en', 'model' => 'Meets', 'foreign_key' => self::MEET, 'field' => 'name', 'content' => 'Winter Invitational']);
        $c->insert('meet_sessions', [
            'id' => self::MEET, 'meet_id' => self::MEET, 'date' => '2027-01-16', 'swim_course_id' => 1,
            'warm_up_start_time' => '07:00:00', 'start_time' => '08:00:00', 'end_time' => '12:00:00',
            'place_hourly_cost' => 90,
        ]);
        $c->insert('meet_fees', ['meet_id' => self::MEET, 'fee_type' => 'base', 'amount' => 25]);

        $facts = (new RecordFacts())->meet(self::MEET);

        $this->assertSame('Winter Invitational', $facts['name']);
        $this->assertTrue($facts['hosted_by_the_club']);
        $this->assertSame('2027-01-16 08:00', $facts['starts'], 'a wall-clock time goes out as stored');
        $this->assertSame('2027-01-05 23:59', $facts['registration_deadline']);
        $this->assertSame([['date' => '2027-01-16', 'warm_up' => '07:00', 'starts' => '08:00', 'ends' => '12:00']], $facts['sessions']);
        $this->assertSame([['kind' => 'base', 'amount' => '25.00']], $facts['fees']);
        $sent = (string)json_encode($facts);
        foreach (['Pat Example', 'pat@example.invalid', 'club_charge', 'sanction', 'hourly', '90'] as $never) {
            $this->assertStringNotContainsString($never, $sent);
        }
    }

    public function testAProductGivesItsNameSizesAndColours(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('store_products', ['id' => self::PRODUCT, 'base_price' => 45]);
        $c->insert('content_translations', ['locale' => 'en', 'model' => 'StoreProducts', 'foreign_key' => self::PRODUCT, 'field' => 'name', 'content' => 'Team cap']);
        foreach ([['S', 'Navy'], ['M', 'Navy'], ['M', 'White']] as $i => [$size, $colour]) {
            $c->insert('store_product_variants', ['id' => self::PRODUCT + $i * 1000, 'store_product_id' => self::PRODUCT, 'size' => $size]);
            $c->insert('content_translations', ['locale' => 'en', 'model' => 'StoreProductVariants', 'foreign_key' => self::PRODUCT + $i * 1000, 'field' => 'color', 'content' => $colour]);
        }

        $facts = (new RecordFacts())->product(self::PRODUCT);

        $this->assertSame(['name' => 'Team cap', 'sizes' => ['S', 'M'], 'colours' => ['Navy', 'White']], $facts);
    }

    public function testAMissingRecordGivesNothing(): void
    {
        $this->assertSame([], (new RecordFacts())->meet(self::MEET));
        $this->assertSame([], (new RecordFacts())->product(self::PRODUCT));
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $variants = [self::PRODUCT, self::PRODUCT + 1000, self::PRODUCT + 2000];
        $c->deleteQuery('meet_fees')->where(['meet_id' => self::MEET])->execute();
        $c->deleteQuery('meet_sessions')->where(['meet_id' => self::MEET])->execute();
        $c->deleteQuery('meets')->where(['id' => self::MEET])->execute();
        $c->deleteQuery('store_product_variants')->where(['id IN' => $variants])->execute();
        $c->deleteQuery('store_products')->where(['id' => self::PRODUCT])->execute();
        $c->deleteQuery('content_translations')->where(['OR' => [
            ['model' => 'Meets', 'foreign_key' => self::MEET],
            ['model' => 'StoreProducts', 'foreign_key' => self::PRODUCT],
            ['model' => 'StoreProductVariants', 'foreign_key IN' => $variants],
        ]])->execute();
    }
}
