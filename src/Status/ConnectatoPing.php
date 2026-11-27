<?php

namespace Connectato\PrestaShop\Status;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Api\ConnectatoApi;
use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Connection\Connection;

/**
 * The signed ping to Connectato, made once per page: whether Connectato
 * knows the shop, and the latest release it names on its answer.
 */
final class ConnectatoPing
{
    /** @var ConnectatoApi */
    private $api;

    /** @var array<string, Response> by store id */
    private $answers = [];

    public function __construct(ConnectatoApi $api)
    {
        $this->api = $api;
    }

    /**
     * @return Response
     */
    public function answer(Connection $connection)
    {
        $store = $connection->storeId();

        if (!isset($this->answers[$store])) {
            $this->answers[$store] = $this->api->ping($connection);
        }

        return $this->answers[$store];
    }
}
