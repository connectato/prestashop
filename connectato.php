<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/vendor/autoload.php';

use Connectato\PrestaShop\Admin\ConfigurationPage;
use Connectato\PrestaShop\Hook\Hookable;
use Connectato\PrestaShop\Install\Installer;
use Connectato\PrestaShop\Prices\ShippingPrices;
use Connectato\PrestaShop\Support\Container;
use Connectato\PrestaShop\Support\Features;
use Connectato\PrestaShop\Support\Services;

/**
 * The module's entry point, kept thin: PrestaShop's metadata, install and
 * uninstall, and the carrier contract. Every hook is answered by its own
 * class (Hook\HookRegistry), reached through Hookable.
 */
class Connectato extends CarrierModule
{
    use Hookable;

    /** @var int|null set by PrestaShop before it asks a carrier's price */
    public $id_carrier;

    /** @var Container|null */
    private $container;

    public function __construct()
    {
        $this->name = 'connectato';
        $this->tab = 'shipping_logistics';
        $this->version = '0.1.0';
        $this->author = 'Connectato';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => '9.99.99'];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = 'Connectato';
        $this->description = $this->trans(
            'Delivery options, the pickup point map and order sync from Connectato.',
            [],
            'Modules.Connectato.Admin'
        );
    }

    /**
     * @return bool
     */
    public function isUsingNewTranslationSystem()
    {
        return true;
    }

    /**
     * @return bool
     */
    public function install()
    {
        return parent::install() && $this->service(Installer::class)->install();
    }

    /**
     * @return bool
     */
    public function uninstall()
    {
        return $this->service(Installer::class)->uninstall() && parent::uninstall();
    }

    /**
     * The module's page in the back office.
     *
     * @return string
     */
    public function getContent()
    {
        return $this->service(ConfigurationPage::class)->render();
    }

    /**
     * The price of one of the module's carriers (`$this->id_carrier`, set
     * by PrestaShop before it asks) for the cart: the stored quote's, never
     * a network call (Prices\ShippingPrices); false hides the carrier.
     *
     * @param Cart $params
     * @param float $shipping_cost PrestaShop's range price: Connectato's amount is the whole price
     *
     * @return float|false
     */
    public function getOrderShippingCost($params, $shipping_cost)
    {
        return $this->service(ShippingPrices::class)->price($params, (int) $this->id_carrier);
    }

    /**
     * @param Cart $params
     *
     * @return float|false
     */
    public function getOrderShippingCostExternal($params)
    {
        return $this->getOrderShippingCost($params, 0.0);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    public function service($id)
    {
        if ($this->container === null) {
            $this->container = new Container(Services::factories($this, Features::all()));
        }

        return $this->container->get($id);
    }
}
