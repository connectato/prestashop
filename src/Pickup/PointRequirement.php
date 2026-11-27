<?php

namespace Connectato\PrestaShop\Pickup;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * No delivery to a pickup point without a point (design 2.5): every pickup
 * option the cart delivers with has a point kept for the cart and, when the
 * delivery form sent the map's hidden inputs, the one the buyer sees there.
 */
final class PointRequirement
{
    /** The hidden inputs' name, one per option: `connectato_pickup_point[dlo_...]`. */
    public const FIELD = 'connectato_pickup_point';

    /** @var CartOptions */
    private $cartOptions;

    /** @var CartChoices */
    private $choices;

    public function __construct(CartOptions $cartOptions, CartChoices $choices)
    {
        $this->cartOptions = $cartOptions;
        $this->choices = $choices;
    }

    /**
     * @param array<mixed>|null $request the request's parameters (the step's `request_params`), null when none were sent
     *
     * @return bool
     */
    public function isMet(\Cart $cart, $request = null)
    {
        $shown = $request !== null && isset($request[self::FIELD]) && is_array($request[self::FIELD]) ? $request[self::FIELD] : null;

        foreach ($this->cartOptions->pickupOf($cart) as $option) {
            $point = $this->choices->of((int) $cart->id, $option->id());

            if ($point === null) {
                return false;
            }

            // A form without the option's input (a checkout module drawing its own) leaves the kept choice to decide.
            if ($shown !== null && array_key_exists($option->id(), $shown) && $shown[$option->id()] !== $point->ref()) {
                return false;
            }
        }

        return true;
    }
}
