<?php

namespace Connectato\PrestaShop\Connection;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * A shop's link to its Connectato store: the store's id (named on every
 * signed call), where order events go, and the secret both sides sign with.
 */
final class Connection
{
    /** @var string */
    private $storeId;

    /** @var string */
    private $webhookUrl;

    /** @var string */
    private $signingSecret;

    /**
     * @param string $storeId
     * @param string $webhookUrl
     * @param string $signingSecret
     */
    public function __construct($storeId, $webhookUrl, $signingSecret)
    {
        $this->storeId = $storeId;
        $this->webhookUrl = $webhookUrl;
        $this->signingSecret = $signingSecret;
    }

    /**
     * @return string
     */
    public function storeId()
    {
        return $this->storeId;
    }

    /**
     * @return string
     */
    public function webhookUrl()
    {
        return $this->webhookUrl;
    }

    /**
     * @return string
     */
    public function signingSecret()
    {
        return $this->signingSecret;
    }
}
