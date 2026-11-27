<?php

namespace Connectato\PrestaShop\Carriers;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The PrestaShop carriers of the module's delivery options, written the way
 * PrestaShop's own code writes them. A carrier of ours is a carrier module's
 * whose price the module gives (`shipping_external`) after PrestaShop's own
 * range check (`need_range`: without it the checkout leaves the carrier out,
 * `Carrier::getCarriersForOrder`), so it holds one weight range at no cost,
 * whose price applies above it too, in every zone; it reaches every customer
 * group and its shop. Whether the option applies to a cart is Connectato's
 * answer, never the carrier's settings.
 */
final class ShopCarriers
{
    /** The one weight range's top, in the shop's weight unit: PrestaShop's columns hold 20 digits, 6 of them decimals. */
    public const RANGE_TOP = 100000000;

    /** Out of range, the highest range applies (`range_behavior` false; `OutOfRangeBehavior::USE_HIGHEST_RANGE`, 0, on 9). */
    public const DISABLE_OUT_OF_RANGE = false;

    /** PrestaShop 8's `Validate::isCarrierName` refuses these; 9 refuses fewer. */
    public const NAME_REFUSED = '/[<>;=#{}]/u';

    public const NAME_SIZE = 64;

    /** @var string */
    private $moduleName;

    /** @var CarrierObjects */
    private $objects;

    /** @var PaymentLinks */
    private $payments;

    /** @var array<string, \PrestaShopBundle\Translation\TranslatorComponent> */
    private $translators = [];

    /**
     * @param string $moduleName the carriers' `external_module_name`
     */
    public function __construct($moduleName, CarrierObjects $objects, PaymentLinks $payments)
    {
        $this->moduleName = $moduleName;
        $this->objects = $objects;
        $this->payments = $payments;
    }

    /**
     * The shop's live carrier of the reference, none when it was deleted.
     *
     * @param int $carrierReference
     *
     * @return \CarrierCore|null
     */
    public function find($carrierReference)
    {
        return $this->objects->ofReference($carrierReference);
    }

    /**
     * A new carrier for the option, in its shop.
     *
     * @return \CarrierCore
     */
    public function create(DeliveryOption $option)
    {
        $carrier = $this->objects->blank();
        $this->describe($carrier, $option);
        $carrier->id_shop_list = [$option->shopId()];

        if (!$carrier->add()) {
            throw new \RuntimeException(sprintf('The carrier of %s could not be created.', $option->id()));
        }

        // Carrier::add writes the reference in the table only: a later update() of this object would write it back empty.
        $carrier->id_reference = (int) $carrier->id;
        $this->payments->linkAll((int) $carrier->id_reference, $option->shopId());

        // The range comes before the zones: each zone added then gets its price row, for every shop (Carrier::addZone).
        $this->addRange($carrier);
        $this->reach($carrier, $option->shopId());

        return $carrier;
    }

    /**
     * Brings an existing carrier back in line with its option: its name,
     * its delay text, what makes it ours, and where it reaches. What the
     * merchant sets on it otherwise (tax rule, tracking URL, logo, sizes)
     * stays.
     *
     * @return void
     */
    public function update(\CarrierCore $carrier, DeliveryOption $option)
    {
        $this->describe($carrier, $option);

        if (!$carrier->update()) {
            throw new \RuntimeException(sprintf('The carrier of %s could not be updated.', $option->id()));
        }

        if (\RangeWeight::getRanges((int) $carrier->id) === []) {
            $this->addRange($carrier);
        }

        $this->reach($carrier, $option->shopId());
    }

    /**
     * Deletes the carrier as PrestaShop 9 does (`Carrier::delete`): a carrier
     * an order names is only marked deleted, so the order keeps it; one
     * no order names goes.
     *
     * @return void
     */
    public function remove(\CarrierCore $carrier)
    {
        $removed = $carrier->isUsed()
            ? $carrier->softDelete() && \CarrierCore::cleanPositions()
            : $carrier->delete();

        if (!$removed) {
            throw new \RuntimeException(sprintf('The carrier %d could not be deleted.', (int) $carrier->id));
        }
    }

    /**
     * Takes the carrier off the checkout, kept for its option to come back.
     *
     * @return void
     */
    public function deactivate(\CarrierCore $carrier)
    {
        if (!$carrier->active) {
            return;
        }

        $carrier->active = false;

        if (!$carrier->update()) {
            throw new \RuntimeException(sprintf('The carrier %d could not be deactivated.', (int) $carrier->id));
        }
    }

    /**
     * Orders the carriers as the options are, in the places they already
     * hold among the shop's carriers: the merchant's other carriers keep
     * theirs.
     *
     * @param list<\CarrierCore> $carriers in the options' order
     *
     * @return void
     */
    public function arrange(array $carriers)
    {
        $positions = array_map(static function (\CarrierCore $carrier) {
            return (int) $carrier->position;
        }, $carriers);
        sort($positions);

        foreach ($carriers as $index => $carrier) {
            if ((int) $carrier->position !== $positions[$index]) {
                $carrier->position = $positions[$index];

                if (!$carrier->update()) {
                    throw new \RuntimeException(sprintf('The carrier %d could not be moved.', (int) $carrier->id));
                }
            }
        }
    }

