<?php

namespace Connectato\PrestaShop\Tests\Unit\Support;

use Connectato\PrestaShop\Support\Container;
use PHPUnit\Framework\TestCase;

final class ContainerTest extends TestCase
{
    public function testBuildsAServiceOnceOnFirstUse(): void
    {
        $built = 0;
        $container = new Container([
            \stdClass::class => static function () use (&$built) {
                ++$built;

                return new \stdClass();
            },
        ]);

        self::assertSame(0, $built);
        self::assertSame($container->get(\stdClass::class), $container->get(\stdClass::class));
        self::assertSame(1, $built);
    }

    public function testRefusesAServiceNotRegistered(): void
    {
        $this->expectException(\LogicException::class);

        (new Container([]))->get(\stdClass::class);
    }
}
