<?php

namespace Connectato\PrestaShop\Pickup;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Carriers\DeliveryOption;
use Connectato\PrestaShop\Carriers\DeliveryOptions;

/**
 * What the map's box under a pickup option holds (the widget's element and
 * its attributes, the module's front controller and token), read from what
 * is stored: no network call while the checkout renders. The point shown
 * first is the one kept for the cart's option, else the customer's last.
 */
final class MapBox
{
    /** The widget's limits on what the shop passes (its page request). */
    public const NEAR_SIZE = 100;

    public const POINT_SIZE = 160;

    public const PRICE_SIZE = 40;

    /** The map's languages; another shows the map in its default. */
    public const LOCALES = ['ro', 'en'];

    /** @var DeliveryOptions */
    private $options;

    /** @var CartChoices */
    private $choices;

    /** @var LastPoints */
    private $lastPoints;

    /** @var ChoiceToken */
    private $token;

    public function __construct(DeliveryOptions $options, CartChoices $choices, LastPoints $lastPoints, ChoiceToken $token)
    {
        $this->options = $options;
        $this->choices = $choices;
        $this->lastPoints = $lastPoints;
        $this->token = $token;
    }

    /**
     * @param string $saveUrl the module's front controller
     * @param string|null $price the option's price as the checkout shows it
     * @param string $language the shop language's ISO code
     *
     * @return array{option: string, field: string, key: string, point: string, near: string, price: string, locale: string, save_url: string, token: string}|null null when the shop has no map (Connectato gave none)
     */
    public function of(DeliveryOption $option, \Cart $cart, $saveUrl, $price, $language)
    {
        $map = $this->options->pickupMap((int) $cart->id_shop);
        if ($map === null) {
            return null;
        }

        $chosen = $this->choices->of((int) $cart->id, $option->id());
        $point = $chosen !== null ? $chosen->ref() : $this->lastPoints->of((int) $cart->id_customer);

        return [
            'option' => $option->id(),
            'field' => PointRequirement::FIELD . '[' . $option->id() . ']',
            'key' => $map->key(),
            'point' => $point !== null && \Tools::strlen($point) <= self::POINT_SIZE ? $point : '',
            'near' => $this->near($cart),
            'price' => is_string($price) && \Tools::strlen($price) <= self::PRICE_SIZE ? $price : '',
            'locale' => in_array($language, self::LOCALES, true) ? $language : '',
            'save_url' => $saveUrl,
            'token' => $this->token->of((int) $cart->id_shop, (int) $cart->id),
        ];
    }

    /**
     * Where the map opens: the delivery address's town.
     *
     * @return string
     */
    private function near(\Cart $cart)
    {
        if ((int) $cart->id_address_delivery <= 0) {
            return '';
        }

        $address = new \Address((int) $cart->id_address_delivery);
        $city = trim((string) $address->city);

        return \Tools::strlen($city) <= self::NEAR_SIZE ? $city : '';
    }
}
