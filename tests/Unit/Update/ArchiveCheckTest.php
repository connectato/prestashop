<?php

namespace Connectato\PrestaShop\Tests\Unit\Update;

use Connectato\PrestaShop\Tests\Support\ReleaseFixture;
use Connectato\PrestaShop\Update\ArchiveCheck;
use PHPUnit\Framework\TestCase;

final class ArchiveCheckTest extends TestCase
{
    /** @var ReleaseFixture */
    private $fixture;

    protected function setUp(): void
    {
        $this->fixture = new ReleaseFixture();
    }

    protected function tearDown(): void
    {
        $this->fixture->remove();
    }

    public function testAcceptsOneModuleFolder(): void
    {
        self::assertTrue($this->check($this->fixture->zip('1.2.0')));
    }

    /**
     * @return iterable<string, array{array{entries?: array<string, string>, link?: string}}>
     */
    public static function unsafeArchives(): iterable
    {
        yield 'another top folder' => [['entries' => ['other/file.php' => 'x']]];
        yield 'a file at the top' => [['entries' => ['file.php' => 'x']]];
        yield 'a parent segment' => [['entries' => ['connectato/../escape.php' => 'x']]];
        yield 'a current segment' => [['entries' => ['connectato/./file.php' => 'x']]];
        yield 'a backslash' => [['entries' => ['connectato\\..\\escape.php' => 'x']]];
        yield 'a link' => [['link' => 'connectato/link']];
    }

    /**
     * @dataProvider unsafeArchives
     *
     * @param array{entries?: array<string, string>, link?: string} $options
     */
    public function testRefusesAnArchiveWithAnUnsafeEntry(array $options): void
    {
        self::assertFalse($this->check($this->fixture->zip('1.2.0', $options)));
    }

    public function testRefusesWhatIsNotAZip(): void
    {
        self::assertFalse($this->check('<html>Not Found</html>'));
    }

    /**
     * @param string $bytes
     *
     * @return bool
     */
    private function check($bytes)
    {
        $path = $this->fixture->root . '/check.zip';
        file_put_contents($path, $bytes);

        return ArchiveCheck::isModuleFolder($path, ReleaseFixture::NAME);
    }
}
