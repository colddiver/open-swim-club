<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Cms;

use App\Service\Cms\SiteTokens;
use App\Test\TestCase\AppTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Wording put into markup: as formatting in the text, as characters in an attribute, as somewhere to
 * go in a link.
 */
class SiteTokensExpandTest extends AppTestCase
{
    /**
     * @return array<string, array{0: string, 1: array<string, string>, 2: string}>
     */
    public static function wording(): array
    {
        return [
            'plain' => ['<p>{{a}}</p>', ['a' => "Swimmers' club & friends"], "<p>Swimmers' club & friends</p>"],
            'formatted' => ['<p>{{a}}</p>', ['a' => 'A <strong>big</strong> day'], '<p>A <strong>big</strong> day</p>'],
            'naming another' => ['<p>{{a}}</p>', ['a' => '© {{y}} {{n}}', 'y' => '2026', 'n' => 'Club'], '<p>© 2026 Club</p>'],
            'unknown' => ['<p class="{{z}}">{{z}}</p>', [], '<p class="{{z}}">{{z}}</p>'],
            'a loop ends' => ['{{a}}', ['a' => 'x{{a}}'], 'xx{{a}}'],
            'an address' => ['<a href="{{u}}">x</a>', ['u' => '/a?b=1&c=2'], '<a href="/a?b=1&amp;c=2">x</a>'],
            'an address, already encoded' => ['<a href="{{u}}">x</a>', ['u' => '/a?b=1&amp;c=2'], '<a href="/a?b=1&amp;c=2">x</a>'],
            'part of an address' => ['<a href="https://{{u}}/x">x</a>', ['u' => 'example.test'], '<a href="https://example.test/x">x</a>'],
            'a picture in a style' => [
                '<div style="background:url(\'{{i}}\')">', ['i' => '/media/img/a b.png'],
                '<div style="background:url(&apos;/media/img/a b.png&apos;)">',
            ],
            'a link in the wording' => [
                '{{a}}', ['a' => '<a href="{{u}}">Go</a>', 'u' => 'https://example.test/'],
                '<a href="https://example.test/">Go</a>',
            ],
            'a script in two halves' => ['<a href="{{a}}{{b}}">x</a>', ['a' => 'java', 'b' => 'script:alert(1)'], '<a href="#">x</a>'],
            'a script, spelt out' => ['<a href="{{a}}">x</a>', ['a' => " java\tscript&#58;alert(1)"], '<a href="#">x</a>'],
            'a script named by another' => ['<a href="{{a}}">x</a>', ['a' => '{{b}}', 'b' => 'javascript:alert(1)'], '<a href="#">x</a>'],
            'a handler' => ['<b onclick="{{a}}">x</b>', ['a' => 'alert(1)'], '<b onclick="{{a}}">x</b>'],
            'outside quotes' => ['<b {{a}}>x</b>', ['a' => 'onclick=alert(1)'], '<b >x</b>'],
            'quotes in an attribute' => ['<i title="{{a}}">', ['a' => '" onclick="x'], '<i title="&quot; onclick=&quot;x">'],
            'the same, in single quotes' => ["<i title='{{a}}'>", ['a' => "' onclick='x"], '<i title="&apos; onclick=&apos;x">'],
        ];
    }

    /** @param array<string, string> $map */
    #[DataProvider('wording')]
    public function testWordingIsPutInAsItsPlaceCallsFor(string $html, array $map, string $expected): void
    {
        $this->assertSame($expected, SiteTokens::expand($html, $map));
    }

    /** A menu is rendered by the site, so it goes in whole, and no wording can take its name. */
    public function testAMenuIsPutInAsItIs(): void
    {
        $menu = '<nav data-x="1"><a href="/a">A</a></nav>';

        $this->assertSame($menu, SiteTokens::expand('{{menu.footer}}', ['menu.footer' => 'mine'], ['menu.footer' => $menu]));
    }
}
