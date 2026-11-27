<?php

namespace Connectato\PrestaShop\Tests\Integration\Pickup;

use Connectato\PrestaShop\Carriers\PickupMaps;
use Connectato\PrestaShop\Pickup\ChoiceToken;
use Connectato\PrestaShop\Pickup\Hook\AddMapAssets;
use Connectato\PrestaShop\Pickup\Hook\ShowMap;
use Connectato\PrestaShop\Pickup\LastPoints;
use Connectato\PrestaShop\Tests\Support\FakeTransport;
use Connectato\PrestaShop\Tests\Support\Pickup\PickupTestCase;
use PrestaShop\PrestaShop\Adapter\Presenter\Object\ObjectPresenter;
use PrestaShop\PrestaShop\Adapter\Product\PriceFormatter;

/**
 * The map at the checkout as PrestaShop's own delivery step draws it: the
 * widget's element under each pickup option (`extraContent`), nothing under
 * a door option, the point shown first; its scripts on the checkout only.
 */
final class MapAtCheckoutTest extends PickupTestCase
{
    public function testEachPickupOptionHoldsTheMapOfItsOption(): void
    {
        $content = $this->extraContent();

        self::assertSame('', $content[(int) $this->door->id]);
        $box = $this->element($content[(int) $this->sameday->id]);
        self::assertSame(self::MAP_KEY, $box->getAttribute('key'));
        self::assertSame('dlo_box', $box->getAttribute('option'));
        self::assertSame('connectato_pickup_point[dlo_box]', $box->getAttribute('name'));
        self::assertSame('Cluj-Napoca', $box->getAttribute('near'), 'the delivery address\'s town');
        self::assertFalse($box->hasAttribute('point'));
        self::assertNotSame('', $box->getAttribute('price'));
        self::assertSame('dlo_fan', $this->element($content[(int) $this->fan->id])->getAttribute('option'));

        $container = $this->container($content[(int) $this->sameday->id]);
        self::assertTrue((new ChoiceToken(_COOKIE_KEY_))->matches($this->shopId(), (int) $this->cart->id, $container->getAttribute('data-token')));
        self::assertSame(1, preg_match('#module(=|/)connectato(&controller=|/)pickup#', $container->getAttribute('data-save-url')), $container->getAttribute('data-save-url'));
    }

    public function testShowsThePointChosenForTheOptionFirstElseTheCustomersLast(): void
    {
        (new LastPoints())->remember((int) $this->customer->id, 'fancourier:RO:F1234');
        $this->choose($this->cart, 'dlo_box');

        $content = $this->extraContent();

        self::assertSame('sameday:RO:7845', $this->element($content[(int) $this->sameday->id])->getAttribute('point'));
        self::assertSame('fancourier:RO:F1234', $this->element($content[(int) $this->fan->id])->getAttribute('point'));
    }

    public function testReadsTheCarrierAsPrestaShopNinesImprovedShipmentPassesIt(): void
    {
        $html = $this->module->service(ShowMap::class)->handle(['carrier' => (array) $this->sameday]);

        self::assertIsString($html);
        self::assertSame('dlo_box', $this->element($html)->getAttribute('option'));
    }

    public function testWithoutTheStoresMapSaysTheMapCannotLoad(): void
    {
        (new PickupMaps())->forget($this->shopId());

        $content = $this->extraContent();

        self::assertStringNotContainsString('<pickup-point-map', $content[(int) $this->sameday->id]);
        self::assertStringContainsString('connectato-pickup__message', $content[(int) $this->sameday->id]);
    }

    public function testTheScriptsLoadOnTheCheckoutOnly(): void
    {
        $checkout = $this->assetsOf('order');
        self::assertSame([
            ['js', 'connectato-pickup-map', 'https://connectato.test/widget/v1/pickup-map.js', 'remote', 'defer'],
            ['js', 'connectato-pickup', 'modules/connectato/views/js/pickup.js', 'local', null],
            ['css', 'connectato-pickup', 'modules/connectato/views/css/pickup.css', 'local', null],
        ], $checkout);

        foreach (['cart', 'index', 'product', 'order-confirmation'] as $page) {
            self::assertSame([], $this->assetsOf($page), $page);
        }

        (new PickupMaps())->forget($this->shopId());
        self::assertSame([], $this->assetsOf('order'), 'no map');
    }

