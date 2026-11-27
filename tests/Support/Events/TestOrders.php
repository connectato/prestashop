<?php

namespace Connectato\PrestaShop\Tests\Support\Events;

/**
 * Real orders placed in the shop the tests run in, through PrestaShop's own
 * `PaymentModule::validateOrder` (as the checkout, the back office and the
 * Webservice place them), and taken away after with everything they wrote:
 * their rows, their cart, the stock they took. Emails are switched off
 * meanwhile.
 */
final class TestOrders
{
    public const CUSTOMER = 2;

    public const PAYMENT_MODULE = 'ps_wirepayment';

    /** @var list<int> */
    private $orders = [];

    /** @var list<int> */
    private $carts = [];

    /** @var array<int, array<string, mixed>> stock_available rows as they were, by id */
    private $stock = [];

    /** @var string|null */
    private $mailMethod;

    /** @var array{cart: \Cart|null, customer: \Customer|null, currency: \Currency|null} the context as it was */
    private $context;

    public function __construct()
    {
        $context = $this->context();
        $this->context = ['cart' => $context->cart, 'customer' => $context->customer, 'currency' => $context->currency];

        $method = \Configuration::get('PS_MAIL_METHOD');
        $this->mailMethod = $method === false ? null : $method;
        \Configuration::updateValue('PS_MAIL_METHOD', 3);
    }

    /**
     * A cart of the demo customer holding one product in stock, its delivery
     * option the first one offered.
     *
     * @param int $shopId
     *
     * @return \Cart
     */
    public function cart($shopId)
    {
        $customer = new \Customer(self::CUSTOMER);
        $addressId = (int) \Address::getFirstCustomerAddressId(self::CUSTOMER);
        $productId = $this->productInStock($shopId);

        $cart = new \Cart();
        $cart->id_customer = (int) $customer->id;
        $cart->id_address_delivery = $addressId;
        $cart->id_address_invoice = $addressId;
        $cart->id_currency = (int) \Configuration::get('PS_CURRENCY_DEFAULT');
        $cart->id_lang = (int) \Configuration::get('PS_LANG_DEFAULT');
        $cart->id_shop = (int) $shopId;
        $cart->id_shop_group = (int) \Shop::getGroupFromShop((int) $shopId);
        $cart->secure_key = (string) $customer->secure_key;
        if (!$cart->add()) {
            throw new \RuntimeException('The cart could not be created.');
        }
        $this->carts[] = (int) $cart->id;

        // As the checkout has them: the buyer's cart, the buyer, the cart's currency.
        $context = $this->context();
        $context->cart = $cart;
        $context->customer = $customer;
        $context->currency = new \Currency((int) $cart->id_currency);

        $cart->updateQty(1, $productId);
        $options = $cart->getDeliveryOptionList();
        $first = isset($options[$addressId]) && is_array($options[$addressId]) ? array_keys($options[$addressId]) : [];
        if ($first === []) {
            throw new \RuntimeException('The demo address has no delivery option.');
        }
        $cart->setDeliveryOption([$addressId => (string) $first[0]]);
        $cart->update();

        return $cart;
    }

    /**
     * @param int $shopId
     * @param int $stateId the order's first status
     *
     * @return \Order
     */
    public function place($shopId, $stateId)
    {
        $cart = $this->cart($shopId);
        // By its core class: PHPStan on PrestaShop 9 does not read PaymentModule as one.
        /** @var \PaymentModuleCore|false $module */
        $module = \Module::getInstanceByName(self::PAYMENT_MODULE);
        if ($module === false) {
            throw new \RuntimeException(self::PAYMENT_MODULE . ' is not installed.');
        }

        $customer = new \Customer((int) $cart->id_customer);
        $module->validateOrder((int) $cart->id, $stateId, (float) $cart->getOrderTotal(true, \Cart::BOTH), 'Bank wire', null, [], null, false, (string) $customer->secure_key);
        $order = new \Order((int) $module->currentOrder);
        if (!\Validate::isLoadedObject($order)) {
            throw new \RuntimeException('The order was not placed.');
        }
        $this->orders[] = (int) $order->id;

        return $order;
    }

