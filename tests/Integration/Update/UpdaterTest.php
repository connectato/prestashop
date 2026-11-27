<?php

namespace Connectato\PrestaShop\Tests\Integration\Update;

use Connectato\PrestaShop\Tests\Support\FailingFiles;
use Connectato\PrestaShop\Tests\Support\FakeDownloader;
use Connectato\PrestaShop\Tests\Support\ReleaseFixture;
use Connectato\PrestaShop\Update\Files;
use Connectato\PrestaShop\Update\GitHubReleases;
use Connectato\PrestaShop\Update\LocalFiles;
use Connectato\PrestaShop\Update\PackageVersion;
use Connectato\PrestaShop\Update\Release;
use Connectato\PrestaShop\Update\ReleaseSignature;
use Connectato\PrestaShop\Update\Updater;
use Connectato\PrestaShop\Update\UpdateResult;
use PHPUnit\Framework\TestCase;

/**
 * The update on real files, in a `modules/` of the test's own, extracted
 * by the shop's own Tools::ZipExtract.
 */
final class UpdaterTest extends TestCase
{
    /** @var ReleaseFixture */
    private $fixture;

    protected function setUp(): void
    {
        $this->fixture = new ReleaseFixture();
        $this->fixture->install('1.0.0', ['src/Dropped.php' => "<?php\n"]);
    }

    protected function tearDown(): void
    {
        $this->fixture->remove();
    }

