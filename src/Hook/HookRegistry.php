<?php

namespace Connectato\PrestaShop\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Support\Container;

/**
 * Which classes answer which hook, gathered from every feature: the list
 * the installer registers and the module dispatches through. A hook several
 * features answer runs each handler in the features' order; their answers
 * are joined: display hooks' HTML one after the other, arrays merged (the
 * Webservice's resources), otherwise the last answer given.
 */
final class HookRegistry
{
    /** @var Container */
    private $container;

    /** @var array<string, list<class-string<HookHandler>>> lowercased hook name => its handlers */
    private $handlers = [];

    /** @var list<string> */
    private $names = [];

    /**
     * @param list<array<string, class-string<HookHandler>>> $declared each feature's hook => handler
     */
    public function __construct(Container $container, array $declared)
    {
        $this->container = $container;

        foreach ($declared as $hooks) {
            foreach ($hooks as $hook => $handler) {
                // PrestaShop names a hook in whatever case it was stored.
                $key = strtolower($hook);

                if (!isset($this->handlers[$key])) {
                    $this->handlers[$key] = [];
                    $this->names[] = $hook;
                }

                $this->handlers[$key][] = $handler;
            }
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

        $answers = [];
        foreach ($this->handlers[$key] as $handler) {
            $answers[] = $this->container->get($handler)->handle($params);
        }

        return count($answers) === 1 ? $answers[0] : $this->joined($key, $answers);
    }

    /**
     * @param string $hook lowercased
     * @param list<mixed> $answers
     *
     * @return mixed
     */
    private function joined($hook, array $answers)
    {
        if (strpos($hook, 'display') === 0) {
            $html = '';
            foreach ($answers as $answer) {
                $html .= is_string($answer) ? $answer : '';
            }

            return $html;
        }

        $arrays = array_values(array_filter($answers, 'is_array'));
        if ($arrays !== []) {
            return array_merge(...$arrays);
        }

        $given = array_values(array_filter($answers, static function ($answer) {
            return $answer !== null;
        }));

        return $given === [] ? null : $given[count($given) - 1];
    }
}
