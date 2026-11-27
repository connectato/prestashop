<?php

namespace Connectato\PrestaShop\Tests\Unit\Api;

use Connectato\PrestaShop\Api\Signature;
use PHPUnit\Framework\TestCase;

final class SignatureTest extends TestCase
{
    // The Standard Webhooks specification's own example.
    public const SECRET = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';
    public const ID = 'msg_p5jXN8AQM9LWM0D4loKWxJek';
    public const TIMESTAMP = 1614265330;
    public const BODY = '{"test": 2432232314}';
    public const SIGNATURE = 'v1,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE=';

    public function testSignsAsTheSpecificationDoes(): void
    {
        self::assertSame(self::SIGNATURE, Signature::sign(self::SECRET, self::ID, self::TIMESTAMP, self::BODY));
    }

    public function testVerifiesASignatureAmongSeveral(): void
    {
        $header = 'v1,bm90IHRoaXMgb25l ' . self::SIGNATURE;

        self::assertTrue(Signature::verify(self::SECRET, self::ID, (string) self::TIMESTAMP, self::BODY, $header, self::TIMESTAMP + 10));
    }

    public function testRefusesAnotherBody(): void
    {
        self::assertFalse(Signature::verify(self::SECRET, self::ID, (string) self::TIMESTAMP, '{"test": 1}', self::SIGNATURE, self::TIMESTAMP));
    }

    public function testRefusesATimestampOutsideTheTolerance(): void
    {
        $late = self::TIMESTAMP + Signature::TOLERANCE_SECONDS + 1;

        self::assertFalse(Signature::verify(self::SECRET, self::ID, (string) self::TIMESTAMP, self::BODY, self::SIGNATURE, $late));
        self::assertTrue(Signature::verify(self::SECRET, self::ID, (string) self::TIMESTAMP, self::BODY, self::SIGNATURE, $late - 1));
    }

    public function testRefusesAMissingIdOrTimestamp(): void
    {
        self::assertFalse(Signature::verify(self::SECRET, '', (string) self::TIMESTAMP, self::BODY, self::SIGNATURE, self::TIMESTAMP));
        self::assertFalse(Signature::verify(self::SECRET, self::ID, '', self::BODY, self::SIGNATURE, self::TIMESTAMP));
    }
}
