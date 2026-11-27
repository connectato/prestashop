<?php

namespace Connectato\PrestaShop\Tests\Unit\Support;

use Connectato\PrestaShop\Support\Container;
use PHPUnit\Framework\TestCase;

final class ContainerTest extends TestCase
{
    public function testBuildsAServiceOnceOnFirstUse(): void
    {
        $built = new \ArrayObject();
        $container = new Container([
            \stdClass::class => static function () use ($built) {
                $built->append(true);

                return new \stdClass();
            },
        ]);

        self::assertCount(0, $built);
        self::assertSame($container->get(\stdClass::class), $container->get(\stdClass::class));
        self::assertCount(1, $built);
    }

    public function testRefusesAServiceNotRegistered(): void
    {
        $this->expectException(\LogicException::class);

        (new Container([]))->get(\stdClass::class);
    }
}
