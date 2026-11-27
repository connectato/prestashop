<?php

namespace Connectato\PrestaShop\Display;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Admin\ActionToken;
use Connectato\PrestaShop\Carriers\CarrierObjects;
use Connectato\PrestaShop\Carriers\DeliveryOptions;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Display\Admin\OrderPanel;
use Connectato\PrestaShop\Display\Admin\PointChange;
use Connectato\PrestaShop\Display\Front\DeliveryBlock;
use Connectato\PrestaShop\Display\Hook\AddMailVariables;
use Connectato\PrestaShop\Display\Hook\PlaceInMails;
use Connectato\PrestaShop\Display\Hook\ShowOnAdminOrder;
use Connectato\PrestaShop\Display\Hook\ShowOnOrderConfirmation;
use Connectato\PrestaShop\Display\Hook\ShowOnOrderDetail;
use Connectato\PrestaShop\Display\Mail\MailBlocks;
use Connectato\PrestaShop\Display\Mail\MailPlacement;
use Connectato\PrestaShop\Events\OrderEvents;
use Connectato\PrestaShop\Support\BaseFeature;
use Connectato\PrestaShop\Support\Container;

/**
 * Where the buyer and the merchant see an order's delivery (design 2.7):
 * the option and the pickup point on the order confirmation, the order in
 * the buyer's account and PrestaShop's order emails; a panel on the order's
 * back office page, where an employee who may edit orders changes the
 * point on the map (controllers/admin/AdminConnectatoDeliveryController,
 * its hidden tab registered by PrestaShop's module manager on install, as
 * for any module's admin controller). Everything read from what the shop
 * keeps.
 */
final class DisplayFeature extends BaseFeature
{
    public function services(\Module $module)
    {
        return [
            OrderDeliveries::class => static function (Container $container) {
                return new OrderDeliveries($container->get(DeliveryOptions::class), $container->get(CarrierObjects::class));
            },
            DeliveryBlock::class => static function (Container $container) use ($module) {
                return new DeliveryBlock($module, $container->get(OrderDeliveries::class));
            },
            ShowOnOrderConfirmation::class => static function (Container $container) {
                return new ShowOnOrderConfirmation($container->get(DeliveryBlock::class));
            },
            ShowOnOrderDetail::class => static function (Container $container) {
                return new ShowOnOrderDetail($container->get(DeliveryBlock::class));
            },
            MailBlocks::class => static function (Container $container) {
                return new MailBlocks($container->get(OrderDeliveries::class));
            },
            MailPlacement::class => static function () {
                return new MailPlacement();
            },
            AddMailVariables::class => static function (Container $container) {
                return new AddMailVariables($container->get(MailBlocks::class));
            },
            PlaceInMails::class => static function (Container $container) {
                return new PlaceInMails($container->get(MailPlacement::class));
            },
            PointChange::class => static function (Container $container) {
                return new PointChange($container->get(OrderDeliveries::class), $container->get(ActionToken::class), $container->get(OrderEvents::class), $container->get(ShopSettings::class));
            },
            OrderPanel::class => static function (Container $container) use ($module) {
                return new OrderPanel(
                    $module,
                    $container->get(OrderDeliveries::class),
                    $container->get(DeliveryOptions::class),
                    $container->get(ShopSettings::class),
                    $container->get(ActionToken::class)
                );
            },
            ShowOnAdminOrder::class => static function (Container $container) {
                return new ShowOnAdminOrder($container->get(OrderPanel::class));
            },
        ];
    }

    public function hooks()
    {
        return [
            'displayOrderConfirmation' => ShowOnOrderConfirmation::class,
            'displayOrderDetail' => ShowOnOrderDetail::class,
            'actionEmailAddAfterContent' => PlaceInMails::class,
            'actionGetExtraMailTemplateVars' => AddMailVariables::class,
            'displayAdminOrderMain' => ShowOnAdminOrder::class,
        ];
    }
}
