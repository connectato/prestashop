<?php

namespace Connectato\PrestaShop\Tests\Unit\Update;

use Connectato\PrestaShop\Tests\Support\ReleaseFixture;
use Connectato\PrestaShop\Update\ReleaseSignature;
use PHPUnit\Framework\TestCase;

final class ReleaseSignatureTest extends TestCase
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

    public function testThisPhpCanCheckSignatures(): void
    {
        self::assertTrue(ReleaseSignature::supported());
    }

    public function testAcceptsTheZipItsKeySigned(): void
    {
        $zip = $this->fixture->zip('1.2.0');

        self::assertTrue((new ReleaseSignature($this->fixture->publicKey))->verifies($zip, $this->fixture->sign($zip)));
    }

    public function testRefusesATamperedZip(): void
    {
        $zip = $this->fixture->zip('1.2.0');
        $signature = $this->fixture->sign($zip);
        $zip[100] = $zip[100] === 'a' ? 'b' : 'a';

        self::assertFalse((new ReleaseSignature($this->fixture->publicKey))->verifies($zip, $signature));
    }

    public function testRefusesAZipSignedWithAnotherKey(): void
    {
        $zip = $this->fixture->zip('1.2.0');
        $other = new ReleaseFixture();

        try {
            self::assertFalse((new ReleaseSignature($this->fixture->publicKey))->verifies($zip, $other->sign($zip)));
        } finally {
            $other->remove();
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedSignatures(): iterable
    {
        yield 'empty' => [''];
        yield 'not base64' => ['%%%'];
        yield 'too short' => [base64_encode(str_repeat('a', 63))];
        yield 'too long' => [base64_encode(str_repeat('a', 65))];
    }

    /**
     * @dataProvider malformedSignatures
     */
    public function testRefusesAMalformedSignature(string $signature): void
    {
        self::assertFalse((new ReleaseSignature($this->fixture->publicKey))->verifies($this->fixture->zip('1.2.0'), $signature));
    }

    public function testRefusesEverythingWithAMalformedKey(): void
    {
        $zip = $this->fixture->zip('1.2.0');

        self::assertFalse((new ReleaseSignature('not a key'))->verifies($zip, $this->fixture->sign($zip)));
    }

    public function testTheModuleCarriesAPublicKey(): void
    {
        self::assertSame(32, strlen((string) base64_decode(ReleaseSignature::PUBLIC_KEY, true)));
    }
}
