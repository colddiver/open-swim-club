<?php
declare(strict_types=1);

namespace App\Test\TestCase\View;

use App\Lib\RecurrenceLabel;
use App\Test\TestCase\AppTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * What several screens do is written in one place. Copies drift: of twelve versions of the function
 * that makes text safe for innerHTML, some left out a quote, and of three card forms one could not
 * finish a purchase that came to nothing.
 */
class WrittenOnceTest extends AppTestCase
{
    /** webroot/js/osc-html.js has it, and every layout loads it. */
    public function testNoTemplateEscapesInItsOwnWay(): void
    {
        $this->assertSame([], $this->templatesWith('/function\s+(esc|escHtml|escapeHtml)\s*\(/'));
    }

    /** templates/element/stripe_form.php and webroot/js/osc-stripe-pay.js are the card form. */
    public function testThereIsOneCardForm(): void
    {
        $this->assertSame([], $this->templatesWith('/confirmPayment\s*\(/'));
        $this->assertSame(['element/stripe_form.php'], $this->templatesWith('/js\.stripe\.com/'));
    }

    /** A string goes into a script as JSON: `addslashes()` lets a line break and "</script>" through. */
    public function testNoTemplateQuotesAStringByHand(): void
    {
        $this->assertSame([], $this->templatesWith('/(?<!`)\baddslashes\s*\(/'));
    }

    /** French puts a space before a colon, so a title and a name are joined by the catalogue. */
    public function testNoTitleIsJoinedInCode(): void
    {
        $this->assertSame([], $this->templatesWith("/assign\('title', *__\([^)]*\) *\. *': '/"));
    }

    /**
     * @param array<string, mixed> $event
     */
    #[TestWith([['recurrence_mode' => 'standard', 'std_frequency' => 'weekly', 'std_interval' => 2, 'std_days' => ['1', '3']],
        'Every 2 week(s) on Monday, Wednesday'])]
    #[TestWith([['recurrence_mode' => 'practice', 'prac_occurrence' => 'last', 'prac_day' => 5],
        'On the last Friday practice of every month'])]
    #[TestWith([['recurrence_type' => 'nth_weekday_of_month'], 'On the Nth [weekday] of each month'])]
    #[TestWith([[], '—'])]
    public function testHowOftenAnEventComesRound(array $event, string $said): void
    {
        $this->assertSame($said, RecurrenceLabel::of($event));
    }

    /**
     * @return list<string>
     */
    private function templatesWith(string $pattern): array
    {
        $found = [];
        $root = ROOT . DS . 'templates' . DS;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
            if ($file->isFile() && preg_match($pattern, (string)file_get_contents($file->getPathname()))) {
                $found[] = substr($file->getPathname(), strlen($root));
            }
        }
        sort($found);

        return $found;
    }
}
