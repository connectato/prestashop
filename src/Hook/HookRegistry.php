<?php

namespace Connectato\PrestaShop\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Support\Container;

/**
 * Which class answers which hook: the single list the installer registers
 * and the module dispatches through. A new hook is one line here, one
 * handler class and one factory in Services.
 */
final class HookRegistry
{
    /** @var array<string, class-string<HookHandler>> hook name => its handler */
    public const HANDLERS = [
        'addWebserviceResources' => Webservice\AddWebserviceResources::class,
    ];

    /** @var Container */
    private $container;

    /** @var array<string, class-string<HookHandler>> lowercased hook name => its handler */
    private $handlers = [];

    /** @var list<string> */
    private $names;

    /**
     * @param array<string, class-string<HookHandler>> $handlers
     */
    public function __construct(Container $container, array $handlers)
    {
        $this->container = $container;
        $this->names = array_keys($handlers);

        // PrestaShop names a hook in whatever case it was stored.
        foreach ($handlers as $hook => $handler) {
            $this->handlers[strtolower($hook)] = $handler;
        }
    }

    /**
     * @return list<string> the hooks the module registers
     */
    public function names()
    {
        return $this->names;
    }

    /**
     * @param string $hook
     * @param array<string, mixed> $params
     *
     * @return mixed
     */
    public function handle($hook, array $params)
    {
        $key = strtolower($hook);

        if (!isset($this->handlers[$key])) {
            throw new \BadMethodCallException(sprintf('The hook "%s" has no handler.', $hook));
        }

        return $this->container->get($this->handlers[$key])->handle($params);
    }
}