    public function testSwapsInTheSignedReleaseAndLeavesNothingBehind(): void
    {
        $result = $this->updater($this->published('1.1.0'))->update(new Release('1.1.0'));

        self::assertTrue($result->successful(), (string) $result->failure());
        self::assertSame('1.1.0', $this->fixture->installation()->installedVersion());
        self::assertStringEqualsFile($this->fixture->moduleDir() . '/src/Release.php', "<?php\n\nreturn '1.1.0';\n");
        self::assertFalse(file_exists($this->fixture->moduleDir() . '/src/Dropped.php'));
        self::assertSame([], $this->fixture->leftovers());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notNewer(): iterable
    {
        yield 'the same version' => ['1.0.0'];
        yield 'a lower version' => ['0.9.0'];
    }

    /**
     * @dataProvider notNewer
     */
    public function testRefusesAReleaseThatIsNotNewerWithoutDownloadingIt(string $version): void
    {
        $downloader = $this->published($version);

        $this->assertUntouched($this->updater($downloader)->update(new Release($version)), UpdateResult::NOT_NEWER);
        self::assertSame([], $downloader->requests);
    }

    public function testRefusesAPackageHoldingALowerVersionThanItsRelease(): void
    {
        $this->assertUntouched($this->updater($this->published('1.1.0', $this->fixture->zip('0.9.0')))->update(new Release('1.1.0')), UpdateResult::PACKAGE);
    }

    public function testRefusesAPackageWhoseConfigXmlDisagrees(): void
    {
        $this->assertUntouched($this->updater($this->published('1.1.0', $this->fixture->zip('1.1.0', ['config' => '1.0.5'])))->update(new Release('1.1.0')), UpdateResult::PACKAGE);
    }

    public function testRefusesATamperedZip(): void
    {
        $zip = $this->fixture->zip('1.1.0');
        $signature = $this->fixture->sign($zip);
        $downloader = $this->published('1.1.0', $this->fixture->zip('1.1.0', ['entries' => ['connectato/backdoor.php' => '<?php']]), $signature);

        $this->assertUntouched($this->updater($downloader)->update(new Release('1.1.0')), UpdateResult::SIGNATURE);
    }

    public function testRefusesAZipSignedWithAnotherKey(): void
    {
        $other = new ReleaseFixture();

        try {
            $zip = $this->fixture->zip('1.1.0');
            $this->assertUntouched($this->updater($this->published('1.1.0', $zip, $other->sign($zip)))->update(new Release('1.1.0')), UpdateResult::SIGNATURE);
        } finally {
            $other->remove();
        }
    }

    public function testRefusesASignedZipWithAnUnsafeEntry(): void
    {
        $zip = $this->fixture->zip('1.1.0', ['entries' => ['connectato/../escaped.php' => '<?php']]);

        $this->assertUntouched($this->updater($this->published('1.1.0', $zip))->update(new Release('1.1.0')), UpdateResult::ARCHIVE);
        self::assertFalse(file_exists($this->fixture->modulesDir . 'escaped.php'));
    }

    public function testADownloadThatFailsChangesNothing(): void
    {
        $this->assertUntouched($this->updater(new FakeDownloader())->update(new Release('1.1.0')), UpdateResult::DOWNLOAD);
    }

    public function testRefusedWhenTheModulesFolderIsNotWritable(): void
    {
        chmod($this->fixture->modulesDir, 0555);
        $downloader = $this->published('1.1.0');

        $this->assertUntouched($this->updater($downloader)->update(new Release('1.1.0')), UpdateResult::NOT_WRITABLE);
        self::assertSame([], $downloader->requests);
    }

    public function testRefusedWhenTheModuleFolderIsNotWritable(): void
    {
        chmod($this->fixture->moduleDir(), 0555);

        $this->assertUntouched($this->updater($this->published('1.1.0'))->update(new Release('1.1.0')), UpdateResult::NOT_WRITABLE);
    }

    public function testRefusedWhenTheShopsComposerInstalledTheModule(): void
    {
        mkdir(dirname($this->fixture->composerInstalled), 0755, true);
        file_put_contents($this->fixture->composerInstalled, (string) json_encode(['packages' => [
            ['name' => 'connectato/prestashop', 'install-path' => '../../modules/connectato'],
        ]]));
        $downloader = $this->published('1.1.0');

        $this->assertUntouched($this->updater($downloader)->update(new Release('1.1.0')), UpdateResult::COMPOSER);
        self::assertSame([], $downloader->requests);
    }

    public function testThePackageOfTheShopsComposerElsewhereDoesNotRefuse(): void
    {
        mkdir(dirname($this->fixture->composerInstalled), 0755, true);
        mkdir($this->fixture->root . '/vendor/connectato/prestashop', 0755, true);
        file_put_contents($this->fixture->composerInstalled, (string) json_encode([
            ['name' => 'connectato/prestashop', 'install-path' => '../connectato/prestashop'],
            ['name' => 'other/package', 'install-path' => '../../modules/connectato'],
        ]));

        self::assertNull($this->updater($this->published('1.1.0'))->refusal());
    }

    public function testASwapFailingMidwayPutsThePreviousVersionBack(): void
    {
        $result = $this->updater($this->published('1.1.0'), new FailingFiles([2]))->update(new Release('1.1.0'));

        $this->assertUntouched($result, UpdateResult::SWAP);
    }

    public function testAFirstRenameFailingTouchesNothing(): void
    {
        $this->assertUntouched($this->updater($this->published('1.1.0'), new FailingFiles([1]))->update(new Release('1.1.0')), UpdateResult::SWAP);
    }

    public function testARollbackFailingKeepsThePreviousVersionAndSaysWhere(): void
    {
        $result = $this->updater($this->published('1.1.0'), new FailingFiles([2, 3]))->update(new Release('1.1.0'));

        self::assertSame(UpdateResult::ROLLBACK, $result->failure());
        self::assertFalse(file_exists($this->fixture->moduleDir()));
        self::assertSame('1.0.0', PackageVersion::fromMainFile($result->detail() . '/connectato.php'));
        self::assertFileExists($result->detail() . '/src/Dropped.php');
    }

    /**
     * The release as GitHub would serve it, signed with the fixture's key.
     *
     * @param string $version
     * @param string|null $zip
     * @param string|null $signature
     *
     * @return FakeDownloader
     */
    private function published($version, $zip = null, $signature = null)
    {
        $channel = ReleaseFixture::channel();
        $zip = $zip !== null ? $zip : $this->fixture->zip($version);

        return new FakeDownloader([
            $channel->asset('v' . $version, GitHubReleases::ARCHIVE) => $zip,
            $channel->asset('v' . $version, GitHubReleases::SIGNATURE) => $signature !== null ? $signature : $this->fixture->sign($zip),
        ]);
    }

    /**
     * @return Updater
     */
    private function updater(FakeDownloader $downloader, ?Files $files = null)
    {
        return new Updater(
            $this->fixture->installation(),
            ReleaseFixture::channel(),
            $downloader,
            new ReleaseSignature($this->fixture->publicKey),
            $files !== null ? $files : new LocalFiles()
        );
    }

    /**
     * @param string $failure
     *
     * @return void
     */
    private function assertUntouched(UpdateResult $result, $failure)
    {
        self::assertSame($failure, $result->failure());
        self::assertSame('1.0.0', $this->fixture->installation()->installedVersion());
        self::assertStringEqualsFile($this->fixture->moduleDir() . '/src/Release.php', "<?php\n\nreturn '1.0.0';\n");
        self::assertFileExists($this->fixture->moduleDir() . '/src/Dropped.php');
        self::assertSame([], $this->fixture->leftovers());
    }
}
