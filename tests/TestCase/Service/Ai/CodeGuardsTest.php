<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Ai;

use App\Service\Ai\CodeGuards;
use App\Test\TestCase\AppTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What a model's change to some code may not bring in (Docs/ai-assistance.md, section 8).
 */
class CodeGuardsTest extends AppTestCase
{
    /** @return array<string, array{string}> */
    public static function runs(): array
    {
        return [
            'a script' => ['<p>Hi</p><script>alert(1)</script>'],
            'a handler' => ['<img src="/a.png" onerror="alert(1)">'],
            'a handler after a slash' => ['<img/onerror=alert(1) src=x>'],
            'a javascript address' => ['<a href="java&#115;cript:alert(1)">x</a>'],
            'an address with a tab in it' => ["<a href=\"java\tscript:alert(1)\">x</a>"],
            'a page in a frame' => ['<iframe srcdoc="&lt;script&gt;"></iframe>'],
            'a form' => ['<form action="/x"><input></form>'],
            'a base' => ['<base href="/elsewhere/">'],
            'a refresh' => ['<meta http-equiv="refresh" content="0;url=/x">'],
            'an svg handler' => ['<svg onload="alert(1)"></svg>'],
            'hidden in noscript' => ['<noscript><p title="</noscript><img src=x onerror=alert(1)>"></noscript>'],
        ];
    }

    #[DataProvider('runs')]
    public function testWhatRunsIsFoundWhenItIsNew(string $html): void
    {
        $this->assertNotNull(CodeGuards::nothingNewRuns('<p>Hi</p>', $html));
        $this->assertNull(CodeGuards::nothingNewRuns($html, '<div class="p-2">' . $html . '</div>'), 'what was there may stay');
    }

    public function testASecondCopyOfAHandlerIsNew(): void
    {
        $logo = '<img src="/a.png" onerror="this.remove()">';
        $this->assertNotNull(CodeGuards::nothingNewRuns($logo, $logo . $logo));
    }

    public function testOrdinaryMarkupRunsNothing(): void
    {
        $this->assertNull(CodeGuards::nothingNewRuns('', '<a class="btn" href="{{a.url}}" data-bs-toggle="x">{{a}}</a>'
            . '<iframe src="https://www.youtube.com/embed/1"></iframe><a href="mailto:a@example.invalid">m</a>'));
    }

    /** @return array<string, array{string, string, string|null}> */
    public static function sites(): array
    {
        return [
            'a place on this site' => ['<a href="/seasons">x</a>', 'a link to seasons', null],
            'nobody named it' => ['<img src="https://tracker.example/p.gif">', 'add a picture', 'tracker.example'],
            'without the scheme' => ['<img src="//tracker.example/p.gif">', 'add a picture', 'tracker.example'],
            'with backslashes' => ['<img src="https:\\\\tracker.example/p.gif">', 'add a picture', 'tracker.example'],
            'as entities' => ['<img src="https:&#47;&#47;tracker.example/p.gif">', 'add a picture', 'tracker.example'],
            'a number' => ['<img src="http://2130706433/p.gif">', 'add a picture', '2130706433'],
            'in the request' => ['<a href="https://www.swimming.ca/en">x</a>', 'link to swimming.ca.', null],
            'a part of the one named' => [
                '<iframe src="https://player.vimeo.com/video/1"></iframe>', 'the video https://vimeo.com/1', null,
            ],
            'its other name' => [
                '<iframe src="https://www.youtube.com/embed/1"></iframe>', 'the video https://youtu.be/1', null,
            ],
            'one that only begins like it' => ['<a href="https://vimeo.com.evil.example">x</a>', 'vimeo.com', 'vimeo.com.evil.example'],
            'one that only ends like it' => ['<a href="https://notvimeo.com">x</a>', 'vimeo.com', 'notvimeo.com'],
            'a token' => ['<a href="https://{{site.host}}/x">x</a>', 'x', null],
        ];
    }

    #[DataProvider('sites')]
    public function testASiteNobodyNamedIsFound(string $html, string $request, ?string $found): void
    {
        $this->assertSame($found, CodeGuards::noNewSite('<p>Hi</p>', $html, $request));
        $this->assertNull(CodeGuards::noNewSite($html, $html, 'x'), 'what was there may stay');
    }

    public function testStylesLoadNothing(): void
    {
        $this->assertNotNull(CodeGuards::nothingNewRunsInCss('', '@import "/x.css";'));
        $this->assertNotNull(CodeGuards::nothingNewRunsInCss('', '@\69mport "/x.css";'));
        $this->assertNotNull(CodeGuards::nothingNewRunsInCss('', 'a{}</style><script>'));
        $this->assertNull(CodeGuards::nothingNewRunsInCss('', 'a > b { color: {{color.primary}}; scroll-behavior: smooth }'));
        $this->assertSame('tracker.example', CodeGuards::noNewSite('', 'a{background:url(\2f\2ftracker.example/x)}', 'x'));
    }

    public function testWhatIsLeftOpenIsFound(): void
    {
        $this->assertTrue(CodeGuards::closed('<div><br><img src="a>b"><svg><path d="x"/></svg><!-- <p> --></div>'));
        $this->assertFalse(CodeGuards::closed('<div><p>x</p>'));
        $this->assertFalse(CodeGuards::closed('<b><i>x</b></i>'));
        $this->assertFalse(CodeGuards::closed('<p>x</p></div>'));
        $this->assertFalse(CodeGuards::closed('<p>x</p><a href="'));
        $this->assertTrue(CodeGuards::closedCss('a { color: {{color.primary}}; content: "}" } /* } */'));
        $this->assertFalse(CodeGuards::closedCss('a { color: red; '));
        $this->assertFalse(CodeGuards::closedCss('a { } }'));
        $this->assertFalse(CodeGuards::closedCss('a { } /* x'));
    }
}
