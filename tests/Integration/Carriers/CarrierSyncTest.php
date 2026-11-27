<?php

namespace Connectato\PrestaShop\Tests\Integration\Carriers;

use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Carriers\CarrierMap;
use Connectato\PrestaShop\Carriers\CarrierObjects;
use Connectato\PrestaShop\Carriers\DeliveryOptions;
use Connectato\PrestaShop\Carriers\PickupMaps;
use Connectato\PrestaShop\Carriers\Rows;
use Connectato\PrestaShop\Carriers\ShopCarriers;
use Connectato\PrestaShop\Tests\Support\CarriersTestCase;
use Connectato\PrestaShop\Tests\Support\FakeTransport;

final class CarrierSyncTest extends CarriersTestCase
{
    public function testMakesOneCarrierModuleCarrierPerOptionReachingEveryZoneGroupAndTheShop(): void
    {
        $this->connect();
        $transport = new FakeTransport($this->optionsAnswer([
            $this->option('dlo_door', 'Curier la ușă'),
            $this->option('dlo_box', 'Easybox', 'pickup_point', null),
        ]));

        $this->sync($transport)->sync($this->shopId());

        self::assertCount(1, $transport->requests);
        self::assertSame('GET', $transport->requests[0]['method']);
        self::assertSame('https://api.test/plugin/v1/delivery-options', $transport->requests[0]['url']);
        self::assertSame('store-uuid', $transport->requests[0]['headers']['Connectato-Store']);
        self::assertStringStartsWith('v1,', $transport->requests[0]['headers']['webhook-signature']);

        $door = $this->carrierOf('dlo_door');
        $box = $this->carrierOf('dlo_box');

        foreach ([$door, $box] as $carrier) {
            self::assertTrue((bool) $carrier->active);
            self::assertTrue((bool) $carrier->is_module);
            self::assertTrue((bool) $carrier->shipping_external);
            self::assertTrue((bool) $carrier->need_range);
            self::assertSame('connectato', $carrier->external_module_name);
            self::assertSame((int) $carrier->id, (int) $carrier->id_reference);
            self::assertSame(\CarrierCore::SHIPPING_METHOD_WEIGHT, (int) $carrier->shipping_method);
            self::assertFalse((bool) $carrier->range_behavior);
            self::assertFalse((bool) $carrier->is_free);
            self::assertTrue($carrier->isAssociatedToShop($this->shopId()));

            $zones = Rows::ints(Rows::of($carrier->getZones()), 'id_zone');
            $allZones = Rows::ints(Rows::of(\Zone::getZones(false)), 'id_zone');
            sort($zones);
            sort($allZones);
            self::assertSame($allZones, $zones);

            $groups = Rows::ints(Rows::of(\Db::getInstance()->executeS('SELECT `id_group` FROM `' . _DB_PREFIX_ . 'carrier_group` WHERE `id_carrier` = ' . (int) $carrier->id)), 'id_group');
            sort($groups);
            self::assertSame($this->allGroups(), $groups);

            $ranges = Rows::of(\RangeWeight::getRanges((int) $carrier->id));
            self::assertCount(1, $ranges);
            self::assertSame(0.0, Rows::float($ranges[0], 'delimiter1'));
            self::assertSame((float) ShopCarriers::RANGE_TOP, Rows::float($ranges[0], 'delimiter2'));
            self::assertSame(count($allZones), (int) \Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'delivery` WHERE `id_carrier` = ' . (int) $carrier->id . ' AND `price` = 0'));
        }

        self::assertSame('Curier la ușă', $door->name);
        self::assertSame('Easybox', $box->name);
        self::assertLessThan((int) $box->position, (int) $door->position);
        self::assertSame('Delivery to the address', $this->delayIn($door, 'en'));
        self::assertSame('Delivery to a pickup point', $this->delayIn($box, 'en'));

        $options = new DeliveryOptions(new CarrierMap(), new PickupMaps());
        $box = $options->ofCarrierReference((int) $box->id_reference);
        self::assertNotNull($box);
        self::assertSame('dlo_box', $box->id());
        self::assertTrue($box->isPickupPoint());
        self::assertSame(['sameday'], $box->courierCodes());
        self::assertSame('https://connectato.test/images/integrations/courier/sameday.avif', $box->couriers()[0]->logo());
        self::assertNull($box->fallbackAmount());
        self::assertSame('EUR', $box->currency());
        self::assertSame(['dlo_door', 'dlo_box'], array_map(static function ($option) {
            return $option->id();
        }, $options->ofShop($this->shopId())));

