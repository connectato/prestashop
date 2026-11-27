<?php

namespace Connectato\PrestaShop\Tests\Unit\Pickup;

use Connectato\PrestaShop\Pickup\Point;
use PHPUnit\Framework\TestCase;

/**
 * The point as the map hands it (the developers' guide's example), checked
 * before the module keeps it: the shape of contract v1, a `ref` that is its
 * carrier, country and id, every text fitting the order's row and passing
 * its validation.
 */
final class PointTest extends TestCase
{
    public function testReadsThePointOfTheContract(): void
    {
        $point = Point::fromPayload($this->payload());

        self::assertNotNull($point);
        self::assertSame('sameday:RO:7845', $point->ref());
        self::assertSame('sameday', $point->carrier());
        self::assertSame('7845', $point->carrierPointId());
        self::assertSame('locker', $point->type());
        self::assertSame('easybox Iulius Mall', $point->name());
        self::assertSame('Strada Alexandru Vaida Voevod 53B', $point->address());
        self::assertSame('Cluj-Napoca', $point->city());
        self::assertSame('400436', $point->postalCode());
        self::assertSame('RO', $point->countryCode());
        self::assertSame(['card', 'online'], $point->payments());
    }

    public function testAPlaceTheMapDoesNotKnowIsEmpty(): void
    {
        $point = Point::fromPayload($this->payload(['address' => null, 'city' => null, 'postal_code' => null]));

        self::assertNotNull($point);
        self::assertSame('', $point->address());
        self::assertSame('', $point->city());
        self::assertSame('', $point->postalCode());
    }

    public function testAPointIdMayHoldColons(): void
    {
        $point = Point::fromPayload($this->payload(['ref' => 'dpd:RO:RO:12:3', 'carrier' => 'dpd', 'carrier_point_id' => 'RO:12:3']));

        self::assertNotNull($point);
        self::assertSame('dpd:RO:RO:12:3', $point->ref());
    }

    public function testRoundTripsThroughTheTablesRow(): void
    {
        $point = Point::fromPayload($this->payload());
        self::assertNotNull($point);

        $again = Point::fromRow($point->toRow());

        self::assertNotNull($again);
        self::assertSame($point->toRow(), $again->toRow());
    }

    public function testRefusesWhatIsNotAPoint(): void
    {
        $cases = [
            'not an object' => 'sameday:RO:7845',
            'no ref' => $this->payload(['ref' => null]),
            'a ref of another point' => $this->payload(['ref' => 'sameday:RO:9999']),
            'a ref of another carrier' => $this->payload(['ref' => 'fancourier:RO:7845']),
            'no carrier' => $this->payload(['carrier' => '']),
            'a carrier not a code' => $this->payload(['carrier' => 'Same Day', 'ref' => 'Same Day:RO:7845']),
            'no point id' => $this->payload(['carrier_point_id' => '', 'ref' => 'sameday:RO:']),
            'a country in lowercase' => $this->payload(['country_code' => 'ro', 'ref' => 'sameday:ro:7845']),
            'a country of three letters' => $this->payload(['country_code' => 'ROU', 'ref' => 'sameday:ROU:7845']),
            'no type' => $this->payload(['type' => null]),
            'no name' => $this->payload(['name' => '  ']),
            'a name too long for the row' => $this->payload(['name' => str_repeat('a', 256)]),
            'a city too long for the row' => $this->payload(['city' => str_repeat('a', 129)]),
            'markup in the name' => $this->payload(['name' => '<script>x</script>']),
            'a postal code the row refuses' => $this->payload(['postal_code' => '400#36']),
            'a number for a text' => $this->payload(['name' => 7845]),
            'payments not a list' => $this->payload(['payments' => 'cash']),
            'a payment not a word' => $this->payload(['payments' => ['cash', 'Cash on delivery']]),
        ];

        foreach ($cases as $case => $payload) {
            self::assertNull(Point::fromPayload($payload), $case);
        }
    }

    public function testTakesCashUnlessTheMapSaysItDoesNot(): void
    {
        $cases = [
            'cash and card' => [['cash', 'card'], true],
            'card only' => [['card', 'online'], false],
            'nothing known' => [[], true],
        ];

        foreach ($cases as $case => $expected) {
            $point = Point::fromPayload($this->payload(['payments' => $expected[0]]));
            self::assertNotNull($point, $case);
            self::assertSame($expected[1], $point->takesCash(), $case);
        }
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    private function payload(array $changes = [])
    {
        return $changes + [
            'ref' => 'sameday:RO:7845',
            'carrier' => 'sameday',
            'carrier_point_id' => '7845',
            'type' => 'locker',
            'name' => 'easybox Iulius Mall',
            'address' => 'Strada Alexandru Vaida Voevod 53B',
            'city' => 'Cluj-Napoca',
            'postal_code' => '400436',
            'country_code' => 'RO',
            'latitude' => 46.7713,
            'longitude' => 23.6256,
            'hours' => ['1' => [['07:00', '22:00']]],
            'payments' => ['card', 'online'],
        ];
    }
}
