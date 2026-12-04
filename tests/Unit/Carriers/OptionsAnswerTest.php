<?php

namespace Connectato\PrestaShop\Tests\Unit\Carriers;

use Connectato\PrestaShop\Api\Response;
use Connectato\PrestaShop\Carriers\OptionsAnswer;
use Connectato\PrestaShop\Carriers\ShopCarriers;
use PHPUnit\Framework\TestCase;

final class OptionsAnswerTest extends TestCase
{
    public function testReadsTheOptionsAndThePickupMapAsConnectatoSendsThem(): void
    {
        // PluginDeliveryOptionController::index, plugin API v1.
        $answer = OptionsAnswer::read(new Response(200, (string) json_encode([
            'options' => [
                ['id' => 'dlo_01JD', 'name' => ' Easybox ', 'kind' => 'pickup_point', 'couriers' => [
                    ['code' => 'sameday', 'name' => 'Sameday', 'logo' => 'https://connectato.com/images/integrations/courier/sameday.avif'],
                    ['code' => 'fancourier', 'name' => 'FAN Courier', 'logo' => null],
                ], 'point_carriers' => [
                    ['code' => 'sameday', 'name' => 'Sameday', 'logo' => 'https://connectato.com/images/integrations/courier/sameday.avif'],
                    ['code' => 'sameday', 'name' => 'Sameday', 'logo' => null],
                ], 'fallback_amount' => '14.99', 'currency' => 'RON'],
                ['id' => 'dlo_02JD', 'name' => 'Door', 'kind' => 'address', 'couriers' => [], 'fallback_amount' => null, 'currency' => 'RON', 'added_later' => true],
            ],
            'pickup_map' => ['key' => 'pmk_live_x', 'script' => 'https://connectato.com/widget/v1/pickup-map.js'],
        ])), 7);

        $options = $answer->options();
        self::assertCount(2, $options);
        self::assertSame(7, $options[0]->shopId());
        self::assertSame('dlo_01JD', $options[0]->id());
        self::assertSame(0, $options[0]->carrierReference());
        self::assertSame('Easybox', $options[0]->name());
        self::assertTrue($options[0]->isPickupPoint());
        self::assertSame(['sameday', 'fancourier'], $options[0]->courierCodes());
        self::assertNull($options[0]->couriers()[1]->logo());
        self::assertSame(['sameday'], $options[0]->pointCarrierCodes(), 'each carrier once');
        self::assertSame('Sameday', $options[0]->carrierName('sameday'));
        self::assertSame([], $options[1]->pointCarriers());
        self::assertSame('14.99', $options[0]->fallbackAmount());
        self::assertSame('RON', $options[0]->currency());
        self::assertNull($options[1]->fallbackAmount());
        self::assertFalse($options[1]->isPickupPoint());

        $map = $answer->pickupMap();
        self::assertNotNull($map);
        self::assertSame('pmk_live_x', $map->key());
        self::assertSame('https://connectato.com/widget/v1/pickup-map.js', $map->script());
    }

    public function testTakesAnAnswerWithoutPickupMapOrWithOneNotUsable(): void
    {
        foreach ([null, ['key' => '', 'script' => 'https://x.test/a.js'], ['key' => 'k', 'script' => 'javascript:alert(1)']] as $map) {
            $body = ['options' => []];
            if ($map !== null) {
                $body['pickup_map'] = $map;
            }

            self::assertNull(OptionsAnswer::read(new Response(200, (string) json_encode($body)), 1)->pickupMap());
        }
    }

    public function testReadsALogoOnlyAsAWebAddress(): void
    {
        $answer = OptionsAnswer::read(new Response(200, (string) json_encode(['options' => [
            ['id' => 'dlo_a', 'name' => 'A', 'kind' => 'address', 'couriers' => [['code' => 'dpd', 'name' => 'DPD', 'logo' => 'javascript:alert(1)']], 'currency' => 'EUR'],
        ]])), 1);

        self::assertNull($answer->options()[0]->couriers()[0]->logo());
    }

    public function testRefusesAPointCarrierWithoutACodeOrName(): void
    {
        foreach ([['code' => 'Same Day', 'name' => 'Sameday'], ['code' => 'sameday'], 'sameday'] as $carrier) {
            try {
                OptionsAnswer::read(new Response(200, (string) json_encode(['options' => [
                    ['id' => 'dlo_a', 'name' => 'A', 'kind' => 'pickup_point', 'couriers' => [], 'point_carriers' => [$carrier], 'currency' => 'EUR'],
                ]])), 1);
                self::fail('Read a point carrier ' . json_encode($carrier));
            } catch (\UnexpectedValueException $e) {
                self::assertStringContainsString('point_carriers of dlo_a', $e->getMessage());
            }
        }
    }

    public function testNamesTheCarrierAsPrestaShopTakesIt(): void
    {
        self::assertSame('Livrare la ușă', ShopCarriers::carrierName('  Livrare   la ușă '));
        self::assertSame('Door to door express', ShopCarriers::carrierName('Door <to> door; {express}=#'));
        self::assertSame(ShopCarriers::NAME_SIZE, mb_strlen(ShopCarriers::carrierName(str_repeat('ă', 80)), 'UTF-8'));
        self::assertSame('Connectato', ShopCarriers::carrierName('<>;'));
        self::assertTrue(\Validate::isCarrierName(ShopCarriers::carrierName('a<b>c;d=e#f{g}h')));
    }
}
