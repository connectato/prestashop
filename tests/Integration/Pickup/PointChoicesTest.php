<?php

namespace Connectato\PrestaShop\Tests\Integration\Pickup;

use Connectato\PrestaShop\Pickup\CartChoices;
use Connectato\PrestaShop\Pickup\PointChoices;
use Connectato\PrestaShop\Tests\Support\Pickup\PickupTestCase;

/**
 * A point the buyer picks, kept for their cart and the option: only for
 * one of the shop's pickup options, only a well formed point of one of the
 * option's couriers.
 */
final class PointChoicesTest extends PickupTestCase
{
    public function testKeepsThePointForTheCartAndTheOption(): void
    {
        $choices = $this->module->service(PointChoices::class);

        self::assertSame(PointChoices::SAVED, $choices->choose($this->cart, 'dlo_box', $this->point()));

        $kept = (new CartChoices())->of((int) $this->cart->id, 'dlo_box');
        self::assertNotNull($kept);
        self::assertSame('sameday:RO:7845', $kept->ref());
        self::assertSame('easybox Iulius Mall', $kept->name());
        self::assertSame(['card', 'online'], $kept->payments());
        self::assertNull((new CartChoices())->of((int) $this->cart->id, 'dlo_fan'));
    }

    public function testEachOptionKeepsItsOwnPointAndANewPickReplacesTheOld(): void
    {
        $choices = $this->module->service(PointChoices::class);
        $fan = $this->point(['ref' => 'fancourier:RO:F1234', 'carrier' => 'fancourier', 'carrier_point_id' => 'F1234', 'name' => 'FANbox Pitar Mos']);

        self::assertSame(PointChoices::SAVED, $choices->choose($this->cart, 'dlo_box', $this->point()));
        self::assertSame(PointChoices::SAVED, $choices->choose($this->cart, 'dlo_fan', $fan));
        self::assertSame(PointChoices::SAVED, $choices->choose($this->cart, 'dlo_box', $this->point(['ref' => 'sameday:RO:9000', 'carrier_point_id' => '9000'])));

        $box = (new CartChoices())->of((int) $this->cart->id, 'dlo_box');
        $other = (new CartChoices())->of((int) $this->cart->id, 'dlo_fan');
        self::assertNotNull($box);
        self::assertNotNull($other);
        self::assertSame('sameday:RO:9000', $box->ref());
        self::assertSame('fancourier:RO:F1234', $other->ref());
    }

    public function testRefusesAnOptionThatIsNotOneOfTheShopsPickupOptions(): void
    {
        $choices = $this->module->service(PointChoices::class);

        self::assertSame(PointChoices::UNKNOWN_OPTION, $choices->choose($this->cart, 'dlo_door', $this->point()), 'to the door');
        self::assertSame(PointChoices::UNKNOWN_OPTION, $choices->choose($this->cart, 'dlo_other_store', $this->point()));
        self::assertNull((new CartChoices())->of((int) $this->cart->id, 'dlo_door'));
    }

    public function testRefusesAPointOfACourierTheOptionDoesNotShipThrough(): void
    {
        $choices = $this->module->service(PointChoices::class);
        $fan = $this->point(['ref' => 'fancourier:RO:F1234', 'carrier' => 'fancourier', 'carrier_point_id' => 'F1234']);

        self::assertSame(PointChoices::INVALID_POINT, $choices->choose($this->cart, 'dlo_box', $fan));
        self::assertSame(PointChoices::INVALID_POINT, $choices->choose($this->cart, 'dlo_box', $this->point(['ref' => 'sameday:RO:1'])), 'a malformed point');
        self::assertNull((new CartChoices())->of((int) $this->cart->id, 'dlo_box'));
    }

    public function testThePointTheMapNoLongerHoldsGoes(): void
    {
        $choices = $this->module->service(PointChoices::class);
        $this->choose($this->cart, 'dlo_box');

        self::assertSame(PointChoices::SAVED, $choices->clear($this->cart, 'dlo_box'));
        self::assertNull((new CartChoices())->of((int) $this->cart->id, 'dlo_box'));
        self::assertSame(PointChoices::UNKNOWN_OPTION, $choices->clear($this->cart, 'dlo_door'));
    }
}
