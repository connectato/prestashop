<?php

namespace Connectato\PrestaShop\Pickup\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Carriers\DeliveryOptions;
use Connectato\PrestaShop\Hook\HookHandler;
use Connectato\PrestaShop\Pickup\MapBox;
use Connectato\PrestaShop\Pickup\Texts;

/**
 * `displayCarrierExtraContent`: the map's box under a pickup option, in the
 * delivery step's form on Classic and Hummingbird alike (both themes draw
 * `extraContent` inside `#js-delivery`), so its hidden input goes with the
 * form. PrestaShop asks only the module named by the carrier; `carrier` is
 * the presented carrier, or the Carrier object cast to an array under 9.x's
 * `improved_shipment` flag: both hold `id` (A1.7).
 */
final class ShowMap implements HookHandler
{
    public const TEMPLATE = 'module:connectato/views/templates/hook/pickup-map.tpl';

    /** @var DeliveryOptions */
    private $options;

    /** @var MapBox */
    private $box;

    /** @var Texts */
    private $texts;

    /** @var \Module */
    private $module;

    /** @var string */
    private $moduleName;

    /**
     * @param string $moduleName
     */
    public function __construct(DeliveryOptions $options, MapBox $box, Texts $texts, \Module $module, $moduleName)
    {
        $this->options = $options;
        $this->box = $box;
        $this->texts = $texts;
        $this->module = $module;
        $this->moduleName = $moduleName;
    }

    public function handle(array $params)
    {
        $carrier = isset($params['carrier']) && is_array($params['carrier']) ? $params['carrier'] : [];
        $option = isset($carrier['id']) && is_numeric($carrier['id']) ? $this->options->ofCarrier((int) $carrier['id']) : null;
        $context = \Context::getContext();

        if ($option === null || !$option->isPickupPoint() || $context === null || !$context->cart instanceof \Cart || (int) $context->cart->id <= 0
            || $context->smarty === null || $context->link === null || $context->language === null) {
            return '';
        }

        $box = $this->box->of(
            $option,
            $context->cart,
            $context->link->getModuleLink($this->moduleName, 'pickup'),
            isset($carrier['price']) && is_string($carrier['price']) ? $carrier['price'] : null,
            is_string($context->language->iso_code) ? $context->language->iso_code : ''
        );

        $context->smarty->assign(['connectato_pickup' => [
            'box' => $box,
            'unavailable' => $this->texts->mapUnavailable(),
            'not_saved' => $this->texts->notSaved(),
            'no_point' => $this->texts->noPoint(),
        ]]);

        return (string) $this->module->fetch(self::TEMPLATE);
    }
}