        $map = $options->pickupMap($this->shopId());
        self::assertNotNull($map);
        self::assertSame('pmk_test', $map->key());
        self::assertSame('https://connectato.test/widget/v1/pickup-map.js', $map->script());
    }

    public function testACarrierMadeOutsideTheBackOfficeTakesEveryPaymentModuleOfTheShop(): void
    {
        $this->connect();
        $context = \Context::getContext();
        self::assertNotNull($context);
        // As Connectato's call reaches the module: the front, no employee, an empty cart, no customer.
        $context->employee = null;
        $context->cart = new \Cart();
        $context->customer = new \Customer();

        $this->sync(new FakeTransport($this->optionsAnswer([$this->option('dlo_door', 'Curier la ușă')])))->sync($this->shopId());

        $offered = Rows::ints(Rows::of(\Db::getInstance()->executeS(
            'SELECT DISTINCT hm.`id_module` FROM `' . _DB_PREFIX_ . 'hook_module` hm
            INNER JOIN `' . _DB_PREFIX_ . 'hook` h ON h.`id_hook` = hm.`id_hook`
            WHERE h.`name` = \'paymentOptions\' AND hm.`id_shop` = ' . (int) $this->shopId()
        )), 'id_module');
        $linked = Rows::ints(Rows::of(\Db::getInstance()->executeS(
            'SELECT `id_module` FROM `' . _DB_PREFIX_ . 'module_carrier` WHERE `id_shop` = ' . (int) $this->shopId() . ' AND `id_reference` = ' . (int) $this->carrierOf('dlo_door')->id_reference
        )), 'id_module');
        sort($offered);
        sort($linked);

        self::assertNotSame([], $offered, 'The demo shop has payment modules.');
        self::assertSame($offered, $linked);
    }

    public function testKeepsEachCarrierInStepAndLeavesWhatTheMerchantSetOnIt(): void
    {
        $this->connect();
        $this->sync(new FakeTransport($this->optionsAnswer([$this->option('dlo_door', 'Door'), $this->option('dlo_box', 'Box', 'pickup_point')])))->sync($this->shopId());
        $door = $this->carrierOf('dlo_door');
        $reference = (int) $door->id_reference;

        $door->url = 'https://track.test/@';
        $door->active = false;
        $door->update();
        $door->setTaxRulesGroup(0);

        $this->sync(new FakeTransport($this->optionsAnswer([$this->option('dlo_box', 'Box'), $this->option('dlo_door', 'Door; renamed <b>', 'address', '9.99')])))->sync($this->shopId());

        $door = $this->carrierOf('dlo_door');
        self::assertSame($reference, (int) $door->id_reference);
        self::assertSame('Door renamed b', $door->name);
        self::assertTrue((bool) $door->active, 'the options are Connectato\'s: an active option shows');
        self::assertSame('https://track.test/@', $door->url);
        self::assertSame('Delivery to the address', $this->delayIn($this->carrierOf('dlo_box'), 'en'));
        self::assertLessThan((int) $door->position, (int) $this->carrierOf('dlo_box')->position);

        $option = (new DeliveryOptions(new CarrierMap(), new PickupMaps()))->ofCarrierReference($reference);
        self::assertNotNull($option);
        self::assertSame('9.99', $option->fallbackAmount());
        self::assertSame('Door; renamed <b>', $option->name());
    }

    public function testDeletesTheCarrierOfAnOptionGoneAndOnlyMarksOneAnOrderNames(): void
    {
        $this->connect();
        $this->sync(new FakeTransport($this->optionsAnswer([$this->option('dlo_a', 'A'), $this->option('dlo_b', 'B'), $this->option('dlo_c', 'C')])))->sync($this->shopId());
        $unused = (int) $this->carrierOf('dlo_a')->id;
        $used = (int) $this->carrierOf('dlo_b')->id;
        $order = $this->orderNaming($used);

        try {
            $this->sync(new FakeTransport($this->optionsAnswer([$this->option('dlo_c', 'C')])))->sync($this->shopId());

            self::assertFalse((bool) \Db::getInstance()->getValue('SELECT 1 FROM `' . _DB_PREFIX_ . 'carrier` WHERE `id_carrier` = ' . $unused));
            self::assertSame('1', (string) \Db::getInstance()->getValue('SELECT `deleted` FROM `' . _DB_PREFIX_ . 'carrier` WHERE `id_carrier` = ' . $used));
            self::assertSame(['dlo_c'], array_map(static function ($option) {
                return $option->id();
            }, (new CarrierMap())->ofShop($this->shopId())));
        } finally {
            \Db::getInstance()->delete('orders', '`id_order` = ' . $order);
        }
    }

    public function testMakesTheCarrierAgainWhenTheMerchantDeletedIt(): void
    {
        $this->connect();
        $this->sync(new FakeTransport($this->optionsAnswer([$this->option('dlo_door', 'Door')])))->sync($this->shopId());
        $first = $this->carrierOf('dlo_door');
        $first->delete();

        $this->sync(new FakeTransport($this->optionsAnswer([$this->option('dlo_door', 'Door')])))->sync($this->shopId());

        $again = $this->carrierOf('dlo_door');
        self::assertNotSame((int) $first->id_reference, (int) $again->id_reference);
        self::assertTrue((bool) $again->active);
    }

    public function testFollowsACarrierEditedInTheBackOfficeByItsReference(): void
    {
        $this->connect();
        $this->sync(new FakeTransport($this->optionsAnswer([$this->option('dlo_door', 'Door')])))->sync($this->shopId());
        $old = $this->carrierOf('dlo_door');

        // What an edit in the back office does: a copy with a new id and the same reference, the old one marked deleted.
        $copy = $old->duplicateObject();
        self::assertInstanceOf(\CarrierCore::class, $copy);
        $copy->copyCarrierData((int) $old->id);
        $old->deleted = true;
        $old->update();

        $options = new DeliveryOptions(new CarrierMap(), new PickupMaps());
        $this->sync(new FakeTransport($this->optionsAnswer([$this->option('dlo_door', 'Door renamed')])), $options)->sync($this->shopId());

        $live = $this->carrierOf('dlo_door');
        self::assertSame((int) $copy->id, (int) $live->id);
        self::assertSame('Door renamed', $live->name);
        foreach ([(int) $old->id, (int) $copy->id] as $carrierId) {
            $option = $options->ofCarrier($carrierId);
            self::assertNotNull($option, 'carrier ' . $carrierId);
            self::assertSame('dlo_door', $option->id());
        }
    }

    public function testChangesNothingWhenConnectatoDoesNotAnswerWithTheOptions(): void
    {
        $this->connect();
        $this->sync(new FakeTransport($this->optionsAnswer([$this->option('dlo_door', 'Door')])))->sync($this->shopId());
        $carrier = (int) $this->carrierOf('dlo_door')->id;

        $refusals = [
            new Response(0, ''),
            new Response(401, '{"title":"Unauthorized"}'),
            new Response(200, '{"options":{"a":1}}'),
            $this->optionsAnswer([['id' => 'dlo_x', 'name' => 'No kind', 'currency' => 'EUR']]),
            $this->optionsAnswer([$this->option('dlo_x', 'X', 'address', '12')]),
            $this->optionsAnswer([$this->option('dlo_x', 'X'), $this->option('dlo_x', 'X again')]),
            $this->optionsAnswer([$this->option('not-an-option', 'X')]),
        ];

        foreach ($refusals as $index => $refusal) {
            try {
                $this->sync(new FakeTransport($refusal))->sync($this->shopId());
                self::fail('answer ' . $index . ' was taken');
            } catch (\UnexpectedValueException $expected) {
            }

            self::assertSame((int) $this->carrierOf('dlo_door')->id, $carrier, 'answer ' . $index);
            self::assertCount(1, (new CarrierMap())->ofShop($this->shopId()), 'answer ' . $index);
        }
    }

    public function testAsksNothingOfAShopNotConnected(): void
    {
        $transport = new FakeTransport($this->optionsAnswer([$this->option('dlo_door', 'Door')]));

        $this->sync($transport)->sync($this->shopId());

        self::assertSame([], $transport->requests);
        self::assertSame([], (new CarrierMap())->ofShop($this->shopId()));
    }

    public function testDisconnectingTakesTheCarriersOffTheCheckoutUntilTheShopIsConnectedAgain(): void
    {
        $this->connect();
        $this->sync(new FakeTransport($this->optionsAnswer([$this->option('dlo_door', 'Door'), $this->option('dlo_box', 'Box')])))->sync($this->shopId());

        $this->sync(new FakeTransport())->deactivate($this->shopId());

        self::assertFalse((bool) $this->carrierOf('dlo_door')->active);
        self::assertFalse((bool) $this->carrierOf('dlo_box')->active);

        $this->sync(new FakeTransport($this->optionsAnswer([$this->option('dlo_door', 'Door')])))->sync($this->shopId());

        self::assertTrue((bool) $this->carrierOf('dlo_door')->active);
        self::assertCount(1, (new CarrierMap())->ofShop($this->shopId()));
    }

    public function testRemovesEveryCarrierAndPickupMapOnUninstall(): void
    {
        $this->connect();
        $this->sync(new FakeTransport($this->optionsAnswer([$this->option('dlo_door', 'Door'), $this->option('dlo_box', 'Box')])))->sync($this->shopId());
        $carriers = [(int) $this->carrierOf('dlo_door')->id, (int) $this->carrierOf('dlo_box')->id];

        $this->sync(new FakeTransport())->removeAll();

        foreach ($carriers as $carrierId) {
            self::assertNull((new CarrierObjects())->find($carrierId));
        }
        self::assertSame([], (new CarrierMap())->ofShop($this->shopId()));
        self::assertNull((new PickupMaps())->of($this->shopId()));
    }

    public function testForgetsThePickupMapConnectatoNoLongerGives(): void
    {
        $this->connect();
        $this->sync(new FakeTransport($this->optionsAnswer([$this->option('dlo_door', 'Door')])))->sync($this->shopId());

        $this->sync(new FakeTransport($this->optionsAnswer([$this->option('dlo_door', 'Door')], null)))->sync($this->shopId());

        self::assertNull((new PickupMaps())->of($this->shopId()));
    }

    /**
     * @return list<int>
     */
    private function allGroups()
    {
        $groups = Rows::ints(Rows::of(\Group::getGroups((int) \Configuration::get('PS_LANG_DEFAULT'))), 'id_group');
        sort($groups);

        return $groups;
    }

    /**
     * @param string $iso
     *
     * @return string
     */
    private function delayIn(\CarrierCore $carrier, $iso)
    {
        $language = (int) \Language::getIdByIso($iso);
        self::assertGreaterThan(0, $language, 'the shop speaks ' . $iso);

        return (string) \Db::getInstance()->getValue(
            'SELECT `delay` FROM `' . _DB_PREFIX_ . 'carrier_lang` WHERE `id_carrier` = ' . (int) $carrier->id . ' AND `id_lang` = ' . $language . ' AND `id_shop` = ' . $this->shopId()
        );
    }

    /**
     * A row of the orders table naming the carrier, every other column at
     * its zero: what Carrier::isUsed counts.
     *
     * @param int $carrierId
     *
     * @return int the order's id
     */
    private function orderNaming($carrierId)
    {
        $values = [];
        foreach (Rows::of(\Db::getInstance()->executeS(
            "SELECT `COLUMN_NAME`, `DATA_TYPE`, `IS_NULLABLE`, `COLUMN_DEFAULT`, `EXTRA` FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = '" . pSQL(_DB_PREFIX_ . 'orders') . "'"
        )) as $column) {
            $name = Rows::string($column, 'COLUMN_NAME');
            if (strpos(Rows::string($column, 'EXTRA'), 'auto_increment') !== false || Rows::string($column, 'IS_NULLABLE') === 'YES' || Rows::nullableString($column, 'COLUMN_DEFAULT') !== null) {
                continue;
            }
            $type = Rows::string($column, 'DATA_TYPE');
            $values[$name] = in_array($type, ['datetime', 'date', 'timestamp'], true) ? '2026-01-01 00:00:00' : (in_array($type, ['varchar', 'char', 'text', 'mediumtext', 'longtext'], true) ? 'test' : 0);
        }
        $values['id_carrier'] = $carrierId;

        self::assertTrue(\Db::getInstance()->insert('orders', $values));

        return (int) \Db::getInstance()->Insert_ID();
    }
}
