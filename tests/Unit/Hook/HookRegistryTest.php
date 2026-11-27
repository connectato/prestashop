<?php

namespace Connectato\PrestaShop\Tests\Unit\Hook;

use Connectato\PrestaShop\Hook\HookRegistry;
use Connectato\PrestaShop\Support\Container;
use Connectato\PrestaShop\Tests\Support\FakeHookHandler;
use Connectato\PrestaShop\Tests\Support\OtherHookHandler;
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

        $this->registry = new HookRegistry($container, [['actionValidateOrder' => FakeHookHandler::class]]);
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

    public function testJoinsTheAnswersOfSeveralFeatures(): void
    {
        $container = new Container([
            FakeHookHandler::class => static function () {
                return new FakeHookHandler('<p>one</p>');
            },
            OtherHookHandler::class => static function () {
                return new OtherHookHandler('<p>two</p>');
            },
        ]);
        $registry = new HookRegistry($container, [
            ['displayHeader' => FakeHookHandler::class, 'addWebserviceResources' => FakeHookHandler::class],
            ['displayHeader' => OtherHookHandler::class],
        ]);

        self::assertSame(['displayHeader', 'addWebserviceResources'], $registry->names());
        self::assertSame('<p>one</p><p>two</p>', $registry->handle('displayHeader', []));
    }

    public function testMergesArraysAndKeepsTheLastOtherAnswer(): void
    {
        $container = new Container([
            FakeHookHandler::class => static function () {
                return new FakeHookHandler(['orders' => 1]);
            },
            OtherHookHandler::class => static function () {
                return new OtherHookHandler(['carts' => 2]);
            },
        ]);
        $registry = new HookRegistry($container, [
            ['addWebserviceResources' => FakeHookHandler::class],
            ['addWebserviceResources' => OtherHookHandler::class],
        ]);

        self::assertSame(['orders' => 1, 'carts' => 2], $registry->handle('addWebserviceResources', []));
    }
}
