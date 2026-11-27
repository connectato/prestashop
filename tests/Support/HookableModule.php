<?php

namespace Connectato\PrestaShop\Tests\Support;

use Connectato\PrestaShop\Hook\Hookable;
use Connectato\PrestaShop\Support\Container;

/**
 * Stands in for the main class: hook calls on it go through Hookable.
 *
 * @method mixed hookActionValidateOrder(array<string, mixed> $params)
 */
final class HookableModule
{
    use Hookable;

    /** @var Container */
    private $container;

    public function __construct(Container $container)
    {
        $this->container = $container;
    }

    public function service($id)
    {
        return $this->container->get($id);
    }
}
