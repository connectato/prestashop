<?php

namespace Connectato\PrestaShop\Tests\Integration\Update;

use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Tests\Support\FakeTransport;
use Connectato\PrestaShop\Tests\Support\ReleaseFixture;
use Connectato\PrestaShop\Update\GitHubReleases;
use Connectato\PrestaShop\Update\UpdateCheck;
use PHPUnit\Framework\TestCase;

/**
 * The daily check, kept in the shop's own configuration: the shop's kept
 * answer is put back after each test.
 */
final class UpdateCheckTest extends TestCase
{
    private const NOW = 1800000000;

    /** @var mixed the shop's own kept check, if any */
    private $kept;

    protected function setUp(): void
    {
        $this->kept = \Configuration::getGlobalValue(UpdateCheck::KEY);
        \Configuration::deleteByName(UpdateCheck::KEY);
    }

    protected function tearDown(): void
    {
        \Configuration::deleteByName(UpdateCheck::KEY);

        if (is_string($this->kept) && $this->kept !== '') {
            \Configuration::updateGlobalValue(UpdateCheck::KEY, $this->kept);
        }
    }

    public function testAsksGitHubOnceADay(): void
    {
        $transport = new FakeTransport(self::release('1.2.0'), self::release('1.3.0'));
        $check = $this->check($transport);

        $first = $check->latest(self::NOW);
        $later = $check->latest(self::NOW + UpdateCheck::TTL_SECONDS - 1);

        self::assertNotNull($first);
        self::assertNotNull($later);
        self::assertSame('1.2.0', $later->version());
        self::assertCount(1, $transport->requests);
    }

    public function testAsksAgainAfterADay(): void
    {
        $transport = new FakeTransport(self::release('1.2.0'), self::release('1.3.0'));
        $check = $this->check($transport);

        $check->latest(self::NOW);
        $next = $check->latest(self::NOW + UpdateCheck::TTL_SECONDS);

        self::assertNotNull($next);
        self::assertSame('1.3.0', $next->version());
        self::assertCount(2, $transport->requests);
    }

    public function testKeepsAFailureForADayToo(): void
    {
        $transport = new FakeTransport(new Response(0, ''), self::release('1.2.0'));
        $check = $this->check($transport);

        self::assertNull($check->latest(self::NOW));
        self::assertNull($check->latest(self::NOW + 3600));
        self::assertCount(1, $transport->requests);
    }

    public function testAKeptAnswerFromTheFutureIsAskedAgain(): void
    {
        $transport = new FakeTransport(self::release('1.2.0'), self::release('1.3.0'));
        $check = $this->check($transport);

        $check->latest(self::NOW);
        $next = $check->latest(self::NOW - 60);

        self::assertNotNull($next);
        self::assertSame('1.3.0', $next->version());
    }

    public function testTheKeptAnswerIsTheShopsAcrossRequests(): void
    {
        $this->check(new FakeTransport(self::release('1.2.0')))->latest(self::NOW);
        $fresh = $this->check(new FakeTransport());

        $kept = $fresh->latest(self::NOW + 60);

        self::assertNotNull($kept);
        self::assertSame('1.2.0', $kept->version());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function againstInstalled(): iterable
    {
        yield 'newer' => ['1.2.0', true];
        yield 'equal' => ['1.1.0', false];
        yield 'older' => ['1.0.9', false];
    }

    /**
     * @dataProvider againstInstalled
     */
    public function testOffersOnlyANewerReleaseThanTheInstalledOne(string $latest, bool $offered): void
    {
        $release = $this->check(new FakeTransport(self::release($latest)))->latest(self::NOW);

        self::assertNotNull($release);
        self::assertSame($offered, $release->isNewerThan('1.1.0'));
    }

    public function testForgetsOnUninstall(): void
    {
        $this->check(new FakeTransport(self::release('1.2.0')))->latest(self::NOW);

        $this->check(new FakeTransport())->forget();

        self::assertSame('0', (string) \Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . "configuration` WHERE `name` = '" . pSQL(UpdateCheck::KEY) . "'"
        ));
    }

    /**
     * @return UpdateCheck
     */
    private function check(FakeTransport $transport)
    {
        return new UpdateCheck(new GitHubReleases($transport, ReleaseFixture::channel(), '1.1.0'));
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
