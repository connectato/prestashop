<?php

namespace Connectato\PrestaShop\Tests\Integration\Display;

use Connectato\PrestaShop\Tests\Support\Display\DisplayTestCase;

/**
 * The delivery in PrestaShop's own emails, the shop's templates as they are
 * (mails/en, untouched), through the steps Mail::send takes on 8.0 and 9.x:
 * the text template read without its tags and entities, the templates
 * handed to `actionEmailAddAfterContent` by reference, the extra variables
 * asked of `actionGetExtraMailTemplateVars`, then every variable filled.
 */
final class MailHooksTest extends DisplayTestCase
{
    public function testTheOrderConfirmationShowsThePointAfterTheCarrier(): void
    {
        $order = $this->orderOn(self::PICKUP, self::POINT);

        list($html, $txt) = $this->send('order_conf', $order, ['{carrier}' => 'Easybox']);

        self::assertStringContainsString('Carrier:</span> Easybox<br><span style="font-weight: 700;">Pickup point:</span> FANbox Pitar Mos 2-4, Str. Pitar Mos 2-4, 010451 București</div>', $html);
        self::assertStringContainsString("Carrier: Easybox\nPickup point: FANbox Pitar Mos 2-4, Str. Pitar Mos 2-4, 010451 București\n", $txt);
        $this->assertNoneLeft($html, $txt);
    }

    public function testTheShippedEmailShowsTheOptionAndThePointAfterItsSentence(): void
    {
        $order = $this->orderOn(self::PICKUP, ['name' => 'Box "Gara" & Co'] + self::POINT);

        list($html, $txt) = $this->send('shipped', $order);

        self::assertStringContainsString(
            ' has been shipped.<br><br><span style="font-weight: 700;">Delivery:</span> Easybox &amp; FANbox<br><span style="font-weight: 700;">Pickup point:</span> Box &quot;Gara&quot; &amp; Co, Str. Pitar Mos 2-4, 010451 București</div>',
            $html
        );
        self::assertStringContainsString(" has been shipped.\n\nDelivery: Easybox & FANbox\nPickup point: Box \"Gara\" & Co, Str. Pitar Mos 2-4, 010451 București\n", $txt);
        $this->assertNoneLeft($html, $txt);
    }

    public function testADoorDeliveryShowsTheOptionInTheShippedEmailAndNothingMoreInTheConfirmation(): void
    {
        $order = $this->orderOn(self::DOOR);

        list($html, $txt) = $this->send('shipped', $order);
        self::assertStringContainsString(' has been shipped.<br><br><span style="font-weight: 700;">Delivery:</span> Curier la ușă</div>', $html);
        self::assertStringContainsString(" has been shipped.\n\nDelivery: Curier la ușă\n", $txt);

        list($html, $txt) = $this->send('order_conf', $order, ['{carrier}' => 'Curier la ușă']);
        self::assertSame($this->plain('order_conf', $order, ['{carrier}' => 'Curier la ușă']), [$html, $txt]);
    }

    public function testAnOrderNotDeliveredThroughConnectatoGetsItsEmailsAsTheyWere(): void
    {
        $order = $this->orders->place($this->shopId(), (int) \Configuration::get('PS_OS_BANKWIRE'));

        foreach (['order_conf', 'shipped'] as $template) {
            self::assertSame($this->plain($template, $order), $this->send($template, $order), $template);
        }
    }

    public function testAnEmailAboutNoOrderIsLeftAlone(): void
    {
        list($html, $txt) = $this->send('password_query', null);

        self::assertSame([$this->template('password_query', 'html'), $this->template('password_query', 'txt')], [$html, $txt]);
    }

    /**
     * What Mail::send makes of a template for the order, with the hooks.
     *
     * @param string $template
     * @param array<string, string> $variables beside `{id_order}` and `{order_name}`
     *
     * @return array{0: string, 1: string} the HTML and text parts
     */
    private function send($template, ?\Order $order, array $variables = [])
    {
        $html = $this->template($template, 'html');
        $txt = $this->template($template, 'txt');

        \Hook::exec('actionEmailAddAfterContent', [
            'template' => $template,
            'template_html' => &$html,
            'template_txt' => &$txt,
            'id_lang' => $this->languageId(),
        ], null, true);

        $templateVars = $this->variables($order, $variables);
        $extra = [];
        \Hook::exec('actionGetExtraMailTemplateVars', [
            'template' => $template,
            'template_vars' => $templateVars,
            'extra_template_vars' => &$extra,
            'id_lang' => $this->languageId(),
        ], null, true);
        $templateVars = array_merge($templateVars, $extra);

        return [strtr($html, $templateVars), strtr($txt, $templateVars)];
    }

    /**
     * The same email without the module.
     *
     * @param string $template
     * @param array<string, string> $variables
     *
     * @return array{0: string, 1: string}
     */
    private function plain($template, \Order $order, array $variables = [])
    {
        $templateVars = $this->variables($order, $variables);

        return [strtr($this->template($template, 'html'), $templateVars), strtr($this->template($template, 'txt'), $templateVars)];
    }

    /**
     * @param array<string, string> $variables
     *
     * @return array<string, string>
     */
    private function variables(?\Order $order, array $variables)
    {
        return $order === null ? $variables : ['{id_order}' => (string) $order->id, '{order_name}' => (string) $order->reference] + $variables;
    }

    /**
     * As Mail::send reads it: the text one without its tags and entities.
     *
     * @param string $template
     * @param string $part `html` or `txt`
     *
     * @return string
     */
    private function template($template, $part)
    {
        $content = (string) file_get_contents(_PS_MAIL_DIR_ . 'en/' . $template . '.' . $part);

        return $part === 'txt' ? strip_tags(html_entity_decode($content, ENT_COMPAT, 'utf-8')) : $content;
    }

    /**
     * @return int
     */
    private function languageId()
    {
        return (int) \Language::getIdByIso('en');
    }

    /**
     * @param string $html
     * @param string $txt
     *
     * @return void
     */
    private function assertNoneLeft($html, $txt)
    {
        self::assertStringNotContainsString('{connectato_', $html . $txt);
    }
}
