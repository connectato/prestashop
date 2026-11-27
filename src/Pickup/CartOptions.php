<?php

namespace Connectato\PrestaShop\Pickup;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Carriers\DeliveryOption;
use Connectato\PrestaShop\Carriers\DeliveryOptions;

/**
 * The module's options among the carriers a cart's delivery uses, as the
 * buyer chose them (`Cart::$delivery_option`, one key per address, each a
 * list of carrier ids: `"12,"`), read as stored: PrestaShop's own
 * `getDeliveryOption()` prices every carrier and caches per class, not per
 * cart.
 */
final class CartOptions
{
    /** @var DeliveryOptions */
    private $options;

    public function __construct(DeliveryOptions $options)
    {
        $this->options = $options;
    }

    /**
     * @return list<DeliveryOption> each once, in the order the cart names them
     */
    public function of(\Cart $cart)
    {
        $found = [];
        foreach ($this->carriers($cart) as $carrierId) {
            $option = $this->options->ofCarrier($carrierId);
            if ($option !== null) {
                $found[$option->id()] = $option;
            }
        }

        return array_values($found);
    }

    /**
     * @return list<DeliveryOption> the pickup ones
     */
    public function pickupOf(\Cart $cart)
    {
        return array_values(array_filter($this->of($cart), static function (DeliveryOption $option) {
            return $option->isPickupPoint();
        }));
    }

    /**
     * @return list<int>
     */
    private function carriers(\Cart $cart)
    {
        $chosen = is_string($cart->delivery_option) && $cart->delivery_option !== '' ? json_decode($cart->delivery_option, true) : null;
        $ids = [];

        if (is_array($chosen)) {
            foreach ($chosen as $key) {
                foreach (is_string($key) ? explode(',', $key) : [] as $id) {
                    if ((int) $id > 0) {
                        $ids[] = (int) $id;
                    }
                }
            }
        }

        if ($ids === [] && (int) $cart->id_carrier > 0) {
            $ids[] = (int) $cart->id_carrier;
        }

        return array_values(array_unique($ids));
    }
}
