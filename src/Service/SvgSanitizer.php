<?php
declare(strict_types=1);

namespace App\Service;

use enshrined\svgSanitize\Sanitizer;

/**
 * Strip anything executable out of an uploaded SVG (audit finding F7).
 *
 * An SVG is XML, and XML can carry `<script>`, `on*` handlers, external references and
 * `<foreignObject>` — so an SVG served from the site's own origin and opened directly is a
 * cross-site-scripting vector. This runs the file through enshrined/svg-sanitize, a maintained
 * allow-list sanitiser that parses the document and removes those constructs, leaving the drawing.
 *
 * It is one of two defences that travel together: this cleans the file on upload, and nginx serves
 * every SVG with `Content-Security-Policy: sandbox` (docker/nginx.conf), so even an SVG that somehow
 * arrived unclean cannot run script when opened. Uploading SVG at all is limited to superusers.
 */
final class SvgSanitizer
{
    /**
     * Sanitise the SVG at $path in place.
     *
     * @return bool True if the file was a valid SVG and is now clean; false if it could not be
     *   parsed as SVG (in which case the caller should reject and remove it).
     */
    public static function cleanFile(string $path): bool
    {
        if (!is_readable($path)) {
            return false;
        }
        $dirty = (string)file_get_contents($path);
        if (trim($dirty) === '') {
            return false;
        }

        $sanitizer = new Sanitizer();
        $sanitizer->removeRemoteReferences(true);
        $clean = $sanitizer->sanitize($dirty);

        // The library returns false when the input is not valid XML/SVG.
        if ($clean === false || trim($clean) === '' || !str_contains($clean, '<svg')) {
            return false;
        }

        return file_put_contents($path, $clean) !== false;
    }
}
