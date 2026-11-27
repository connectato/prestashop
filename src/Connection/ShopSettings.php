<?php

namespace Connectato\PrestaShop\Connection;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * What the module keeps per shop, in PrestaShop's configuration: one
 * Connectato store per shop of a multistore. An empty value is no value.
 */
final class ShopSettings
{
    public const STORE_ID = 'CONNECTATO_STORE_ID';

    public const WEBHOOK_URL = 'CONNECTATO_WEBHOOK_URL';

    public const SIGNING_SECRET = 'CONNECTATO_SIGNING_SECRET';

    /** The Webservice account the module created for Connectato. */
    public const WEBSERVICE_ACCOUNT = 'CONNECTATO_WEBSERVICE_ACCOUNT';

    /** '1' when the module switched the shop's Webservice on, to switch it off again when it leaves. */
    public const WEBSERVICE_SWITCHED_ON = 'CONNECTATO_WEBSERVICE_SWITCHED_ON';

    /** The pending connect's state: its hash and when it expires. */
    public const CONNECT_STATE = 'CONNECTATO_CONNECT_STATE';

    public const KEYS = [self::STORE_ID, self::WEBHOOK_URL, self::SIGNING_SECRET, self::WEBSERVICE_ACCOUNT, self::WEBSERVICE_SWITCHED_ON, self::CONNECT_STATE];

    /**
     * @param int $shopId
     *
     * @return Connection|null
     */
    public function connection($shopId)
    {
        $storeId = $this->get(self::STORE_ID, $shopId);
        $secret = $this->get(self::SIGNING_SECRET, $shopId);

        if ($storeId === '' || $secret === '') {
            return null;
        }

        return new Connection($storeId, $this->get(self::WEBHOOK_URL, $shopId), $secret);
    }

    /**
     * @param int $shopId
     *
     * @return void
     */
    public function saveConnection($shopId, Connection $connection)
    {
        $this->set(self::STORE_ID, $connection->storeId(), $shopId);
        $this->set(self::WEBHOOK_URL, $connection->webhookUrl(), $shopId);
        $this->set(self::SIGNING_SECRET, $connection->signingSecret(), $shopId);
    }

    /**
     * @param int $shopId
     *
     * @return void
     */
    public function forgetConnection($shopId)
    {
        foreach ([self::STORE_ID, self::WEBHOOK_URL, self::SIGNING_SECRET] as $key) {
            $this->set($key, '', $shopId);
        }
    }

    /**
     * @param string $key
     * @param int $shopId
     *
     * @return string
     */
    public function get($key, $shopId)
    {
        $value = \Configuration::get($key, null, null, $shopId);

        return is_string($value) ? $value : '';
    }

    /**
     * @param string $key
     * @param string $value
     * @param int $shopId
     *
     * @return void
     */
    public function set($key, $value, $shopId)
    {
        \Configuration::updateValue($key, $value, false, null, $shopId);
    }

    /**
     * Every value of every shop: the module is leaving.
     *
     * @return void
     */
    public function deleteAll()
    {
        foreach (self::KEYS as $key) {
            \Configuration::deleteByName($key);
        }
    }
}
