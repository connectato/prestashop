<?php

namespace Connectato\PrestaShop\Tests\Unit\Update;

use Connectato\PrestaShop\Tests\Support\ReleaseFixture;
use Connectato\PrestaShop\Update\PackageVersion;
use PHPUnit\Framework\TestCase;

final class PackageVersionTest extends TestCase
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

    public function testReadsThisModulesOwnMainFile(): void
    {
        $module = \Module::getInstanceByName('connectato');
        self::assertInstanceOf(\Connectato::class, $module);

        self::assertSame($module->version, PackageVersion::fromMainFile($module->getLocalPath() . 'connectato.php'));
    }

    public function testReadsBothFilesOfAPackage(): void
    {
        $this->fixture->install('1.4.2');

        self::assertSame('1.4.2', PackageVersion::fromMainFile($this->fixture->moduleDir() . '/connectato.php'));
        self::assertSame('1.4.2', PackageVersion::fromConfigXml($this->fixture->moduleDir() . '/config.xml'));
    }

    public function testAMissingFileHasNoVersion(): void
    {
        self::assertSame('', PackageVersion::fromMainFile($this->fixture->root . '/connectato.php'));
        self::assertSame('', PackageVersion::fromConfigXml($this->fixture->root . '/config.xml'));
    }

    public function testAConfigXmlThatIsNotXmlHasNoVersion(): void
    {
        file_put_contents($this->fixture->root . '/config.xml', 'not xml');

        self::assertSame('', PackageVersion::fromConfigXml($this->fixture->root . '/config.xml'));
    }
}
