<?php
declare(strict_types=1);

namespace App\Test\TestCase\View;

use App\Test\TestCase\AppTestCase;
use App\View\AppView;
use Feedback\Inspector\LongListInspector;

/**
 * The searchable picker every long admin list goes to (FB-0045, FB-0048).
 *
 * However many entries it is given, it renders no `<select>` or `<datalist>` for the Feedback
 * plugin to count: the entries travel as data for the script, and the form submits one hidden field.
 */
class UserAutocompleteElementTest extends AppTestCase
{
    public function testAListOfAnyLengthIsNoDropdown(): void
    {
        $items = [];
        for ($i = 0; $i < 500; $i++) {
            $items['k' . $i] = 'Entry ' . $i;
        }
        $view = new AppView();
        $html = $view->element('user_autocomplete', ['name' => 'thing_id', 'users' => $items, 'selId' => 'k7'])
            . $view->element('user_autocomplete_script', ['users' => $items]);

        $this->assertSame([], LongListInspector::lists($html));
        $this->assertStringContainsString('name="thing_id" class="user-ac-hidden"', $html);
        $this->assertStringContainsString('value="Entry 7"', $html);
        $this->assertStringContainsString('"id":"k499","name":"Entry 499"', $html);
        // Spaced by default, with no id of its own unless asked.
        $this->assertStringContainsString('<div class="mb-3 user-ac position-relative">', $html);
        $this->assertStringNotContainsString('user-ac-input" autocomplete="off" id=', $html);
    }

    public function testAnIdForAnOutsideLabelAndTheCallersSpacing(): void
    {
        $html = (new AppView())->element('user_autocomplete', [
            'name' => 'settings[timezone]', 'users' => ['UTC' => 'UTC'], 'selId' => 'UTC',
            'id' => 'setting-timezone', 'class' => '', 'required' => true,
        ]);

        $this->assertStringContainsString('<div class="user-ac position-relative">', $html);
        $this->assertStringContainsString('autocomplete="off" id="setting-timezone"', $html);
        $this->assertStringContainsString('name="settings[timezone]" class="user-ac-hidden"', $html);
        $this->assertStringContainsString('value="UTC" data-required="1"', $html);
    }
}
