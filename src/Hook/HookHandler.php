<?php

namespace Connectato\PrestaShop\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Answers one PrestaShop hook. What it returns is what PrestaShop gets back
 * (rendered HTML for a display hook, nothing for most action hooks).
 */
interface HookHandler
{
    /**
     * @param array<string, mixed> $params the hook's parameters, as PrestaShop passes them
     *
     * @return mixed
     */
    public function handle(array $params);
}
