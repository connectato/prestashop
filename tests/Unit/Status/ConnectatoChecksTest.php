<?php

namespace Connectato\PrestaShop\Tests\Unit\Status;

use Connectato\PrestaShop\Api\ConnectatoApi;
use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Connection\Connection;
use Connectato\PrestaShop\Status\Check\ConnectatoCheck;
use Connectato\PrestaShop\Status\Check\VersionCheck;
use Connectato\PrestaShop\Status\CheckedShop;
use Connectato\PrestaShop\Status\CheckResult;
use Connectato\PrestaShop\Status\ConnectatoPing;
use Connectato\PrestaShop\Support\Endpoints;
use Connectato\PrestaShop\Tests\Support\FakeTransport;
use PHPUnit\Framework\TestCase;

final class ConnectatoChecksTest extends TestCase
{
    public const VERSION = '0.10.0';

    public function testConnectatoKnowsTheShop(): void
    {
        $transport = new FakeTransport(new Response(200, '{"store_id":"store-uuid"}', ['connectato-plugin-latest' => self::VERSION]));

        $result = (new ConnectatoCheck($this->ping($transport)))->run($this->shop());

        self::assertSame([CheckResult::OK, ConnectatoCheck::KNOWN], [$result->state(), $result->reason()]);
        self::assertCount(1, $transport->requests);
        self::assertSame('https://api.test/plugin/v1/ping', $transport->requests[0]['url']);
        self::assertSame('store-uuid', $transport->requests[0]['headers'][ConnectatoApi::STORE_HEADER]);
    }

    /**
     * @return iterable<string, array{0: int, 1: string}>
     */
    public function refusals(): iterable
    {
        yield 'nothing answered' => [0, ConnectatoCheck::UNREACHABLE];
        yield 'a store it does not know' => [401, ConnectatoCheck::UNKNOWN_SHOP];
        yield 'a store not at work' => [409, ConnectatoCheck::NOT_AT_WORK];
        yield 'another refusal' => [429, ConnectatoCheck::REFUSED];
        yield 'a failure' => [500, ConnectatoCheck::REFUSED];
    }

    /**
     * @dataProvider refusals
     */
    public function testEachRefusalIsItsOwnLine(int $status, string $reason): void
    {
        $result = (new ConnectatoCheck($this->ping(new FakeTransport(new Response($status, '')))))->run($this->shop());

        self::assertSame([CheckResult::FAILED, $reason], [$result->state(), $result->reason()]);
        self::assertSame($reason === ConnectatoCheck::REFUSED ? ['%status%' => (string) $status] : [], $result->parameters());
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string}>
     */
    public function latestReleases(): iterable
    {
        yield 'the same' => ['0.10.0', CheckResult::OK, VersionCheck::LATEST];
        yield 'an older one, compared as versions' => ['0.9.3', CheckResult::OK, VersionCheck::AHEAD];
        yield 'a newer one, compared as versions' => ['0.10.1', CheckResult::WARNING, VersionCheck::BEHIND];
        yield 'a newer major' => ['1.0.0', CheckResult::WARNING, VersionCheck::BEHIND];
    }

    /**
     * @dataProvider latestReleases
     */
    public function testTheModulesVersionAgainstTheLatestRelease(string $latest, string $state, string $reason): void
    {
        $result = $this->version(new Response(200, '{}', ['connectato-plugin-latest' => $latest]));

        self::assertSame([$state, $reason], [$result->state(), $result->reason()]);
        self::assertSame(['%current%' => self::VERSION, '%latest%' => $latest], $result->parameters());
    }

    public function testNoLatestReleaseNamedIsUnknown(): void
    {
        foreach (['', 'latest', 'v1.0.0', '<b>1</b>'] as $latest) {
            $result = $this->version(new Response(200, '{}', $latest === '' ? [] : ['connectato-plugin-latest' => $latest]));

            self::assertSame([CheckResult::UNKNOWN, VersionCheck::NOT_NAMED], [$result->state(), $result->reason()], $latest);
        }
    }

    public function testAFailedPingLeavesTheLatestReleaseUnknown(): void
    {
        foreach ([new Response(0, ''), new Response(401, '', ['connectato-plugin-latest' => '9.0.0'])] as $response) {
            $result = $this->version($response);

            self::assertSame([CheckResult::UNKNOWN, VersionCheck::NO_ANSWER], [$result->state(), $result->reason()]);
        }
    }

    public function testBothChecksShareOnePing(): void
    {
        $transport = new FakeTransport(new Response(200, '{}', ['connectato-plugin-latest' => self::VERSION]), new Response(0, ''));
        $ping = $this->ping($transport);

        (new ConnectatoCheck($ping))->run($this->shop());
        $result = (new VersionCheck($ping, self::VERSION))->run($this->shop());

        self::assertCount(1, $transport->requests);
        self::assertSame(VersionCheck::LATEST, $result->reason());
    }

    /**
     * @return CheckResult
     */
    private function version(Response $answer)
    {
        return (new VersionCheck($this->ping(new FakeTransport($answer)), self::VERSION))->run($this->shop());
    }

    /**
     * @return ConnectatoPing
     */
    private function ping(FakeTransport $transport)
    {
        return new ConnectatoPing(new ConnectatoApi($transport, new Endpoints('https://app.test', 'https://api.test'), self::VERSION));
    }

    /**
     * @return CheckedShop
     */
    private function shop()
    {
        return new CheckedShop(1, 'https://shop.example/', new Connection('store-uuid', 'https://api.test/webhooks/store-uuid', 'whsec_c2VjcmV0'));
    }
}
