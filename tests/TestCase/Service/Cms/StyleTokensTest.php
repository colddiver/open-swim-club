<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Cms;

use App\Service\Cms\StyleTokens;
use App\Test\TestCase\AppTestCase;

/**
 * Placeholders in the deployed stylesheet, and the image a club has not uploaded.
 *
 * `url({{img.banner}})` with no banner went out as written and the browser fetched
 * /css/{{img.banner}} on every page: a 404, routed to a `Css` controller, logged each time.
 */
class StyleTokensTest extends AppTestCase
{
    public function testValuesAndImagesAreFilledIn(): void
    {
        $css = ":root { --club-primary: {{color.primary}}; }\n.site-banner { background-image: url({{img.banner}}); }";

        $this->assertSame(
            ":root { --club-primary: #004b87; }\n.site-banner { background-image: url(/media/banner.jpg); }",
            StyleTokens::expand($css, ['color.primary' => '#004b87', 'img.banner' => '/media/banner.jpg']),
        );
    }

    public function testAnImageThatWasNeverUploadedFetchesNothing(): void
    {
        $this->assertSame(
            '.site-banner { background-image: none; } .x { background: none; }',
            StyleTokens::expand(
                '.site-banner { background-image: url({{img.banner}}); } .x { background: url( "{{ img.banner }}" ); }',
                ['color.primary' => '#004b87'],
            ),
        );
    }

    public function testAQuotedImageKeepsItsQuotes(): void
    {
        $this->assertSame(
            "a { background: url('/media/banner.jpg'); }",
            StyleTokens::expand("a { background: url('{{img.banner}}'); }", ['img.banner' => '/media/banner.jpg']),
        );
    }

    public function testAnyOtherUnresolvedPlaceholderIsLeftAsWritten(): void
    {
        $this->assertSame('a { color: {{color.unknown}}; }', StyleTokens::expand('a { color: {{color.unknown}}; }', []));
    }
}
