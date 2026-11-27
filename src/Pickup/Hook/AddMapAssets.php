<?php

namespace Connectato\PrestaShop\Pickup\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Carriers\DeliveryOption;
use Connectato\PrestaShop\Carriers\DeliveryOptions;
use Connectato\PrestaShop\Hook\HookHandler;

/**
 * `actionFrontControllerSetMedia`: the map's loader (Connectato's address,
 * deferred: nothing of the checkout waits for it) and the module's own
 * script and style, on the checkout page only (`order`: PrestaShop 9.2's
 * one page checkout renders there too), and only for a shop with a map and
 * a pickup option. Never on another page (Packeta #396, B pitfalls).
 */
final class AddMapAssets implements HookHandler
{
    public const CHECKOUT = 'order';

    /** @var DeliveryOptions */
    private $options;

    /** @var string */
    private $moduleName;

    /** @var string */
    private $version;

    /**
     * @param string $moduleName
     * @param string $version the module's, against stale copies of its files
     */
    public function __construct(DeliveryOptions $options, $moduleName, $version)
    {
        $this->options = $options;
        $this->moduleName = $moduleName;
        $this->version = $version;
    }

    public function handle(array $params)
    {
        $context = \Context::getContext();
        if ($context === null || $context->shop === null) {
            return null;
        }

        $controller = $context->controller;
        if (!$controller instanceof \FrontController || $controller->php_self !== self::CHECKOUT) {
            return null;
        }

        $shopId = (int) $context->shop->id;
        $map = $this->options->pickupMap($shopId);
        $pickup = array_filter($this->options->ofShop($shopId), static function (DeliveryOption $option) {
            return $option->isPickupPoint();
        });

        if ($map === null || $pickup === []) {
            return null;
        }

        $controller->registerJavascript('connectato-pickup-map', $map->script(), ['server' => 'remote', 'attributes' => 'defer', 'position' => 'bottom']);
        $controller->registerJavascript('connectato-pickup', 'modules/' . $this->moduleName . '/views/js/pickup.js', ['position' => 'bottom', 'version' => $this->version]);
        $controller->registerStylesheet('connectato-pickup', 'modules/' . $this->moduleName . '/views/css/pickup.css', ['media' => 'all', 'version' => $this->version]);

        return null;
    }
}
