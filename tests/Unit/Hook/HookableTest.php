<?php

namespace Connectato\PrestaShop\Tests\Unit\Hook;

use Connectato\PrestaShop\Hook\HookRegistry;
use Connectato\PrestaShop\Support\Container;
use Connectato\PrestaShop\Tests\Support\FakeHookHandler;
use Connectato\PrestaShop\Tests\Support\HookableModule;
use PHPUnit\Framework\TestCase;

final class HookableTest extends TestCase
{
    public function testRoutesAHookMethodToItsHandler(): void
    {
        $handler = new FakeHookHandler();

        self::assertSame('handled', $this->module($handler)->hookActionValidateOrder(['id_order' => 7]));
        self::assertSame([['id_order' => 7]], $handler->calls);
    }

    public function testRefusesAMethodThatIsNotAHook(): void
    {
        $this->expectException(\BadMethodCallException::class);

        $this->module(new FakeHookHandler())->__call('somethingElse', []);
    }

    private function module(FakeHookHandler $handler): HookableModule
    {
        return new HookableModule(new Container([
            FakeHookHandler::class => static function () use ($handler) {
                return $handler;
            },
            HookRegistry::class => static function (Container $container) {
                return new HookRegistry($container, [['actionValidateOrder' => FakeHookHandler::class]]);
            },
        ]));
    }
}
