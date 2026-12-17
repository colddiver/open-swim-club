<?php
declare(strict_types=1);

namespace App\Test\TestCase\Lib;

use App\Lib\LocalPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LocalPathTest extends TestCase
{
    /**
     * @return list<array{0: mixed, 1: string|null}>
     */
    public static function paths(): array
    {
        return [
            ['/', '/'],
            ['/admin/season/seasons/view/3?tab=a&q=Ren%C3%A9e%20T#fees', '/admin/season/seasons/view/3?tab=a&q=Ren%C3%A9e%20T#fees'],
            [' /meets ', '/meets'],
            [null, null],
            ['', null],
            [['/meets'], null],
            ['meets', null],
            ['https://example.test/', null],
            ['//example.test/', null],
            ['/\\example.test/', null],
            ["/\t/example.test/", null],
            ['/"><b>', null],
            ["/' onclick=x", null],
            ['/<b>', null],
        ];
    }

    #[DataProvider('paths')]
    public function testOnlyAPlainPathOnThisSiteIsKept(mixed $asked, ?string $kept): void
    {
        $this->assertSame($kept, LocalPath::from($asked));
    }
}
