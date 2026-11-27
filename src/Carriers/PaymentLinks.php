<?php

namespace Connectato\PrestaShop\Carriers;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Which payment modules a new carrier of ours takes: every one the shop
 * offers, as a carrier made in the back office takes. PrestaShop's own
 * `Carrier::add` links those of `Module::getPaymentModules()`, which outside
 * the back office (Connectato's call, a cron) keeps only those of the
 * request's cart country and customer: none, so the checkout would offer no
 * payment with our carrier (8.0.5 and 9.2.1 `classes/Carrier.php`, `add`).
 */
final class PaymentLinks
{
    /**
     * Links the carrier's reference, in the shop, to each payment module
     * hooked there; the links it has already stay as they are.
     *
     * @param int $carrierReference
     * @param int $shopId
     *
     * @return void
     */
    public function linkAll($carrierReference, $shopId)
    {
        $hook = \Db::getInstance()->getValue('SELECT `id_hook` FROM `' . _DB_PREFIX_ . "hook` WHERE `name` = 'paymentOptions'", false) ? 'paymentOptions' : 'Payment';

        $modules = Rows::of(\Db::getInstance()->executeS(
            'SELECT DISTINCT hm.`id_module`
            FROM `' . _DB_PREFIX_ . 'hook_module` hm
            INNER JOIN `' . _DB_PREFIX_ . 'hook` h ON h.`id_hook` = hm.`id_hook`
            INNER JOIN `' . _DB_PREFIX_ . 'module_shop` ms ON ms.`id_module` = hm.`id_module` AND ms.`id_shop` = ' . (int) $shopId . '
            WHERE h.`name` = \'' . pSQL($hook) . '\' AND hm.`id_shop` = ' . (int) $shopId
        ));

        foreach (Rows::ints($modules, 'id_module') as $moduleId) {
            \Db::getInstance()->insert('module_carrier', [
                'id_module' => $moduleId,
                'id_shop' => (int) $shopId,
                'id_reference' => (int) $carrierReference,
            ], false, true, \Db::INSERT_IGNORE);
        }
    }
}
