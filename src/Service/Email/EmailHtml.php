<?php
declare(strict_types=1);

namespace App\Service\Email;

/**
 * What an email's HTML needs that a web page's does not.
 *
 * The rich-text editor runs on the website, so everything written in it is judged by how it looks
 * there -- and three things that look fine on the site arrive broken in a mailbox:
 *
 *  - An address relative to the site. The media picker inserts `/media/img/<file>`, which the
 *    browser resolves against the page; a mail client has no page, so the image is a broken icon
 *    showing its alt text. The same goes for a link to `/events`.
 *  - An image token. The media library lists every image as `{{img.name}}`, so that is what people
 *    copy into a message -- and email resolved no `img.*` token at all, so it went out as typed.
 *  - A pasted image. Quill stores it inline as a `data:` URI, which Gmail and most webmail clients
 *    refuse to display, and which inflates the message past Gmail's ~102 KB clipping point.
 *
 * The first two are fixed here on the way out; the third cannot be, so it is detected and the
 * send is refused with a message saying how to insert the image properly.
 */
final class EmailHtml
{
    /** The token namespace a media-library image lives in. */
    private const IMAGE_TOKEN = '/<[^>]*>|\{\{\s*(img\.[^}\s]+)\s*\}\}/';

    /**
     * Turn an image token standing on its own in the text into an image of it.
     *
     * A token inside a tag -- `<img src="{{img.logo}}">`, or a link's href -- is left alone: it
     * already says what it is, and token resolution fills it in. Only a token in running text,
     * which would otherwise resolve to its file path printed as words, becomes an `<img>`.
     */
    public static function imageTokensToTags(string $html): string
    {
        return (string)preg_replace_callback(self::IMAGE_TOKEN, function (array $m): string {
            if (($m[1] ?? '') === '') {
                return $m[0];
            }
            $name = substr($m[1], strlen('img.'));

            return '<img src="{{' . $m[1] . '}}" alt="' . h($name) . '" style="max-width:100%;height:auto;">';
        }, $html);
    }

    /**
     * Prefix every root-relative `src` and `href` with the site's public address.
     *
     * Protocol-relative (`//host/...`), absolute, `mailto:` and fragment addresses are untouched.
     */
    public static function absoluteUrls(string $html, string $baseUrl): string
    {
        $baseUrl = rtrim($baseUrl, '/');
        if ($baseUrl === '') {
            return $html;
        }

        return (string)preg_replace_callback(
            '/(\s(?:src|href)\s*=\s*)(["\'])\/(?!\/)/i',
            fn(array $m): string => $m[1] . $m[2] . $baseUrl . '/',
            $html,
        );
    }

    /** True when the HTML carries an image inline as a `data:` URI -- a pasted image. */
    public static function hasEmbeddedImages(string $html): bool
    {
        return (bool)preg_match('/<img\b[^>]*\ssrc\s*=\s*(["\']?)\s*data:/i', $html);
    }
}
