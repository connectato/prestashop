<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Display\Admin\OrderPanel;
use Connectato\PrestaShop\Display\Admin\PointChange;

/**
 * Where the order page's delivery panel posts the point the map gave
 * (`ajax=1&action=updatePoint`), answering JSON: the result and, after a
 * change, the panel again. Reached through its hidden tab, which
 * PrestaShop's module manager registers on install for this file
 * (ModuleTabRegister::addUndeclaredTabs); its permission is the orders' own (getTabSlug), which PrestaShop 9
 * checks before the action and PointChange checks on every version.
 */
class AdminConnectatoDeliveryController extends ModuleAdminController
{
    /** @var Connectato */
    public $module;

    /** @var array{ok: bool, outcome: string, message: string, panel: string} */
    private $answer = ['ok' => false, 'outcome' => '', 'message' => '', 'panel' => ''];

    /**
     * The orders' permissions, not a tab of the module's own.
     *
     * @return string
     */
    public function getTabSlug()
    {
        return (string) Access::findSlugByIdTab((int) Tab::getIdFromClassName('AdminOrders'));
    }

    /**
     * @return void
     */
    public function ajaxProcessUpdatePoint()
    {
        $employee = $this->context->employee instanceof Employee ? $this->context->employee : null;
        $orderId = Tools::getValue('id_order');
        $orderId = is_numeric($orderId) ? (int) $orderId : 0;
        $result = $this->module->service(PointChange::class)->change(
            $employee,
            $orderId,
            Tools::getValue('connectato_token'),
            Tools::getValue('point'),
            time()
        );

        $this->answer = [
            'ok' => !$result->isRefused(),
            'outcome' => $result->outcome(),
            'message' => $result->message(),
            'panel' => $result->isRefused() ? '' : $this->module->service(OrderPanel::class)->render($orderId, $result->toMessage()),
        ];
    }

    /**
     * @return void
     */
    public function displayAjaxUpdatePoint()
    {
        header('Content-Type: application/json; charset=utf-8');
        $this->ajaxRender((string) json_encode($this->answer));
    }

    /**
     * No page of its own: only the action above.
     *
     * @return void
     */
    public function initContent()
    {
    }
}
