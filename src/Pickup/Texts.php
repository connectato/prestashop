<?php

namespace Connectato\PrestaShop\Pickup;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * What the buyer and the merchant read from this area, in the request's
 * language (`Modules.Connectato.Pickup`, Romanian in the module's
 * catalogue). Each says only what is wrong.
 */
final class Texts
{
    public const DOMAIN = 'Modules.Connectato.Pickup';

    /**
     * @return string
     */
    public function noPoint()
    {
        return (string) $this->translator()->trans('No pickup point is chosen.', [], self::DOMAIN);
    }

    /**
     * @return string
     */
    public function invalidPoint()
    {
        return (string) $this->translator()->trans('The pickup point is not valid for this delivery.', [], self::DOMAIN);
    }

    /**
     * @return string
     */
    public function notSaved()
    {
        return (string) $this->translator()->trans('The pickup point could not be saved.', [], self::DOMAIN);
    }

    /**
     * @return string
     */
    public function mapUnavailable()
    {
        return (string) $this->translator()->trans('The pickup point map could not be loaded.', [], self::DOMAIN);
    }

    /**
     * @return string psgdpr's export of a customer the module keeps nothing of
     */
    public function nothingKept()
    {
        return (string) $this->translator()->trans('No pickup point is kept for this customer.', [], self::DOMAIN);
    }

    /**
     * @return \PrestaShopBundle\Translation\TranslatorComponent
     */
    private function translator()
    {
        $context = \Context::getContext();

        if ($context === null) {
            throw new \LogicException('PrestaShop has no context.');
        }

        return $context->getTranslator();
    }
}
