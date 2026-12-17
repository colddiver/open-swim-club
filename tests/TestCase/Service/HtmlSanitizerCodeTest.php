<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\HtmlSanitizer;
use App\Test\TestCase\AppTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What an executive can write in a code editor: the site's own kind of markup, and nothing that runs.
 */
class HtmlSanitizerCodeTest extends AppTestCase
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function kept(): array
    {
        return [
            'a link with its wording' => ['<a class="btn btn-primary" href="{{club.url}}" target="_blank">{{club.label}}</a>'],
            'a picture' => ['<img src="{{img.Big Pool}}" alt="{{site.logo_alt}}" class="site-logo" onerror="this.style.display=\'none\'">'],
            'an address with a question' => ['<p>write to a@example.test, 2+2=4</p><a href="/a?b=1">x</a>'],
            'a carousel' => [
                '<div id="c1" class="carousel slide" data-bs-ride="carousel" data-bs-interval="5000">'
                . '<button type="button" data-bs-target="#c1" data-bs-slide-to="0" class="active" aria-current="true" aria-label="1"></button>'
                . '<div class="carousel-inner" style="min-height:200px"><i class="bi bi-star" aria-hidden="true"></i></div></div>',
            ],
            'a map' => ['<iframe src="https://maps.example.test/embed?x=1" width="600" height="400" loading="lazy"></iframe>'],
            'the menu' => ['<div class="container">{{menu.footer}}<hr></div>'],
        ];
    }

    #[DataProvider('kept')]
    public function testTheSitesOwnMarkupSurvives(string $html): void
    {
        $clean = HtmlSanitizer::cleanCode($html);

        $this->assertTrue(HtmlSanitizer::sameMeaning($html, $clean), $clean);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function removed(): array
    {
        return [
            'a script' => ['<script>alert(1)</script>'],
            'a handler' => ['<b onmouseover="alert(1)">x</b>'],
            'a longer version of the known handler' => ['<img src="/a" onerror="this.style.display=\'none\';alert(1)">'],
            'a script address' => ['<a href="javascript:alert(1)">x</a>'],
            'a script address with a placeholder in it' => ['<a href="java{{x}}script:alert(1)">x</a>'],
            'a page in a frame' => ['<iframe srcdoc="&lt;script&gt;alert(1)&lt;/script&gt;"></iframe>'],
            'a script in a frame' => ['<iframe src="javascript:alert(1)"></iframe>'],
            'a form' => ['<form action="https://example.test"><input name="alert(1)"></form>'],
            'a drawing' => ['<svg><animate onbegin="alert(1)"/></svg>'],
            'a tooltip with markup' => ['<b data-bs-html="true" data-bs-title="alert(1)">x</b>'],
            'a placeholder with markup' => ['{{a<img src=x onerror=alert(1)>}}'],
        ];
    }

    #[DataProvider('removed')]
    public function testWhatRunsDoesNot(string $html): void
    {
        $clean = HtmlSanitizer::cleanCode('<p>Before</p>' . $html);

        $this->assertStringContainsString('<p>Before</p>', $clean);
        $this->assertStringNotContainsString('alert(1)', $clean);
        $this->assertFalse(HtmlSanitizer::sameMeaning('<p>Before</p>' . $html, $clean), 'and the person is told');
    }

    /** A policy or a page may have the club's address as wording too. */
    public function testARichTextLinkKeepsItsPlaceholder(): void
    {
        $this->assertSame(
            '<p><a href="{{site.url}}">{{site.name}}</a></p>',
            HtmlSanitizer::clean('<p><a href="{{site.url}}">{{site.name}}</a></p>'),
        );
    }
}
