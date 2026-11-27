<?php

namespace Connectato\PrestaShop\Display\Mail;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Display\OrderDeliveries;
use Connectato\PrestaShop\Display\OrderDelivery;

/**
 * The delivery in an email about an order, in the email's language, as
 * template variables, each in an HTML and a text form (an email has both
 * parts, filled from the same variables):
 *
 * - `{connectato_delivery_html}` / `_txt`: the option's name and, for a
 *   pickup point, the point; the shipped email shows these;
 * - `{connectato_pickup_point_html}` / `_txt`: the point alone, for a place
 *   that names the option already (the order confirmation's carrier).
 *
 * Each starts with its own line break, so it reads after the text it
 * follows, and is empty when the order is not delivered through Connectato.
 */
final class MailBlocks
{
    public const DOMAIN = 'Modules.Connectato.Display';

    public const DELIVERY_HTML = '{connectato_delivery_html}';

    public const DELIVERY_TXT = '{connectato_delivery_txt}';

    public const POINT_HTML = '{connectato_pickup_point_html}';

    public const POINT_TXT = '{connectato_pickup_point_txt}';

    public const VARIABLES = [self::DELIVERY_HTML, self::DELIVERY_TXT, self::POINT_HTML, self::POINT_TXT];

    /** As the core templates set a label (`<span class="label">`), inline: mail clients drop style sheets. */
    private const LABEL = '<span style="font-weight: 700;">%s</span> %s';

    /** @var OrderDeliveries */
    private $deliveries;

    /** @var array<string, \PrestaShopBundle\Translation\TranslatorComponent> by locale */
    private $translators = [];

    public function __construct(OrderDeliveries $deliveries)
    {
        $this->deliveries = $deliveries;
    }

    /**
     * @param mixed $orderId the email's `{id_order}`, when it is about an order
     * @param int $languageId the email's language
     *
     * @return array<string, string> every one of VARIABLES
     */
    public function variables($orderId, $languageId)
    {
        $variables = array_fill_keys(self::VARIABLES, '');
        $delivery = is_numeric($orderId) && (int) $orderId > 0 ? $this->deliveries->ofOrderId((int) $orderId) : null;

        if ($delivery === null || $delivery->optionName() === '') {
            return $variables;
        }

        $locale = $this->locale($languageId);
        $deliveryLabel = $this->trans('Delivery:', $locale);
        $variables[self::DELIVERY_HTML] = '<br><br>' . sprintf(self::LABEL, $this->html($deliveryLabel), $this->html($delivery->optionName()));
        $variables[self::DELIVERY_TXT] = "\n\n" . $deliveryLabel . ' ' . $delivery->optionName();

        $point = $this->pointLine($delivery);
        if ($point !== '') {
            $pointLabel = $this->trans('Pickup point:', $locale);
            $variables[self::POINT_HTML] = '<br>' . sprintf(self::LABEL, $this->html($pointLabel), $this->html($point));
            $variables[self::POINT_TXT] = "\n" . $pointLabel . ' ' . $point;
            $variables[self::DELIVERY_HTML] .= $variables[self::POINT_HTML];
            $variables[self::DELIVERY_TXT] .= $variables[self::POINT_TXT];
        }

        return $variables;
    }

    /**
     * @return string the point's name and place, empty when there is none
     */
    private function pointLine(OrderDelivery $delivery)
    {
        $point = $delivery->point();

        if ($point === null) {
            return '';
        }

        return $point->place() === '' ? $point->name() : $point->name() . ', ' . $point->place();
    }

    /**
     * @param string $text
     *
     * @return string
     */
    private function html($text)
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * @param int $languageId
     *
     * @return string the language's locale, empty when unknown
     */
    private function locale($languageId)
    {
        $language = new \Language((int) $languageId);

        return \Validate::isLoadedObject($language) ? (string) $language->locale : '';
    }

    /**
     * @param string $text
     * @param string $locale
     *
     * @return string
     */
    private function trans($text, $locale)
    {
        $context = \Context::getContext();

        if ($locale === '' || $context === null) {
            return $text;
        }

        if (!isset($this->translators[$locale])) {
            $this->translators[$locale] = $context->getTranslatorFromLocale($locale);
        }

        return (string) $this->translators[$locale]->trans($text, [], self::DOMAIN, $locale);
    }
}
