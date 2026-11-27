<?php

namespace Connectato\PrestaShop\Status\Check;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Admin\PageContext;
use Connectato\PrestaShop\Connection\WebserviceAccess;
use Connectato\PrestaShop\Status\Admin\StatusPanel;
use Connectato\PrestaShop\Status\Check;
use Connectato\PrestaShop\Status\CheckedShop;
use Connectato\PrestaShop\Status\CheckResult;
use Connectato\PrestaShop\Status\ModuleWebserviceKey;

/**
 * The module's Webservice key as PrestaShop holds it: still there, active,
 * on this shop, and with every permission Connectato uses (some upgrades
 * lose a module's resource from a key).
 */
final class WebserviceKeyCheck implements Check
{
    public const MISSING = 'missing';

    public const INACTIVE = 'inactive';

    public const OTHER_SHOP = 'other_shop';

    public const PERMISSIONS = 'permissions';

    public const WORKS = 'works';

    /** @var ModuleWebserviceKey */
    private $keys;

    public function __construct(ModuleWebserviceKey $keys)
    {
        $this->keys = $keys;
    }

    public function run(CheckedShop $shop)
    {
        $account = $this->keys->find($shop->shopId());

        if ($account === null) {
            return CheckResult::failed(self::MISSING);
        }

        if (!$account->active) {
            return CheckResult::failed(self::INACTIVE);
        }

        // The Webservice refuses a key on a shop it is not associated with (code 132).
        if (!$account->isAssociatedToShop($shop->shopId())) {
            return CheckResult::failed(self::OTHER_SHOP);
        }

        $missing = $this->missing(\WebserviceKey::getPermissionForAccount((string) $account->key));

        return $missing === []
            ? CheckResult::ok(self::WORKS)
            : CheckResult::failed(self::PERMISSIONS, ['%missing%' => implode(', ', $missing)]);
    }

    public function describe(CheckResult $result, PageContext $page)
    {
        switch ($result->reason()) {
            case self::WORKS:
                return $page->trans('The Webservice key for Connectato is active and holds every permission Connectato uses.', [], StatusPanel::DOMAIN);
            case self::MISSING:
                return $page->trans('The Webservice key for Connectato no longer exists.', [], StatusPanel::DOMAIN);
            case self::INACTIVE:
                return $page->trans('The Webservice key for Connectato is disabled.', [], StatusPanel::DOMAIN);
            case self::OTHER_SHOP:
                return $page->trans('The Webservice key for Connectato is not associated with this shop.', [], StatusPanel::DOMAIN);
            default:
                return $page->trans('The Webservice key for Connectato is missing permissions: %missing%.', $result->parameters(), StatusPanel::DOMAIN);
        }
    }

    /**
     * @param mixed $stored resource => methods, as WebserviceKey reads them
     *
     * @return list<string> as `order_carriers (PATCH)`
     */
    private function missing($stored)
    {
        $missing = [];

        foreach (WebserviceAccess::PERMISSIONS as $resource => $methods) {
            $held = is_array($stored) && isset($stored[$resource]) && is_array($stored[$resource]) ? $stored[$resource] : [];
            $lacking = [];
            foreach ($methods as $method) {
                if (!in_array($method, $held, true)) {
                    $lacking[] = $method;
                }
            }

            if ($lacking !== []) {
                $missing[] = $resource . ' (' . implode(', ', $lacking) . ')';
            }
        }

        return $missing;
    }
}
