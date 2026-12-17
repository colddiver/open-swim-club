<?php
declare(strict_types=1);

namespace App\Test\TestCase\Config;

use App\Service\CakeCommand;
use App\Test\TestCase\AppTestCase;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What the image runs with: the web server's rules, the secrets it starts with, and the commands that are
 * not for a live site.
 */
class DeploymentTest extends AppTestCase
{
    use ConsoleIntegrationTestTrait;

    protected function tearDown(): void
    {
        unset($_ENV['APP_ENV'], $_SERVER['APP_ENV']);
        putenv('APP_ENV');
        parent::tearDown();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function fileProvider(): array
    {
        return [
            'a member’s photo' => ['/files/users/photo/x/a.jpg', 'internal'],
            'one that is an SVG' => ['/files/users/photo/x/a.svg', 'internal'],
            'a practice’s' => ['/files/practice_photos/12/a.svg', 'internal'],
            'a drawing of the site' => ['/img/logo.svg', 'sandbox'],
            'a meet’s page' => ['/files/meets/meet_package_file/x/a.html', 'return 404'],
        ];
    }

    /** nginx takes the first regular expression that matches. */
    #[DataProvider('fileProvider')]
    public function testAPrivatePictureIsNotServedByItsAddress(string $path, string $rule): void
    {
        preg_match_all(
            '/^ {8}location (~\*?) (\S+) \{(.*?)^ {8}\}/ms',
            (string)file_get_contents(ROOT . '/docker/nginx.conf'),
            $locations,
            PREG_SET_ORDER,
        );
        $this->assertNotEmpty($locations);
        foreach ($locations as [, $kind, $regex, $body]) {
            if (preg_match('{' . $regex . '}' . ($kind === '~*' ? 'i' : ''), $path)) {
                $this->assertStringContainsString($rule, $body);

                return;
            }
        }
        $this->fail('no rule for ' . $path);
    }

    /** PHP's own five workers are all waiting as soon as five people ask a model something. */
    public function testTheImageSaysHowManyCanWorkAndWhetherItIsWell(): void
    {
        $dockerfile = (string)file_get_contents(ROOT . '/Dockerfile');
        $this->assertMatchesRegularExpression('/^HEALTHCHECK /m', $dockerfile);
        $this->assertStringContainsString('COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-', $dockerfile);
        $pool = parse_ini_file(ROOT . '/docker/php-fpm.conf', true, INI_SCANNER_RAW)['www'];
        $this->assertGreaterThanOrEqual(15, (int)$pool['pm.max_children']);
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function secretProvider(): array
    {
        $own = str_repeat('a1', 32);

        return [
            'its own' => [$own, '', 0],
            'the salt of the example' => ['generate_a_random_64_char_hex_string_here', '', 1],
            'the salt of the README' => ['change_me_use_a_random_64_char_hex_string', '', 1],
            'the key of the example' => [$own, 'generate_a_second_random_64_char_hex_string_here', 1],
            'a placeholder left in the YAML' => ['<SECURITY_SALT>', '', 1],
        ];
    }

    #[DataProvider('secretProvider')]
    public function testALiveSiteDoesNotStartWithPublishedSecrets(string $salt, string $key, int $expected): void
    {
        $script = escapeshellarg(ROOT . '/docker/check-secrets.sh');
        $with = 'SECURITY_SALT=' . escapeshellarg($salt) . ' APP_ENCRYPTION_KEY=' . escapeshellarg($key);

        exec("APP_ENV=prod $with sh $script 2>&1", $said, $code);
        $this->assertSame($expected, $code, implode("\n", $said));

        exec("APP_ENV=dev $with sh $script 2>&1", $said, $code);
        $this->assertSame(0, $code);
    }

    public function testTheSmokeTestDoesNotRunOnALiveSite(): void
    {
        $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'prod';
        putenv('APP_ENV=prod');

        $this->exec('smoke_test --list');

        $this->assertExitError();
    }

    public function testBakeTakesANameAndNothingElse(): void
    {
        $this->exec('osc_bake --no-bake "Coach;id"');

        $this->assertExitError();
        $this->assertErrorContains('PascalCase');
    }

    /** Wherever the site is: a restore ran its last steps in /var/www/html. */
    public function testTheSiteRunsItsOwnCommands(): void
    {
        [$code, $said] = CakeCommand::run('version');

        $this->assertSame(0, $code, implode("\n", $said));
        $this->assertStringNotContainsString(
            '/var/www/html',
            (string)file_get_contents(APP . 'Controller/Admin/DatabaseController.php'),
        );
    }

    /** What a page loads is in the web root, so that nobody else's server decides what runs here. */
    public function testNoPageLoadsAScriptOrStyleFromElsewhere(): void
    {
        exec('grep -rnE ' . escapeshellarg('(jsdelivr|unpkg|cdnjs|googleapis)') . ' ' . escapeshellarg(ROOT . '/templates'), $found);
        $this->assertSame([], $found);

        exec('grep -rhoE ' . escapeshellarg("/lib/[^'\"]+") . ' ' . escapeshellarg(ROOT . '/templates'), $files);
        $this->assertNotEmpty($files);
        foreach (array_unique($files) as $file) {
            $this->assertFileExists(WWW_ROOT . ltrim($file, '/'));
        }
    }
}
