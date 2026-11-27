<?php

namespace Connectato\PrestaShop\Tests\Unit\Hook;

use Connectato\PrestaShop\Hook\HookRegistry;
use Connectato\PrestaShop\Support\Container;
use Connectato\PrestaShop\Tests\Support\FakeHookHandler;
use PHPUnit\Framework\TestCase;

final class HookRegistryTest extends TestCase
{
    /** @var FakeHookHandler */
    private $handler;

    /** @var HookRegistry */
    private $registry;

    protected function setUp(): void
    {
        $this->handler = new FakeHookHandler();
        $handler = $this->handler;
        $container = new Container([
            FakeHookHandler::class => static function () use ($handler) {
                return $handler;
            },
        ]);

        $this->registry = new HookRegistry($container, ['actionValidateOrder' => FakeHookHandler::class]);
    }

    public function testNamesTheHooksAsDeclared(): void
    {
        self::assertSame(['actionValidateOrder'], $this->registry->names());
    }

    public function testHandsAHookToItsHandlerWhateverItsCase(): void
    {
        self::assertSame('handled', $this->registry->handle('ActionValidateOrder', ['id_order' => 7]));
        self::assertSame([['id_order' => 7]], $this->handler->calls);
    }

    public function testRefusesAHookWithoutAHandler(): void
    {
        $this->expectException(\BadMethodCallException::class);

        $this->registry->handle('displayHeader', []);
    }
}
