<?php

namespace Connectato\PrestaShop\Tests\Unit\Update;

use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Tests\Support\FakeTransport;
use Connectato\PrestaShop\Tests\Support\ReleaseFixture;
use Connectato\PrestaShop\Update\GitHubReleases;
use PHPUnit\Framework\TestCase;

final class GitHubReleasesTest extends TestCase
{
    public function testReadsTheLatestReleaseWithBothFiles(): void
    {
        $transport = new FakeTransport(new Response(200, (string) json_encode(self::release())));

        $release = (new GitHubReleases($transport, ReleaseFixture::channel(), '0.1.0'))->latest();

        self::assertNotNull($release);
        self::assertSame('1.2.0', $release->version());
        self::assertCount(1, $transport->requests);
        self::assertSame('GET', $transport->requests[0]['method']);
        self::assertSame('https://api.github.test/repos/connectato/prestashop/releases/latest', $transport->requests[0]['url']);
        self::assertSame('Connectato-PrestaShop/0.1.0', $transport->requests[0]['headers']['User-Agent']);
        self::assertSame('application/vnd.github+json', $transport->requests[0]['headers']['Accept']);
    }

    /**
     * @return iterable<string, array{Response}>
     */
    public static function unusableAnswers(): iterable
    {
        $release = self::release();

        yield 'nothing answered' => [new Response(0, '')];
        yield 'no release (or a private repository)' => [new Response(404, '{"message":"Not Found"}')];
        yield 'rate limited' => [new Response(403, '{"message":"API rate limit exceeded"}')];
        yield 'not JSON' => [new Response(200, '<html></html>')];
        yield 'draft' => [new Response(200, (string) json_encode(['draft' => true] + $release))];
        yield 'prerelease' => [new Response(200, (string) json_encode(['prerelease' => true] + $release))];
        yield 'tag without v' => [new Response(200, (string) json_encode(['tag_name' => '1.2.0'] + $release))];
        yield 'no signature' => [new Response(200, (string) json_encode(['assets' => [$release['assets'][0]]] + $release))];
        yield 'zip elsewhere' => [new Response(200, (string) json_encode(['assets' => [
            ['name' => GitHubReleases::ARCHIVE, 'browser_download_url' => 'https://evil.test/connectato.zip'],
            $release['assets'][1],
        ]] + $release))];
        yield 'files of another tag' => [new Response(200, (string) json_encode(['tag_name' => 'v1.3.0'] + $release))];
    }

    /**
     * @dataProvider unusableAnswers
     */
    public function testAnUnusableAnswerIsNoRelease(Response $answer): void
    {
        self::assertNull((new GitHubReleases(new FakeTransport($answer), ReleaseFixture::channel(), '0.1.0'))->latest());
    }

    /**
     * @return array{tag_name: string, draft: bool, prerelease: bool, assets: list<array{name: string, browser_download_url: string}>}
     */
    private static function release()
    {
        $channel = ReleaseFixture::channel();

        return [
            'tag_name' => 'v1.2.0',
            'draft' => false,
            'prerelease' => false,
            'assets' => [
                ['name' => GitHubReleases::ARCHIVE, 'browser_download_url' => $channel->asset('v1.2.0', GitHubReleases::ARCHIVE)],
                ['name' => GitHubReleases::SIGNATURE, 'browser_download_url' => $channel->asset('v1.2.0', GitHubReleases::SIGNATURE)],
            ],
        ];
    }
}
