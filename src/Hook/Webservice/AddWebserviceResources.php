<?php

namespace Connectato\PrestaShop\Hook\Webservice;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Delivery\Entity\ConnectatoDelivery;
use Connectato\PrestaShop\Hook\HookHandler;

/**
 * Adds `connectato_deliveries` to the shop's Webservice, read only: how
 * Connectato reads each order's delivery option and point.
 */
final class AddWebserviceResources implements HookHandler
{
    public function handle(array $params)
    {
        return [
            ConnectatoDelivery::RESOURCE => [
                'description' => 'Connectato: the delivery option and pickup point of each order',
                'class' => ConnectatoDelivery::class,
                'forbidden_method' => ['PUT', 'POST', 'PATCH', 'DELETE'],
            ],
        ];
    }
}
