<?php
declare(strict_types=1);

namespace App\Test\TestCase\Lib;

use App\Lib\ClockTime;
use App\Test\TestCase\AppTestCase;
use Cake\I18n\I18n;

class ClockTimeTest extends AppTestCase
{
    protected function tearDown(): void
    {
        I18n::setLocale('en');
        parent::tearDown();
    }

    /** Old heat sheets say it in the language of whoever made them. */
    public function testATimeIsSaidInTheReadersLanguageHoweverItWasKept(): void
    {
        I18n::setLocale('fr');

        $this->assertSame('13:05', ClockTime::say('13:05'));
        $this->assertSame('13:05', ClockTime::say('1:05 PM'));
        $this->assertSame('13:05', ClockTime::say("1:05\u{202F}PM"));
        $this->assertSame('13 h 05', ClockTime::say('13 h 05'));
        $this->assertSame('', ClockTime::say(null));
    }

    public function testTheMinutesOfADay(): void
    {
        $this->assertSame('09:05', ClockTime::fromSeconds(9 * 3600 + 5 * 60 + 59));
        $this->assertSame('00:10', ClockTime::fromSeconds(24 * 3600 + 600));
    }
}
