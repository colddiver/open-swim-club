<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Email;

use App\Service\Email\EmailHtml;
use App\Test\TestCase\AppTestCase;

/**
 * The three ways a picture that looks right in the editor arrived broken in a mailbox.
 *
 * A club executive inserted the club's discount card -- an image she had put in the media
 * library -- and the members received its alt text. The media library lists its images as
 * `{{img.name}}` tokens and the media picker inserts `/media/img/...`; email resolved neither.
 */
class EmailHtmlTest extends AppTestCase
{
    public function testATokenInRunningTextBecomesAnImageOfIt(): void
    {
        $html = EmailHtml::imageTokensToTags('<p>See the card: {{img.ta-discount}}</p>');

        $this->assertSame(
            '<p>See the card: <img src="{{img.ta-discount}}" alt="ta-discount" style="max-width:100%;height:auto;"></p>',
            $html,
        );
    }

    public function testATokenThatIsAlreadyAnAddressIsLeftForResolution(): void
    {
        $html = '<p><img src="{{img.logo}}" alt="Logo"> <a href="{{img.card}}">card</a></p>';

        $this->assertSame($html, EmailHtml::imageTokensToTags($html));
    }

    public function testOtherTokensAreNotImages(): void
    {
        $html = '<p>{{site.name}} {{user.first_name}}</p>';

        $this->assertSame($html, EmailHtml::imageTokensToTags($html));
    }

    public function testSiteRelativeAddressesBecomeAbsolute(): void
    {
        $html = EmailHtml::absoluteUrls(
            '<img src="/media/img/a.png"><a href=\'/events\'>Events</a>',
            'https://club.example/',
        );

        $this->assertSame(
            '<img src="https://club.example/media/img/a.png"><a href=\'https://club.example/events\'>Events</a>',
            $html,
        );
    }

    public function testAddressesThatAlreadyWorkAreUntouched(): void
    {
        $html = '<img src="https://cdn.example/a.png"><img src="//cdn.example/b.png">'
            . '<a href="mailto:club@example.invalid">mail</a><a href="#top">top</a>'
            . '<p>a path in text: /media/img/c.png</p>';

        $this->assertSame($html, EmailHtml::absoluteUrls($html, 'https://club.example'));
    }

    public function testAPastedImageIsDetected(): void
    {
        $this->assertTrue(EmailHtml::hasEmbeddedImages('<p><img src="data:image/png;base64,iVBORw0KGgo="></p>'));
        $this->assertTrue(EmailHtml::hasEmbeddedImages("<img alt='x' src='data:image/jpeg;base64,/9j/'>"));
    }

    public function testAHostedImageIsNotEmbedded(): void
    {
        $this->assertFalse(EmailHtml::hasEmbeddedImages('<img src="/media/img/a.png" alt="data: not really">'));
        $this->assertFalse(EmailHtml::hasEmbeddedImages('<p>data:image/png in the text is just text</p>'));
    }
}
