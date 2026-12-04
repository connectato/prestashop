<?php

namespace Connectato\PrestaShop\Tests\Support;

use Connectato\PrestaShop\Api\ConnectatoApi;
use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Carriers\CarrierMap;
use Connectato\PrestaShop\Carriers\CarrierObjects;
use Connectato\PrestaShop\Carriers\CarrierSync;
use Connectato\PrestaShop\Carriers\DeliveryOptions;
use Connectato\PrestaShop\Carriers\PaymentLinks;
use Connectato\PrestaShop\Carriers\PickupMaps;
use Connectato\PrestaShop\Carriers\Rows;
use Connectato\PrestaShop\Carriers\ShopCarriers;
use Connectato\PrestaShop\Connection\Connection;
use Connectato\PrestaShop\Connection\ShopSettings;
use Connectato\PrestaShop\Prices\CartQuotes;
use Connectato\PrestaShop\Support\Endpoints;

/**
 * A test of the carriers and their prices against the shop it runs in. The
 * shop may be connected for real, with its own carriers: each test starts
 * with the module's carrier, pickup map and quote rows of the shop set
 * aside (never their carriers), and puts them back after, deleting only
 * the carriers, carts, products and taxes it made.
 */
abstract class CarriersTestCase extends IntegrationTestCase
{
    public const SECRET = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';

    /** Each table's rows set aside: the shop's, or all (the quotes: a stored quote may purge any shop's). */
    public const TABLES = [CarrierMap::TABLE => 'id_shop', PickupMaps::TABLE => 'id_shop', CartQuotes::TABLE => null];

    /** @var array<string, list<array<string, mixed>>> */
    private $setAside = [];

    /** @var int|null the last carrier before the test; null until set up got that far */
    private $lastCarrierBefore;

    /** @var list<\ObjectModel> */
    private $made = [];

