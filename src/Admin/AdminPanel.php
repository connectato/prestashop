<?php

namespace Connectato\PrestaShop\Admin;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * One panel of the module's configuration page, contributed by a feature.
 * Its forms post `connectato_panel` (its key) and `connectato_action`; the
 * page checks the module's own token before a panel sees a post.
 */
interface AdminPanel
{
    /**
     * @return string unique among the panels, as `connection`
     */
    public function key();

    /**
     * A form the panel posted, the token already checked. May redirect.
     *
     * @param string $action
     *
     * @return list<array{0: string, 1: string}> messages: type (success, danger, warning, info) and text
     */
    public function handle(PageContext $page, $action);

    /**
     * A plain visit, which may be a return the panel waits for (the
     * connection's way back from Connectato).
     *
     * @return list<array{0: string, 1: string}>
     */
    public function arrive(PageContext $page);

    /**
     * @return string the panel's HTML
     */
    public function render(PageContext $page);
}
