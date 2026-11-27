<?php

namespace Connectato\PrestaShop\Tests\Integration\Display;

use Connectato\PrestaShop\Display\Mail\MailBlocks;
use Connectato\PrestaShop\Tests\Support\Display\DisplayTestCase;

/**
 * An email is in its own language, whatever the page's: PrestaShop reads
 * the area's catalogue (translations/ro-RO) for its domain through the
 * translator of the email's locale. Needs the shop's Romanian.
 */
final class TranslationsLoadTest extends DisplayTestCase
{
    public function testAnEmailInRomanianSaysItInRomanian(): void
    {
        $romanian = (int) \Language::getIdByIso('ro');
        if ($romanian <= 0) {
            self::markTestSkipped('The shop has no Romanian.');
        }

        $order = $this->orderOn(self::PICKUP, self::POINT);

        $variables = $this->module->service(MailBlocks::class)->variables((string) $order->id, $romanian);

        self::assertSame("\n\nLivrare: Easybox & FANbox\nPunct de ridicare: FANbox Pitar Mos 2-4, Str. Pitar Mos 2-4, 010451 București", $variables[MailBlocks::DELIVERY_TXT]);
        self::assertStringContainsString('<span style="font-weight: 700;">Punct de ridicare:</span>', $variables[MailBlocks::POINT_HTML]);
    }
}
