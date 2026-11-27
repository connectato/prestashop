<?php

namespace Connectato\PrestaShop\Connection;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The Webservice key Connectato reads the shop with: created on the
 * merchant's connect, never at install, for this shop only, holding exactly
 * the resources and methods Connectato uses (the list its PrestaShop driver
 * checks at connect).
 */
final class WebserviceAccess
{
    public const DESCRIPTION = 'Connectato';

    /** @var array<string, list<string>> resource => methods */
    public const PERMISSIONS = [
        'orders' => ['GET'],
        'order_states' => ['GET'],
        'order_histories' => ['GET', 'POST'],
        'order_carriers' => ['GET', 'PATCH'],
        'addresses' => ['GET'],
        'customers' => ['GET'],
        'countries' => ['GET'],
        'states' => ['GET'],
        'currencies' => ['GET'],
        'carriers' => ['GET'],
        'products' => ['GET'],
        'connectato_deliveries' => ['GET'],
    ];

    /** @var ShopSettings */
    private $settings;

    public function __construct(ShopSettings $settings)
    {
        $this->settings = $settings;
    }

    /**
     * The shop's key, created when it has none, active, with exactly our
     * permissions, the Webservice switched on for the shop.
     *
     * @param int $shopId
     *
     * @return array{key: string, created: bool}|null null when the key could not be set up whole
     */
    public function grant($shopId)
    {
        $account = $this->account($shopId);
        $created = $account === null;

        if ($account === null) {
            $account = new \WebserviceKey();
            $account->key = strtoupper(bin2hex(random_bytes(16)));
            $account->description = self::DESCRIPTION;
            $account->id_shop_list = [(int) $shopId];
        }

        $account->active = true;

        if (!$account->save()) {
            return null;
        }

        $this->settings->set(ShopSettings::WEBSERVICE_ACCOUNT, (string) $account->id, $shopId);
        if (!\Configuration::get('PS_WEBSERVICE', null, null, $shopId)) {
            \Configuration::updateValue('PS_WEBSERVICE', 1, false, null, $shopId);
            $this->settings->set(ShopSettings::WEBSERVICE_SWITCHED_ON, '1', $shopId);
        }

        $permissions = [];
        foreach (self::PERMISSIONS as $resource => $methods) {
            $permissions[$resource] = array_fill_keys($methods, 1);
        }

        if (!\WebserviceKey::setPermissionForAccount((int) $account->id, $permissions) || !$this->holdsEveryPermission((string) $account->key)) {
            if ($created) {
                $this->revoke($shopId);
            }

            return null;
        }

        return ['key' => (string) $account->key, 'created' => $created];
    }

    /**
     * Deletes the shop's key, if it still has one, and switches the
     * Webservice off again when the module switched it on and no other key
     * of the shop is active (another integration may rely on it since).
     *
     * @param int $shopId
     *
     * @return void
     */
    public function revoke($shopId)
    {
        $account = $this->account($shopId);

        if ($account !== null) {
            $account->delete();
        }

        $this->settings->set(ShopSettings::WEBSERVICE_ACCOUNT, '', $shopId);

        if ($this->settings->get(ShopSettings::WEBSERVICE_SWITCHED_ON, $shopId) === '1') {
            if (!$this->shopHasAnActiveKey($shopId)) {
                \Configuration::updateValue('PS_WEBSERVICE', 0, false, null, $shopId);
            }

            $this->settings->set(ShopSettings::WEBSERVICE_SWITCHED_ON, '', $shopId);
        }
    }

    /**
     * @param int $shopId
     *
     * @return bool
     */
    private function shopHasAnActiveKey($shopId)
    {
        return (bool) \Db::getInstance()->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . 'webservice_account` wa
            INNER JOIN `' . _DB_PREFIX_ . 'webservice_account_shop` was ON was.`id_webservice_account` = wa.`id_webservice_account`
            WHERE wa.`active` = 1 AND was.`id_shop` = ' . (int) $shopId,
            false
        );
    }

    /**
     * @param int $shopId
     *
     * @return \WebserviceKey|null
     */
    private function account($shopId)
    {
        $id = (int) $this->settings->get(ShopSettings::WEBSERVICE_ACCOUNT, $shopId);

        if ($id <= 0) {
            return null;
        }

        $account = new \WebserviceKey($id);

        return \Validate::isLoadedObject($account) ? $account : null;
    }

    /**
     * PrestaShop silently drops a resource it does not know (ours, when its
     * hook is not registered): the key is checked as stored.
     *
     * @param string $key
     *
     * @return bool
     */
    private function holdsEveryPermission($key)
    {
        $stored = \WebserviceKey::getPermissionForAccount($key);

        if (!is_array($stored)) {
            return false;
        }

        foreach (self::PERMISSIONS as $resource => $methods) {
            foreach ($methods as $method) {
                if (!isset($stored[$resource]) || !is_array($stored[$resource]) || !in_array($method, $stored[$resource], true)) {
                    return false;
                }
            }
        }

        return true;
    }
}
