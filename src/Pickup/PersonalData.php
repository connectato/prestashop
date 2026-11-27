<?php

namespace Connectato\PrestaShop\Pickup;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Carriers\Rows;
use Connectato\PrestaShop\Delivery\Entity\ConnectatoDelivery;

/**
 * What the module keeps about a customer, for psgdpr (design 2.9): their
 * last point, the points chosen in their carts, and the points of their
 * orders (exported only: the order is kept, as PrestaShop keeps it).
 * psgdpr names the customer by their account (`id`) or only by an email.
 * PrestaShop's own data is never touched.
 */
final class PersonalData
{
    /** @var CartChoices */
    private $choices;

    /** @var LastPoints */
    private $lastPoints;

    public function __construct(CartChoices $choices, LastPoints $lastPoints)
    {
        $this->choices = $choices;
        $this->lastPoints = $lastPoints;
    }

    /**
     * @param array<mixed> $customer as psgdpr passes it
     *
     * @return list<array<string, mixed>> flat rows, as psgdpr lists them
     */
    public function export(array $customer)
    {
        $rows = [];

        foreach ($this->customers($customer) as $customerId) {
            foreach ($this->lastPoints->rowsOf($customerId) as $row) {
                $rows[] = ['kept' => 'last_point'] + $row;
            }
            foreach ($this->choices->ofCustomer($customerId) as $row) {
                $rows[] = ['kept' => 'cart_choice'] + $row;
            }
            foreach ($this->orderPoints($customerId) as $row) {
                $rows[] = ['kept' => 'order_point'] + $row;
            }
        }

        return $rows;
    }

    /**
     * @param array<mixed> $customer as psgdpr passes it
     *
     * @return bool
     */
    public function delete(array $customer)
    {
        $deleted = true;

        foreach ($this->customers($customer) as $customerId) {
            $deleted = $this->lastPoints->forget($customerId) && $deleted;
            $deleted = $this->choices->forgetCustomer($customerId) && $deleted;
        }

        return $deleted;
    }

    /**
     * The customer's account, or every account of the email psgdpr names.
     *
     * @param array<mixed> $customer
     *
     * @return list<int>
     */
    private function customers(array $customer)
    {
        if (isset($customer['id']) && is_numeric($customer['id']) && (int) $customer['id'] > 0) {
            return [(int) $customer['id']];
        }

        if (!isset($customer['email']) || !is_string($customer['email']) || !\Validate::isEmail($customer['email'])) {
            return [];
        }

        return Rows::ints(Rows::of(\Customer::getCustomersByEmail($customer['email'])), 'id_customer');
    }

    /**
     * @param int $customerId
     *
     * @return list<array<string, mixed>>
     */
    private function orderPoints($customerId)
    {
        return Rows::of(\Db::getInstance()->executeS(
            'SELECT d.`id_order`, d.`option_id`, d.`point_ref`, d.`point_name`, d.`point_address`, d.`point_city`, d.`point_postal_code`, d.`point_country_code`, d.`date_add`
            FROM `' . bqSQL(_DB_PREFIX_ . ConnectatoDelivery::TABLE) . '` d
            JOIN `' . bqSQL(_DB_PREFIX_ . 'orders') . '` o ON o.`id_order` = d.`id_order`
            WHERE o.`id_customer` = ' . (int) $customerId . " AND d.`point_ref` <> '' ORDER BY d.`id_order`",
            true,
            false
        ));
    }
}
