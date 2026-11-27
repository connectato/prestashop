<?php

namespace Connectato\PrestaShop\Pickup\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Hook\HookHandler;
use Connectato\PrestaShop\Pickup\PersonalData;

/**
 * `actionDeleteGDPRCustomer`: psgdpr's deletion of a customer (their
 * account cast to an array, or only an email), before it deletes the
 * account: the module's own rows about them go, the orders' rows stay with
 * the orders.
 */
final class DeletePersonalData implements HookHandler
{
    /** @var PersonalData */
    private $data;

    public function __construct(PersonalData $data)
    {
        $this->data = $data;
    }

    public function handle(array $params)
    {
        return (string) json_encode($this->data->delete($params));
    }
}
