<?php

namespace Connectato\PrestaShop\Tests\Unit\Display;

use Connectato\PrestaShop\Display\Mail\MailPlacement;
use PHPUnit\Framework\TestCase;

/**
 * Where the delivery's variables go in an email's template, on the lines of
 * PrestaShop's two mail themes (mails/themes/{modern,classic}/core, as
 * generated into mails/<iso>/), and on a merchant's own template.
 */
final class MailPlacementTest extends TestCase
{
    /** The modern theme's lines (the shop's default). */
    public const MODERN_CARRIER = '<div style="font-size:16px;" align="left">' . "\n" . '<span class="label" style="font-weight: 700;">Carrier:</span> {carrier}</div>';

    public const MODERN_SHIPPED = '<div style="font-size:14px;" align="left">Your order with the reference <span class="label" style="font-weight: 700;">{order_name}</span> has been shipped.</div>';

    /** The classic theme's: the title names the order too, the sentence ends with a line break. */
    public const CLASSIC_SHIPPED = '<font size="2">Order {order_name}&nbsp;-&nbsp;Shipped</font></td></tr><tr><td>'
        . 'Your order with the reference <span><strong>{order_name}</strong></span> has been shipped.<br/>Thank you for shopping with {shop_name}!</td>';

    public const CLASSIC_CARRIER = '<span><strong>Carrier:</strong></span> {carrier}<br/><br/>';

    public function testThePointFollowsTheCarrierInTheOrderConfirmation(): void
    {
        list($html, $txt) = (new MailPlacement())->place('order_conf', self::MODERN_CARRIER, "Carrier: {carrier}\nPayment: {payment}\n");

        self::assertStringEndsWith('</span> {carrier}{connectato_pickup_point_html}</div>', $html);
        self::assertSame("Carrier: {carrier}{connectato_pickup_point_txt}\nPayment: {payment}\n", $txt);

        list($html) = (new MailPlacement())->place('order_conf', self::CLASSIC_CARRIER, '');
        self::assertSame('<span><strong>Carrier:</strong></span> {carrier}{connectato_pickup_point_html}<br/><br/>', $html);
    }

    public function testTheDeliveryEndsTheShippedSentence(): void
    {
        list($html, $txt) = (new MailPlacement())->place('shipped', self::MODERN_SHIPPED, "Hi,\r\nYour order with the reference {order_name} has been shipped.\r\nThanks");

        self::assertStringEndsWith('has been shipped.{connectato_delivery_html}</div>', $html);
        self::assertSame("Hi,\r\nYour order with the reference {order_name} has been shipped.{connectato_delivery_txt}\r\nThanks", $txt);

        list($html) = (new MailPlacement())->place('shipped', self::CLASSIC_SHIPPED, '');
        self::assertStringContainsString('Order {order_name}&nbsp;-&nbsp;Shipped</font>', $html, 'The title is left as it is.');
        self::assertStringContainsString('has been shipped.{connectato_delivery_html}<br/>Thank you', $html);
    }

    public function testATemplateHoldingOurVariableAlreadyGetsNothingMore(): void
    {
        $html = '<p>{connectato_delivery_html}</p>' . self::MODERN_CARRIER;

        self::assertSame([$html, 'Carrier: {carrier}{connectato_delivery_txt}'], (new MailPlacement())->place('order_conf', $html, 'Carrier: {carrier}{connectato_delivery_txt}'));
    }

    public function testATemplateWithoutTheAnchorOrAnotherEmailIsLeftAlone(): void
    {
        self::assertSame(['<p>Edited</p>', 'Edited'], (new MailPlacement())->place('shipped', '<p>Edited</p>', 'Edited'));
        self::assertSame([self::MODERN_SHIPPED, '{order_name}'], (new MailPlacement())->place('in_transit', self::MODERN_SHIPPED, '{order_name}'));
    }
}
