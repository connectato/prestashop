<?php

namespace Connectato\PrestaShop\Tests\Integration\Update;

use Connectato\PrestaShop\Admin\PageContext;
use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Tests\Support\FakeDownloader;
use Connectato\PrestaShop\Tests\Support\FakeTransport;
use Connectato\PrestaShop\Tests\Support\ReleaseFixture;
use Connectato\PrestaShop\Update\Admin\UpdatePanel;
use Connectato\PrestaShop\Update\GitHubReleases;
use Connectato\PrestaShop\Update\LocalFiles;
use Connectato\PrestaShop\Update\ReleaseSignature;
use Connectato\PrestaShop\Update\UpdateCheck;
use Connectato\PrestaShop\Update\UpdatePermission;
use Connectato\PrestaShop\Update\Updater;
use PHPUnit\Framework\TestCase;

/**
 * The panel rendered by the shop's own Smarty, for a module in a
 * `modules/` of the test's own; the shop's kept check and employee are put
 * back after each test.
 */
final class UpdatePanelTest extends TestCase
{
    /** @var ReleaseFixture */
    private $fixture;

    /** @var mixed the shop's own kept check, if any */
    private $kept;

    /** @var \Employee|null */
    private $employee;

    /** @var \Profile|null */
    private $profile;

    protected function setUp(): void
    {
        $this->fixture = new ReleaseFixture();
        $this->kept = \Configuration::getGlobalValue(UpdateCheck::KEY);
        \Configuration::deleteByName(UpdateCheck::KEY);

        $context = $this->context();
        $this->employee = $context->employee;
        $context->employee = new \Employee(1);
    }

    protected function tearDown(): void
    {
        unset($_GET[UpdatePanel::STEP]);
        $this->context()->employee = $this->employee;
        \Configuration::deleteByName(UpdateCheck::KEY);
        if (is_string($this->kept) && $this->kept !== '') {
            \Configuration::updateGlobalValue(UpdateCheck::KEY, $this->kept);
        }
        if ($this->profile !== null) {
            $this->profile->delete();
            \Profile::resetCacheAccesses();
        }
        $this->fixture->remove();
    }

    public function testSaysTheInstalledVersionIsTheLatest(): void
    {
        $this->fixture->install($this->registered());

        $html = $this->panel(self::release($this->registered()))->render($this->page());

        self::assertStringContainsString('This is the latest version.', $html);
        self::assertStringNotContainsString('connectato_action', $html);
    }

    public function testOffersTheUpdateToANewerVersion(): void
    {
        $this->fixture->install($this->registered());

        $html = $this->panel(self::release('99.0.0'))->render($this->page());

        self::assertStringContainsString('Version 99.0.0 is available.', $html);
        self::assertStringContainsString('name="connectato_action" value="update"', $html);
        self::assertStringContainsString('Update to version 99.0.0', $html);
        self::assertStringContainsString('https://github.test/connectato/prestashop/releases/tag/v99.0.0', $html);
    }

    public function testSaysWhenTheCheckFailed(): void
    {
        $this->fixture->install($this->registered());

        $html = $this->panel(new Response(0, ''))->render($this->page());

        self::assertStringContainsString('The latest version could not be checked.', $html);
    }

    public function testOffersNoUpdateToAnEmployeeWhoMayNotUpdateModules(): void
    {
        $this->fixture->install($this->registered());
        $this->context()->employee = $this->employeeWithoutRights();

        $html = $this->panel(self::release('99.0.0'))->render($this->page());

        self::assertStringContainsString('Version 99.0.0 is available.', $html);
        self::assertStringContainsString('The profile of this employee may not update modules.', $html);
        self::assertStringNotContainsString('connectato_action', $html);
    }

    public function testRefusesTheUpdateToAnEmployeeWhoMayNotUpdateModules(): void
    {
        $this->fixture->install($this->registered());
        $this->context()->employee = $this->employeeWithoutRights();

        $messages = $this->panel(self::release('99.0.0'))->handle($this->page(), 'update');

        self::assertSame([['danger', 'The profile of this employee may not update modules.']], $messages);
        self::assertSame($this->registered(), $this->fixture->installation()->installedVersion());
    }

    public function testSaysWhyTheUpdateCannotRunHere(): void
    {
        $this->fixture->install($this->registered());
        chmod($this->fixture->modulesDir, 0555);

        $html = $this->panel(self::release('99.0.0'))->render($this->page());

        self::assertStringContainsString('The web server cannot write to the modules folder.', $html);
        self::assertStringNotContainsString('connectato_action', $html);
    }

    public function testSaysWhenNoNewerVersionIsAvailable(): void
    {
        $this->fixture->install($this->registered());

        $messages = $this->panel(self::release($this->registered()))->handle($this->page(), 'update');

        self::assertSame([['warning', 'No newer version is available.']], $messages);
    }

