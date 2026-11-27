<?php

namespace Connectato\PrestaShop\Pickup\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Carriers\DeliveryOptions;
use Connectato\PrestaShop\Hook\HookHandler;
use Connectato\PrestaShop\Pickup\CartChoices;
use Connectato\PrestaShop\Pickup\LastPoints;
use Connectato\PrestaShop\Pickup\OrderDeliveries;

/**
 * `actionValidateOrder`: every order whose carrier is one of the module's,
 * placed by the checkout, the back office or the Webservice (all go through
 * PaymentModule::validateOrder, A9), gets its delivery row: the option and,
 * for a pickup option, the point kept for its cart and option, which also
 * becomes the customer's last point. One call per order (PrestaShop 8
 * splits a cart into one order per carrier). Never in the order's way: a
 * failure is logged, the order goes on.
 */
final class CopyChoiceToOrder implements HookHandler
{
    /** @var DeliveryOptions */
    private $options;

    /** @var CartChoices */
    private $choices;

    /** @var LastPoints */
    private $lastPoints;

    /** @var OrderDeliveries */
    private $deliveries;

    public function __construct(DeliveryOptions $options, CartChoices $choices, LastPoints $lastPoints, OrderDeliveries $deliveries)
    {
        $this->options = $options;
        $this->choices = $choices;
        $this->lastPoints = $lastPoints;
        $this->deliveries = $deliveries;
    }

    public function handle(array $params)
    {
        $order = isset($params['order']) ? $params['order'] : null;
        if (!$order instanceof \Order) {
            return null;
        }

        try {
            $option = $this->options->ofCarrier((int) $order->id_carrier);
            if ($option === null) {
                return null;
            }

            $point = $option->isPickupPoint() ? $this->choices->of((int) $order->id_cart, $option->id()) : null;
            $this->deliveries->record($order, $option, $point);

            if ($point !== null) {
                $this->lastPoints->remember((int) $order->id_customer, $point->ref());
            }
        } catch (\Exception $exception) {
            \PrestaShopLogger::addLog('Connectato: the delivery of the order ' . (int) $order->id . ' was not saved: ' . $exception->getMessage(), 3, null, 'Order', (int) $order->id, true);
        }

        return null;
    }
}