    public function testNoScriptForAShopWithoutPickupOptions(): void
    {
        $this->sync(new FakeTransport($this->optionsAnswer([$this->option('dlo_door', 'To the door')])))->sync($this->shopId());
        $this->forgetWhatThisProcessKeeps();

        self::assertSame([], $this->assetsOf('order'));
    }

    /**
     * Each carrier's extra content, as the checkout's delivery step presents the cart's options.
     *
     * @return array<int, string> by carrier id
     */
    private function extraContent()
    {
        $context = \Context::getContext();
        self::assertNotNull($context);
        $this->forgetWhatThisProcessKeeps();
        $finder = new \DeliveryOptionsFinder($context, $context->getTranslator(), new ObjectPresenter(), new PriceFormatter());

        $options = $finder->getDeliveryOptions();
        self::assertIsArray($options);

        $content = [];
        foreach ($options as $option) {
            self::assertIsArray($option);
            self::assertIsNumeric($option['id']);
            self::assertIsString($option['extraContent']);
            $content[(int) $option['id']] = $option['extraContent'];
        }

        foreach ([$this->door, $this->sameday, $this->fan] as $carrier) {
            self::assertArrayHasKey((int) $carrier->id, $content, 'every option offered');
        }

        return $content;
    }

    /**
     * @param string $html
     *
     * @return \DOMElement
     */
    private function element($html)
    {
        $elements = $this->dom($html)->getElementsByTagName('pickup-point-map');
        self::assertSame(1, $elements->length);
        $element = $elements->item(0);
        self::assertInstanceOf(\DOMElement::class, $element);

        return $element;
    }

    /**
     * @param string $html
     *
     * @return \DOMElement
     */
    private function container($html)
    {
        $found = (new \DOMXPath($this->dom($html)))->query('//*[@data-connectato-pickup]');
        self::assertNotFalse($found);
        $element = $found->item(0);
        self::assertInstanceOf(\DOMElement::class, $element);

        return $element;
    }

    /**
     * @param string $html
     *
     * @return \DOMDocument
     */
    private function dom($html)
    {
        $dom = new \DOMDocument();
        $errors = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>');
        libxml_clear_errors();
        libxml_use_internal_errors($errors);

        return $dom;
    }

    /**
     * What the module registers on a page.
     *
     * @param string $page the controller's `php_self`
     *
     * @return list<array{0: string, 1: string, 2: string, 3: string, 4: string|null}>
     */
    private function assetsOf($page)
    {
        $controller = new class extends \FrontController {
            /** @var list<array{0: string, 1: string, 2: string, 3: string, 4: string|null}> */
            public $registered = [];

            public function __construct()
            {
            }

            /**
             * @param string $id
             * @param string $relativePath
             * @param array<string, mixed> $params
             *
             * @return void
             */
            public function registerJavascript($id, $relativePath, $params = [])
            {
                $this->registered[] = ['js', $id, $relativePath, isset($params['server']) && is_string($params['server']) ? $params['server'] : 'local', isset($params['attributes']) && is_string($params['attributes']) ? $params['attributes'] : null];
            }

            /**
             * @param string $id
             * @param string $relativePath
             * @param array<string, mixed> $params
             *
             * @return void
             */
            public function registerStylesheet($id, $relativePath, $params = [])
            {
                $this->registered[] = ['css', $id, $relativePath, isset($params['server']) && is_string($params['server']) ? $params['server'] : 'local', null];
            }
        };
        $controller->php_self = $page;
        $context = \Context::getContext();
        self::assertNotNull($context);
        $context->controller = $controller;

        $this->module->service(AddMapAssets::class)->handle([]);

        return $controller->registered;
    }
}
