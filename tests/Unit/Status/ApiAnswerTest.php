<?php

namespace Connectato\PrestaShop\Tests\Unit\Status;

use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Status\ApiAnswer;
use PHPUnit\Framework\TestCase;

final class ApiAnswerTest extends TestCase
{
    public const REALM = 'Basic realm="Welcome to PrestaShop Webservice, please enter the authentication key as the login. No password required."';

    public function testTheDispatchersOwnRefusalIsAKeyNeverReceived(): void
    {
        $answer = new ApiAnswer(new Response(401, '401 Unauthorized', ['www-authenticate' => self::REALM]));

        self::assertTrue($answer->noKeyReceived());
        self::assertFalse($answer->fromWebservice());
        self::assertTrue($answer->fromPrestaShop());
        self::assertFalse($answer->disabled());
    }

    public function testARefusalOfTheWebserviceIsAKeyReceived(): void
    {
        $answer = new ApiAnswer(new Response(401, '', ['www-authenticate' => self::REALM, 'x-powered-by' => 'PrestaShop Webservice']));

        self::assertFalse($answer->noKeyReceived());
        self::assertTrue($answer->fromWebservice());
        self::assertTrue($answer->fromPrestaShop());
    }

    public function testTheWebserviceSwitchedOffAnswers503(): void
    {
        self::assertTrue((new ApiAnswer(new Response(503, '', ['x-powered-by' => 'PrestaShop Webservice'])))->disabled());
        self::assertFalse((new ApiAnswer(new Response(503, 'Service Unavailable')))->disabled());
    }

    public function testAnotherServersAnswerIsNotPrestaShops(): void
    {
        foreach ([new Response(404, '<html>Not Found</html>'), new Response(401, 'Unauthorized', ['www-authenticate' => 'Basic realm="Restricted"']), new Response(0, '')] as $response) {
            $answer = new ApiAnswer($response);

            self::assertFalse($answer->fromPrestaShop());
            self::assertFalse($answer->noKeyReceived());
        }
    }
}
