<?php

namespace Connectato\PrestaShop\Support;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The module's own service container: one factory per service, each built
 * once, on first use. PrestaShop's Symfony container is never used, so the
 * same code runs in the front office, the back office and the Webservice of
 * every supported version.
 */
final class Container
{
    /** @var array<string, callable(Container): object> */
    private $factories;

    /** @var array<string, object> */
    private $instances = [];

    /**
     * @param array<string, callable(Container): object> $factories
     */
    public function __construct(array $factories)
    {
        $this->factories = $factories;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    public function get($id)
    {
        if (!isset($this->instances[$id])) {
            if (!isset($this->factories[$id])) {
                throw new \LogicException(sprintf('No service "%s" is registered.', $id));
            }

            $this->instances[$id] = ($this->factories[$id])($this);
        }

        /** @var T $service */
        $service = $this->instances[$id];

        return $service;
    }
}
