<?php

namespace Connectato\PrestaShop\Pickup;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Carriers\DeliveryOptions;
use Connectato\PrestaShop\Pickup\Hook\AddMapAssets;
use Connectato\PrestaShop\Pickup\Hook\CopyChoiceToOrder;
use Connectato\PrestaShop\Pickup\Hook\DeletePersonalData;
use Connectato\PrestaShop\Pickup\Hook\ExportPersonalData;
use Connectato\PrestaShop\Pickup\Hook\HideCashOnDelivery;
use Connectato\PrestaShop\Pickup\Hook\RequirePointAtOrder;
use Connectato\PrestaShop\Pickup\Hook\RequirePointAtStep;
use Connectato\PrestaShop\Pickup\Hook\ShowMap;
use Connectato\PrestaShop\Support\BaseFeature;
use Connectato\PrestaShop\Support\Container;

/**
 * The pickup point map and the point (design 2.4, 2.5, 2.9): Connectato's
 * map under each pickup option at the checkout, the point the buyer picks
 * kept per cart and option by the module's front controller, no delivery
 * step or order (9.x) to a pickup option without one, the point copied to
 * the order's delivery row, cash on delivery hidden at a point without
 * cash, the customer's own data for psgdpr.
 */
final class PickupFeature extends BaseFeature
{
    public function services(\Module $module)
    {
        return [
            CartChoices::class => static function () {
                return new CartChoices();
            },
            LastPoints::class => static function () {
                return new LastPoints();
            },
            CartOptions::class => static function (Container $container) {
                return new CartOptions($container->get(DeliveryOptions::class));
            },
            ChoiceToken::class => static function () {
                return new ChoiceToken(_COOKIE_KEY_);
            },
            Texts::class => static function () {
                return new Texts();
            },
            PointChoices::class => static function (Container $container) {
                return new PointChoices($container->get(DeliveryOptions::class), $container->get(CartChoices::class));
            },
            PointRequirement::class => static function (Container $container) {
                return new PointRequirement($container->get(CartOptions::class), $container->get(CartChoices::class));
            },
            MapBox::class => static function (Container $container) {
                return new MapBox($container->get(DeliveryOptions::class), $container->get(CartChoices::class), $container->get(LastPoints::class), $container->get(ChoiceToken::class));
            },
            OrderDeliveries::class => static function () {
                return new OrderDeliveries();
            },
            PersonalData::class => static function (Container $container) {
                return new PersonalData($container->get(CartChoices::class), $container->get(LastPoints::class));
            },
            ShowMap::class => static function (Container $container) use ($module) {
                return new ShowMap($container->get(DeliveryOptions::class), $container->get(MapBox::class), $container->get(Texts::class), $module, (string) $module->name);
            },
            AddMapAssets::class => static function (Container $container) use ($module) {
                return new AddMapAssets($container->get(DeliveryOptions::class), (string) $module->name, (string) $module->version);
            },
            RequirePointAtStep::class => static function (Container $container) {
                return new RequirePointAtStep($container->get(PointRequirement::class), $container->get(Texts::class));
            },
            RequirePointAtOrder::class => static function (Container $container) {
                return new RequirePointAtOrder($container->get(PointRequirement::class), $container->get(Texts::class));
            },
            CopyChoiceToOrder::class => static function (Container $container) {
                return new CopyChoiceToOrder($container->get(DeliveryOptions::class), $container->get(CartChoices::class), $container->get(LastPoints::class), $container->get(OrderDeliveries::class));
            },
            HideCashOnDelivery::class => static function (Container $container) {
                return new HideCashOnDelivery($container->get(CartOptions::class), $container->get(CartChoices::class));
            },
            ExportPersonalData::class => static function (Container $container) {
                return new ExportPersonalData($container->get(PersonalData::class), $container->get(Texts::class));
            },
            DeletePersonalData::class => static function (Container $container) {
                return new DeletePersonalData($container->get(PersonalData::class));
            },
        ];
    }

    public function hooks()
    {
        return [
            'displayCarrierExtraContent' => ShowMap::class,
            'actionFrontControllerSetMedia' => AddMapAssets::class,
            'actionValidateStepComplete' => RequirePointAtStep::class,
            // PrestaShop 9 only; registered on 8 too, where nothing calls it.
            'actionValidateOrderBefore' => RequirePointAtOrder::class,
            'actionValidateOrder' => CopyChoiceToOrder::class,
            'actionPresentPaymentOptions' => HideCashOnDelivery::class,
            'actionExportGDPRData' => ExportPersonalData::class,
            'actionDeleteGDPRCustomer' => DeletePersonalData::class,
        ];
    }

    public function tables()
    {
        return [CartChoices::table(), LastPoints::table()];
    }
}
