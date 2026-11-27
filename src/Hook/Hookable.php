<?php

namespace Connectato\PrestaShop\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Routes PrestaShop's `hookXxx()` calls on the module to the hook's handler,
 * so the main class declares no hook method of its own.
 */
trait Hookable
{
    /**
     * @param string $method
     * @param array<int, mixed> $arguments
     *
     * @return mixed
     */
    public function __call($method, $arguments)
    {
        if (strpos($method, 'hook') !== 0) {
            throw new \BadMethodCallException(sprintf('Call to undefined method %s::%s().', static::class, $method));
        }

        /** @var array<string, mixed> $params PrestaShop passes a hook's parameters keyed by name */
        $params = isset($arguments[0]) && is_array($arguments[0]) ? $arguments[0] : [];

        return $this->service(HookRegistry::class)->handle(substr($method, 4), $params);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    abstract public function service($id);
}