    /**
     * The option's name as PrestaShop takes a carrier's.
     *
     * @param string $name
     *
     * @return string
     */
    public static function carrierName($name)
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace(self::NAME_REFUSED, '', $name)));

        if (function_exists('mb_substr')) {
            $name = mb_substr($name, 0, self::NAME_SIZE, 'UTF-8');
        } else {
            $name = substr($name, 0, self::NAME_SIZE);
        }

        return trim($name) === '' ? 'Connectato' : trim($name);
    }

    /**
     * @return void
     */
    private function describe(\CarrierCore $carrier, DeliveryOption $option)
    {
        $carrier->name = self::carrierName($option->name());
        // A field in each language (the carrier is read in none): PrestaShop 8 declares the property a string.
        $carrier->hydrate(['delay' => $this->delay($option->kind())]);
        $carrier->active = true;
        $carrier->is_module = true;
        $carrier->external_module_name = $this->moduleName;
        $carrier->shipping_external = true;
        $carrier->need_range = true;
        $carrier->shipping_method = \CarrierCore::SHIPPING_METHOD_WEIGHT;
        $carrier->range_behavior = self::DISABLE_OUT_OF_RANGE;
        $carrier->shipping_handling = false;
        $carrier->is_free = false;
    }

    /**
     * The line under the carrier's name, in each of the shop's languages.
     *
     * @param string $kind
     *
     * @return array<int, string> language id => text
     */
    private function delay($kind)
    {
        $context = \Context::getContext();
        $delay = [];

        foreach (Rows::of(\Language::getLanguages(false)) as $language) {
            $locale = Rows::string($language, 'locale');

            if ($context !== null && $locale !== '' && !isset($this->translators[$locale])) {
                $this->translators[$locale] = $context->getTranslatorFromLocale($locale);
            }

            $delay[Rows::int($language, 'id_lang')] = isset($this->translators[$locale])
                ? $this->delayText($kind, $this->translators[$locale], $locale)
                : 'Delivery';
        }

        return $delay;
    }

    /**
     * @param string $kind
     * @param \PrestaShopBundle\Translation\TranslatorComponent $translator
     * @param string $locale
     *
     * @return string
     */
    private function delayText($kind, $translator, $locale)
    {
        switch ($kind) {
            case DeliveryOption::KIND_ADDRESS:
                return (string) $translator->trans('Delivery to the address', [], 'Modules.Connectato.Carriers', $locale);
            case DeliveryOption::KIND_PICKUP_POINT:
                return (string) $translator->trans('Delivery to a pickup point', [], 'Modules.Connectato.Carriers', $locale);
            default:
                return (string) $translator->trans('Delivery', [], 'Modules.Connectato.Carriers', $locale);
        }
    }

    /**
     * @return void
     */
    private function addRange(\CarrierCore $carrier)
    {
        $range = new \RangeWeight();
        $range->id_carrier = (int) $carrier->id;
        $range->delimiter1 = 0;
        $range->delimiter2 = self::RANGE_TOP;

        if (!$range->add()) {
            throw new \RuntimeException(sprintf('The weight range of the carrier %d could not be created.', (int) $carrier->id));
        }
    }

    /**
     * Every zone, every customer group and the option's shop.
     *
     * @param int $shopId
     *
     * @return void
     */
    private function reach(\CarrierCore $carrier, $shopId)
    {
        $reached = array_flip(Rows::ints(Rows::of($carrier->getZones()), 'id_zone'));

        foreach (Rows::ints(Rows::of(\Zone::getZones(false)), 'id_zone') as $zoneId) {
            if (!isset($reached[$zoneId]) && !$carrier->addZone($zoneId)) {
                throw new \RuntimeException(sprintf('The carrier %d could not reach the zone %d.', (int) $carrier->id, $zoneId));
            }
        }

        $groups = Rows::ints(Rows::of(\Group::getGroups((int) \Configuration::get('PS_LANG_DEFAULT'))), 'id_group');

        if (!$carrier->setGroups($groups)) {
            throw new \RuntimeException(sprintf('The carrier %d could not reach the customer groups.', (int) $carrier->id));
        }

        // Read from the table: ObjectModel::isAssociatedToShop keeps its first answer for the whole request.
        $associated = (bool) \Db::getInstance()->getValue(
            'SELECT 1 FROM `' . bqSQL(_DB_PREFIX_ . 'carrier_shop') . '` WHERE `id_carrier` = ' . (int) $carrier->id . ' AND `id_shop` = ' . (int) $shopId,
            false
        );

        if (!$associated && !$carrier->associateTo([$shopId])) {
            throw new \RuntimeException(sprintf('The carrier %d could not be added to the shop %d.', (int) $carrier->id, $shopId));
        }
    }
}
