<?php

namespace Connectato\PrestaShop\Display\Mail;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Where the delivery goes in PrestaShop's own emails, so the merchant edits
 * no template: right after `{carrier}` in the order confirmation (the
 * point; the carrier is the option already), and at the end of the line
 * naming the order (the last `{order_name}`: the core themes' "has been
 * shipped" sentence) in the shipped email (the option and the point).
 * Placed as MailBlocks' variables, filled afterwards. A template that holds
 * one of those variables already shows it where the merchant put it, and
 * gets nothing more; one without the anchor gets nothing.
 */
final class MailPlacement
{
    public const ORDER_CONFIRMATION = 'order_conf';

    public const SHIPPED = 'shipped';

    /** What ends the line of text holding the anchor in the core mail themes (modern: a `div`; classic: a `br`). */
    private const LINE_ENDS = ['</div>', '</p>', '</td>', '<br'];

    /**
     * @param string $template the email's template name
     * @param string $html
     * @param string $txt
     *
     * @return array{0: string, 1: string} the HTML and text templates
     */
    public function place($template, $html, $txt)
    {
        if ($template === self::ORDER_CONFIRMATION) {
            return [
                $this->afterAnchor($html, '{carrier}', MailBlocks::POINT_HTML),
                $this->afterAnchor($txt, '{carrier}', MailBlocks::POINT_TXT),
            ];
        }

        if ($template === self::SHIPPED) {
            return [
                $this->atLineEnd($html, '{order_name}', self::LINE_ENDS, MailBlocks::DELIVERY_HTML),
                $this->atLineEnd($txt, '{order_name}', ["\r\n", "\n"], MailBlocks::DELIVERY_TXT),
            ];
        }

        return [$html, $txt];
    }

    /**
     * @param string $content
     * @param string $anchor
     * @param string $variable
     *
     * @return string
     */
    private function afterAnchor($content, $anchor, $variable)
    {
        $at = strpos($content, $anchor);

        if ($at === false || $this->holdsOurs($content)) {
            return $content;
        }

        return substr_replace($content, $variable, $at + strlen($anchor), 0);
    }

    /**
     * @param string $content
     * @param string $anchor its last occurrence
     * @param list<string> $ends
     * @param string $variable
     *
     * @return string
     */
    private function atLineEnd($content, $anchor, array $ends, $variable)
    {
        $at = strrpos($content, $anchor);

        if ($at === false || $this->holdsOurs($content)) {
            return $content;
        }

        $from = $at + strlen($anchor);
        $end = strlen($content);
        foreach ($ends as $mark) {
            $found = stripos($content, $mark, $from);
            if ($found !== false && $found < $end) {
                $end = $found;
            }
        }

        return substr_replace($content, $variable, $end, 0);
    }

    /**
     * @param string $content
     *
     * @return bool
     */
    private function holdsOurs($content)
    {
        foreach (MailBlocks::VARIABLES as $variable) {
            if (strpos($content, $variable) !== false) {
                return true;
            }
        }

        return false;
    }
}
