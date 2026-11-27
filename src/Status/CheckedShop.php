<?php

namespace Connectato\PrestaShop\Status;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Connection\Connection;

/**
 * The connected shop the checks look at: its id, its public address (the
 * one Connectato reads it at) and its connection.
 */
final class CheckedShop
{
    /** @var int */
    private $shopId;

    /** @var string */
    private $shopUrl;

    /** @var Connection */
    private $connection;

    /**
     * @param int $shopId
     * @param string $shopUrl as buyers reach it, as `https://shop.example/`
     */
    public function __construct($shopId, $shopUrl, Connection $connection)
    {
        $this->shopId = $shopId;
        $this->shopUrl = $shopUrl;
        $this->connection = $connection;
    }

    /**
     * @return int
     */
    public function shopId()
    {
        return $this->shopId;
    }

    /**
     * The Webservice's root under the shop's address, as Connectato calls it.
     *
     * @return string
     */
    public function apiUrl()
    {
        return rtrim($this->shopUrl, '/') . '/api/';
    }

    /**
     * @return Connection
     */
    public function connection()
    {
        return $this->connection;
    }
}