    public function testSaysWhyAnUpdateFailed(): void
    {
        $this->fixture->install($this->registered());

        $messages = $this->panel(self::release('99.0.0'))->handle($this->page(), 'update');

        self::assertSame([['danger', 'The release could not be downloaded; nothing was changed.']], $messages);
    }

    /**
     * In a process of its own: PrestaShop links to a back office page only
     * from the back office (Link::getAdminLink), which this process becomes.
     *
     * @runInSeparateProcess
     *
     * @preserveGlobalState disabled
     */
    public function testHandsTheNewFilesOverToTheModuleManagersUpgrade(): void
    {
        define('_PS_ADMIN_DIR_', _PS_ROOT_DIR_ . '/admin-dev');
        $this->fixture->install('99.0.0');

        $html = $this->panel(new Response(0, ''))->render($this->page());

        self::assertStringContainsString('PrestaShop has not finished its upgrade of the module.', $html);
        self::assertMatchesUpgradeRoute($html);
        self::assertStringContainsString('data-now="0"', $html);
        self::assertStringContainsString('data-connectato-finish', $html);
    }

    public function testRunsTheUpgradeRightAfterTheSwap(): void
    {
        $this->fixture->install('99.0.0');
        $_GET[UpdatePanel::STEP] = 'finish';

        $html = $this->panel(new Response(0, ''))->render($this->page());

        self::assertStringContainsString('data-now="1"', $html);
        self::assertStringContainsString('connectato_update=upgraded', $html);
    }

    public function testSaysTheUpdateIsDoneOnceRecorded(): void
    {
        $this->fixture->install($this->registered());
        $_GET[UpdatePanel::STEP] = 'upgraded';

        $messages = $this->panel(new Response(0, ''))->arrive($this->page());

        self::assertSame([['success', 'Connectato was updated to version ' . $this->registered() . '.']], $messages);
    }

    public function testSaysNothingDoneBeforePrestaShopRecordsIt(): void
    {
        $this->fixture->install('99.0.0');
        $_GET[UpdatePanel::STEP] = 'upgraded';

        self::assertSame([], $this->panel(new Response(0, ''))->arrive($this->page()));
    }

    /**
     * @param string $html
     *
     * @return void
     */
    private static function assertMatchesUpgradeRoute($html)
    {
        self::assertSame(1, preg_match('#data-url="([^"]+)"#', $html, $match), $html);
        $url = html_entity_decode($match[1]);
        self::assertStringContainsString('/modules/manage/action/upgrade/connectato', $url);
        self::assertStringContainsString('_token=', $url);
    }

    /**
     * @return UpdatePanel
     */
    private function panel(Response $github)
    {
        $installation = $this->fixture->installation();
        $channel = ReleaseFixture::channel();

        return new UpdatePanel(
            new UpdateCheck(new GitHubReleases(new FakeTransport($github), $channel, '1.0.0')),
            new Updater($installation, $channel, new FakeDownloader(), new ReleaseSignature($this->fixture->publicKey), new LocalFiles()),
            $installation,
            new UpdatePermission(),
            $channel
        );
    }

    /**
     * @return PageContext
     */
    private function page()
    {
        $context = $this->context();
        self::assertNotNull($context->shop);
        self::assertNotNull($context->link);
        $module = \Module::getInstanceByName('connectato');
        self::assertInstanceOf(\Connectato::class, $module);

        return new PageContext($context, $context->shop, $context->link, 'https://shop.test/admin-dev/index.php?controller=AdminModules&configure=connectato', 'form-token', $module->getLocalPath());
    }

    /**
     * The module's version PrestaShop recorded in this shop.
     *
     * @return string
     */
    private function registered()
    {
        return $this->fixture->installation()->registeredVersion();
    }

    /**
     * @return \Employee
     */
    private function employeeWithoutRights()
    {
        $profile = new \Profile();
        $profile->name = [(int) \Configuration::get('PS_LANG_DEFAULT') => 'Connectato test ' . bin2hex(random_bytes(4))];
        self::assertNotFalse($profile->add());
        $this->profile = $profile;
        \Profile::resetCacheAccesses();

        $employee = new \Employee();
        $employee->id = 1000000;
        $employee->id_profile = (int) $profile->id;

        return $employee;
    }

    /**
     * @return \Context
     */
    private function context()
    {
        $context = \Context::getContext();
        self::assertNotNull($context);

        return $context;
    }

    /**
     * @param string $version
     *
     * @return Response
     */
    private static function release($version)
    {
        $channel = ReleaseFixture::channel();
        $tag = 'v' . $version;

        return new Response(200, (string) json_encode([
            'tag_name' => $tag,
            'draft' => false,
            'prerelease' => false,
            'assets' => [
                ['name' => GitHubReleases::ARCHIVE, 'browser_download_url' => $channel->asset($tag, GitHubReleases::ARCHIVE)],
                ['name' => GitHubReleases::SIGNATURE, 'browser_download_url' => $channel->asset($tag, GitHubReleases::SIGNATURE)],
            ],
        ]));
    }
}
