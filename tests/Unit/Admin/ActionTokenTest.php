<?php

namespace Connectato\PrestaShop\Tests\Unit\Admin;

use Connectato\PrestaShop\Admin\ActionToken;
use PHPUnit\Framework\TestCase;

final class ActionTokenTest extends TestCase
{
    public function testATokenHoldsOnlyForItsEmployeesLoginSession(): void
    {
        $morning = new SessionToken('session-a');
        $token = $morning->forEmployee(1);

        self::assertTrue($morning->isValid($token, 1));
        self::assertFalse($morning->isValid($token, 2), 'another employee');
        self::assertFalse((new SessionToken('session-b'))->isValid($token, 1), 'a new login');
        self::assertFalse($morning->isValid($token, 0));
    }
}

/**
 * The token as a login session with this session token sees it.
 */
final class SessionToken extends ActionToken
{
    /** @var string */
    private $sessionToken;

    /**
     * @param string $sessionToken
     */
    public function __construct($sessionToken)
    {
        $this->sessionToken = $sessionToken;
    }

    protected function session()
    {
        return $this->sessionToken;
    }
}