    protected function setUp(): void
    {
        parent::setUp();

        $last = \Db::getInstance()->getValue('SELECT MAX(`id_carrier`) FROM `' . _DB_PREFIX_ . 'carrier`', false);
        self::assertIsNumeric($last, 'The shop has no carrier to start from.');
        $this->lastCarrierBefore = (int) $last;

        foreach (self::TABLES as $table => $shopColumn) {
            $where = $this->rowsOf($table);
            $this->setAside[$table] = Rows::of(\Db::getInstance()->executeS('SELECT * FROM `' . _DB_PREFIX_ . $table . '` WHERE ' . $where));
            \Db::getInstance()->delete($table, $where);
        }
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->made) as $object) {
            $object->delete();
        }

        $this->deleteCarriersMadeSinceSetUp();

        foreach ($this->setAside as $table => $rows) {
            \Db::getInstance()->delete($table, $this->rowsOf($table));
            foreach ($rows as $row) {
                $values = [];
                foreach ($row as $column => $value) {
                    $values[$column] = $value === null ? null : pSQL((string) (is_scalar($value) ? $value : ''), true);
                }
                \Db::getInstance()->insert($table, $values, true);
            }
        }

        parent::tearDown();
    }

    /**
     * @param string $table
     *
     * @return string the WHERE of the rows the test sets aside
     */
    private function rowsOf($table)
    {
        return self::TABLES[$table] === null ? '1' : '`' . self::TABLES[$table] . '` = ' . $this->shopId();
    }

    /**
     * @template T of \ObjectModel
     *
     * @param T $object saved already
     *
     * @return T
     */
    protected function made(\ObjectModel $object)
    {
        $this->made[] = $object;

        return $object;
    }

    /**
     * @return void
     */
    protected function connect()
    {
        (new ShopSettings())->saveConnection($this->shopId(), new Connection('store-uuid', 'https://api.test/webhooks/store-uuid', self::SECRET));
    }

    /**
     * @return ConnectatoApi
     */
    protected function api(FakeTransport $transport)
    {
        return new ConnectatoApi($transport, new Endpoints('https://app.test', 'https://api.test'), $this->module->version);
    }

    /**
     * @param list<array<string, mixed>> $options
     * @param array<string, string>|null $pickupMap
     *
     * @return Response
     */
    protected function optionsAnswer(array $options, $pickupMap = ['key' => 'pmk_test', 'script' => 'https://connectato.test/widget/v1/pickup-map.js'])
    {
        $answer = ['options' => $options];
        if ($pickupMap !== null) {
            $answer['pickup_map'] = $pickupMap;
        }

        return new Response(200, (string) json_encode($answer));
    }

    /**
     * @param string $id
     * @param string $name
     * @param string $kind
     * @param string|null $fallback
     * @param string $currency
     *
     * @return array<string, mixed>
     */
    protected function option($id, $name, $kind = 'address', $fallback = '15.00', $currency = 'EUR')
    {
        $sameday = ['code' => 'sameday', 'name' => 'Sameday', 'logo' => 'https://connectato.test/images/integrations/courier/sameday.avif'];

        return [
            'id' => $id,
            'name' => $name,
            'kind' => $kind,
            'couriers' => [$sameday],
            'point_carriers' => $kind === 'pickup_point' ? [$sameday] : [],
            'fallback_amount' => $fallback,
            'currency' => $currency,
        ];
    }

    /**
     * The sync, its services fresh, against a fake Connectato.
     *
     * @return CarrierSync
     */
    protected function sync(FakeTransport $transport, ?DeliveryOptions $options = null)
    {
        return new CarrierSync(
            new ShopSettings(),
            $this->api($transport),
            new CarrierMap(),
            new PickupMaps(),
            new ShopCarriers('connectato', new CarrierObjects(), new PaymentLinks()),
            $options ?: new DeliveryOptions(new CarrierMap(), new PickupMaps())
        );
    }

    /**
     * @param string $optionId
     *
     * @return \CarrierCore
     */
    protected function carrierOf($optionId)
    {
        foreach ((new CarrierMap())->ofShop($this->shopId()) as $option) {
            if ($option->id() === $optionId) {
                $carrier = (new CarrierObjects())->ofReference($option->carrierReference());
                self::assertNotNull($carrier, $optionId . ' has no live carrier');

                return $carrier;
            }
        }

        self::fail($optionId . ' has no carrier');
    }

    /**
     * Every carrier the test made, deleted or not, with the rows PrestaShop
     * keeps beside a carrier (Carrier::delete leaves its zones, groups,
     * ranges and prices).
     *
     * @return void
     */
    private function deleteCarriersMadeSinceSetUp()
    {
        // Set up never noted where the shop's own carriers end: nothing is known to be the test's.
        if ($this->lastCarrierBefore === null) {
            return;
        }

        $made = '`id_carrier` > ' . (int) $this->lastCarrierBefore;
        $references = Rows::of(\Db::getInstance()->executeS('SELECT DISTINCT `id_reference` FROM `' . _DB_PREFIX_ . 'carrier` WHERE ' . $made . ' AND `id_reference` > ' . (int) $this->lastCarrierBefore));

        foreach (['carrier', 'carrier_lang', 'carrier_shop', 'carrier_zone', 'carrier_group', 'carrier_tax_rules_group_shop', 'range_weight', 'range_price', 'delivery', 'cart_rule_carrier'] as $table) {
            \Db::getInstance()->delete($table, $made);
        }

        $ids = [];
        foreach ($references as $row) {
            $ids[] = (int) (is_numeric($row['id_reference']) ? $row['id_reference'] : 0);
        }
        if ($ids !== []) {
            // Only the payment links of carriers the test made, whose references began with them.
            \Db::getInstance()->delete('module_carrier', '`id_reference` IN (' . implode(',', $ids) . ')');
        }

        \CarrierCore::cleanPositions();
    }
}
