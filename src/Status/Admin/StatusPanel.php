<?php

namespace Connectato\PrestaShop\Status\Admin;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Admin\AdminPanel;
use Connectato\PrestaShop\Admin\PageContext;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Status\Check;
use Connectato\PrestaShop\Status\CheckedShop;

/**
 * Whether everything Connectato relies on works for a connected shop: each
 * check run when the page opens, one line each. Nothing to set.
 */
final class StatusPanel implements AdminPanel
{
    public const DOMAIN = 'Modules.Connectato.Status';

    public const TEMPLATE = 'views/templates/admin/status.tpl';

    /** @var ShopSettings */
    private $settings;

    /** @var list<Check> */
    private $checks;

    /**
     * @param list<Check> $checks in the order they show
     */
    public function __construct(ShopSettings $settings, array $checks)
    {
        $this->settings = $settings;
        $this->checks = $checks;
    }

    public function key()
    {
        return 'status';
    }

    public function handle(PageContext $page, $action)
    {
        return [];
    }

    public function arrive(PageContext $page)
    {
        return [];
    }

    public function render(PageContext $page)
    {
        $connection = $this->settings->connection($page->shopId());

        if ($connection === null) {
            return '';
        }

        $shop = new CheckedShop($page->shopId(), $page->shopUrl(), $connection);
        $lines = [];
        foreach ($this->checks as $check) {
            $result = $check->run($shop);
            $lines[] = ['state' => $result->state(), 'text' => $check->describe($result, $page)];
        }

        return $page->render(self::TEMPLATE, $this->key(), ['lines' => $lines]);
    }
}
