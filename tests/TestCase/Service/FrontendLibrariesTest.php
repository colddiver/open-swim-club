<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\FrontendLibraries;
use App\Test\TestCase\AppTestCase;

/**
 * The System Information page names every library the pages load. It once looked for CDN addresses, and
 * said there was none after the libraries had moved to the web root.
 */
class FrontendLibrariesTest extends AppTestCase
{
    public function testEveryLibraryInTheWebRootIsListed(): void
    {
        $versions = FrontendLibraries::versions();

        $folders = array_map('basename', glob(WWW_ROOT . 'lib/*', GLOB_ONLYDIR) ?: []);
        $this->assertNotEmpty($folders);
        foreach ($folders as $folder) {
            $this->assertContains($folder, array_map(fn($name) => "$name-$versions[$name]", array_keys($versions)));
        }
        $this->assertArrayHasKey('monaco-editor', $versions);
        $this->assertArrayHasKey('pickr', $versions);
    }

    /** The folder's name is what the page shows, so it must be the version of what is inside. */
    public function testBootstrapIsTheVersionItsFolderSays(): void
    {
        $version = FrontendLibraries::versions()['bootstrap'];

        foreach (['css/bootstrap.min.css', 'js/bootstrap.bundle.min.js'] as $file) {
            $start = (string)file_get_contents(WWW_ROOT . "lib/bootstrap-$version/$file", length: 200);
            $this->assertStringContainsString("v$version ", $start, $file);
        }
    }

    /** A name the font does not have shows nothing, and no error either: two stood in menus unseen. */
    public function testEveryIconNamedIsInTheFont(): void
    {
        $file = WWW_ROOT . 'lib/bootstrap-icons-' . FrontendLibraries::versions()['bootstrap-icons'] . '/bootstrap-icons.json';
        $icons = json_decode((string)file_get_contents($file), true);

        $folders = array_map(escapeshellarg(...), [ROOT . '/templates', ROOT . '/src', ROOT . '/plugins', ROOT . '/resources/help']);
        // A name put together in the code ends in a dash or a variable, and is not read here.
        $name = escapeshellarg('\\bbi-[a-z0-9]+(-[a-z0-9]+)*(?![\\w$<{-])');
        exec("grep -rhoP --include='*.php' $name " . implode(' ', $folders), $used);

        $this->assertNotEmpty($used);
        $missing = array_filter(array_unique($used), fn(string $icon): bool => !isset($icons[substr($icon, 3)]));
        $this->assertSame([], array_values($missing));
    }

    public function testAnEmptyWebRootHasNone(): void
    {
        $this->assertSame([], FrontendLibraries::versions('/nowhere/'));
    }
}
