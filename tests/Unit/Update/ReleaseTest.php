<?php

namespace Connectato\PrestaShop\Tests\Unit\Update;

use Connectato\PrestaShop\Update\Release;
use PHPUnit\Framework\TestCase;

final class ReleaseTest extends TestCase
{
    public function testReadsTheVersionOfAVTag(): void
    {
        $release = Release::fromTag('v1.20.3');

        self::assertNotNull($release);
        self::assertSame('1.20.3', $release->version());
        self::assertSame('v1.20.3', $release->tag());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notReleaseTags(): iterable
    {
        yield 'no v' => ['1.2.0'];
        yield 'capital V' => ['V1.2.0'];
        yield 'prerelease suffix' => ['v1.2.0-beta'];
        yield 'two parts' => ['v1.2'];
        yield 'text' => ['vnext'];
        yield 'empty' => [''];
    }

    /**
     * @dataProvider notReleaseTags
     */
    public function testRefusesATagThatIsNotVAndXYZ(string $tag): void
    {
        self::assertNull(Release::fromTag($tag));
    }

    public function testIsNewerOnlyThanALowerVersion(): void
    {
        $release = new Release('1.10.0');

        self::assertTrue($release->isNewerThan('1.9.9'));
        self::assertFalse($release->isNewerThan('1.10.0'));
        self::assertFalse($release->isNewerThan('1.10.1'));
    }
}