    /**
     * An order placed another way (the Webservice) for the same cart: taken
     * away after as well.
     *
     * @param int $cartId
     *
     * @return list<int>
     */
    public function adoptOrdersOf($cartId)
    {
        $ids = [];
        $rows = \Db::getInstance()->executeS('SELECT `id_order` FROM `' . _DB_PREFIX_ . 'orders` WHERE `id_cart` = ' . (int) $cartId, true, false);
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row) && is_numeric($row['id_order'])) {
                $ids[] = (int) $row['id_order'];
                $this->orders[] = (int) $row['id_order'];
            }
        }

        return $ids;
    }

    /**
     * @return void
     */
    public function cleanUp()
    {
        $db = \Db::getInstance();
        $p = _DB_PREFIX_;

        foreach (array_unique($this->orders) as $orderId) {
            $reference = $db->getValue('SELECT `reference` FROM `' . $p . 'orders` WHERE `id_order` = ' . $orderId, false);
            $db->execute('DELETE t FROM `' . $p . 'order_detail_tax` t JOIN `' . $p . 'order_detail` d ON d.`id_order_detail` = t.`id_order_detail` WHERE d.`id_order` = ' . $orderId);
            $db->execute('DELETE t FROM `' . $p . 'order_invoice_tax` t JOIN `' . $p . 'order_invoice` i ON i.`id_order_invoice` = t.`id_order_invoice` WHERE i.`id_order` = ' . $orderId);
            $db->execute('DELETE t FROM `' . $p . 'order_invoice_payment` t WHERE t.`id_order` = ' . $orderId);
            if (is_string($reference) && $reference !== '') {
                $db->execute('DELETE FROM `' . $p . 'order_payment` WHERE `order_reference` = \'' . pSQL($reference) . '\'');
            }
            foreach (['order_detail', 'order_history', 'order_carrier', 'order_invoice', 'order_cart_rule', 'message', 'stock_mvt', 'connectato_delivery', 'connectato_order_event', 'orders'] as $table) {
                $db->execute('DELETE FROM `' . $p . bqSQL($table) . '` WHERE `id_order` = ' . $orderId);
            }
        }

        foreach (array_unique($this->carts) as $cartId) {
            $db->execute('DELETE FROM `' . $p . 'cart_product` WHERE `id_cart` = ' . $cartId);
            $db->execute('DELETE FROM `' . $p . 'cart` WHERE `id_cart` = ' . $cartId);
        }

        foreach ($this->stock as $id => $row) {
            $db->update('stock_available', $row, '`id_stock_available` = ' . (int) $id);
        }

        if ($this->mailMethod !== null) {
            \Configuration::updateValue('PS_MAIL_METHOD', $this->mailMethod);
        }

        $context = $this->context();
        $context->cart = $this->context['cart'];
        $context->customer = $this->context['customer'];
        $context->currency = $this->context['currency'];

        $this->orders = [];
        $this->carts = [];
        $this->stock = [];
    }

    /**
     * @return \Context
     */
    private function context()
    {
        $context = \Context::getContext();
        if ($context === null) {
            throw new \LogicException('PrestaShop has no context.');
        }

        return $context;
    }

    /**
     * A product without combinations, active and in stock in the shop; its
     * stock remembered to be put back.
     *
     * @param int $shopId
     *
     * @return int
     */
    private function productInStock($shopId)
    {
        $row = \Db::getInstance()->getRow(
            'SELECT s.* FROM `' . _DB_PREFIX_ . 'stock_available` s
            JOIN `' . _DB_PREFIX_ . 'product_shop` ps ON ps.`id_product` = s.`id_product` AND ps.`id_shop` = ' . (int) $shopId . '
            WHERE s.`id_product_attribute` = 0 AND s.`quantity` > 10 AND ps.`active` = 1 AND ps.`cache_default_attribute` = 0
            AND s.`id_shop` IN (0, ' . (int) $shopId . ') ORDER BY s.`id_product`',
            false
        );
        if (!is_array($row) || !is_numeric($row['id_product']) || !is_numeric($row['id_stock_available'])) {
            throw new \RuntimeException('No product is in stock.');
        }

        if (!isset($this->stock[(int) $row['id_stock_available']])) {
            /** @var array<string, mixed> $kept */
            $kept = $row;
            unset($kept['id_stock_available']);
            $this->stock[(int) $row['id_stock_available']] = $kept;
        }

        return (int) $row['id_product'];
    }
}
