<?php
declare(strict_types=1);

namespace App\Test\TestCase\View\Helper;

use App\Test\TestCase\AppTestCase;
use App\View\AppView;

/**
 * What the app adds to CakePHP's form controls.
 */
class FormHelperTest extends AppTestCase
{
    public function testAHelpTextIsShownUnderItsField(): void
    {
        $form = (new AppView())->Form;

        $html = $form->control('code', ['help' => 'The club’s <code>']);

        $this->assertStringContainsString(
            '<div class="form-text" id="code-help">The club’s &lt;code&gt;</div></div>',
            $html,
        );
        $this->assertStringContainsString('aria-describedby="code-help"', $html);
        $this->assertStringNotContainsString(' help="', $html);
        $this->assertStringNotContainsString('form-text', $form->control('other'));
    }
}
