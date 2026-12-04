<?php

namespace Connectato\PrestaShop\Pickup;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Carriers\DeliveryOption;
use Connectato\PrestaShop\Carriers\DeliveryOptions;

/**
 * A buyer's choice of point for one of the shop's pickup options, kept for
 * their cart: the option must be one of the shop's, to a pickup point, and
 * the point well formed and of one of the option's couriers. The option
 * need not be the cart's carrier yet (the buyer may pick before the
 * checkout saved the radio's change): the step and the order read the
 * choice of the option they deliver with.
 */
final class PointChoices
{
    public const SAVED = 'saved';

    public const UNKNOWN_OPTION = 'unknown_option';

    public const INVALID_POINT = 'invalid_point';

    /** @var DeliveryOptions */
    private $options;

    /** @var CartChoices */
    private $choices;

    public function __construct(DeliveryOptions $options, CartChoices $choices)
    {
        $this->options = $options;
        $this->choices = $choices;
    }

    /**
     * @param string $optionId
     * @param mixed $payload the point as the browser sent it
     *
     * @return string one of the constants
     */
    public function choose(\Cart $cart, $optionId, $payload)
    {
        $option = $this->pickupOption((int) $cart->id_shop, $optionId);
        if ($option === null) {
            return self::UNKNOWN_OPTION;
        }

        $point = Point::fromPayload($payload);
        if ($point === null || !in_array($point->carrier(), $option->pointCarrierCodes(), true)) {
            return self::INVALID_POINT;
        }

        $this->choices->save((int) $cart->id, $option->id(), $point);

        return self::SAVED;
    }

    /**
     * The point held before is out of the option's reach now (the map said so).
     *
     * @param string $optionId
     *
     * @return string SAVED or UNKNOWN_OPTION
     */
    public function clear(\Cart $cart, $optionId)
    {
        $option = $this->pickupOption((int) $cart->id_shop, $optionId);
        if ($option === null) {
            return self::UNKNOWN_OPTION;
        }

        $this->choices->forget((int) $cart->id, $option->id());

        return self::SAVED;
    }

    /**
     * @param int $shopId
     * @param string $optionId
     *
     * @return DeliveryOption|null
     */
    private function pickupOption($shopId, $optionId)
    {
        foreach ($this->options->ofShop($shopId) as $option) {
            if ($option->id() === $optionId && $option->isPickupPoint()) {
                return $option;
            }
        }

        return null;
    }
}
