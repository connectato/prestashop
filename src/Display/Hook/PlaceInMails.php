<?php

namespace Connectato\PrestaShop\Display\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Display\Mail\MailPlacement;
use Connectato\PrestaShop\Hook\HookHandler;

/**
 * `actionEmailAddAfterContent` (Mail::send, 8.0 to 9.x, the template read,
 * its variables not filled yet): the delivery's variables placed in the
 * order confirmation and the shipped email (MailPlacement).
 */
final class PlaceInMails implements HookHandler
{
    /** @var MailPlacement */
    private $placement;

    public function __construct(MailPlacement $placement)
    {
        $this->placement = $placement;
    }

    public function handle(array $params)
    {
        if (!isset($params['template'], $params['template_html'], $params['template_txt'])
            || !is_string($params['template']) || !is_string($params['template_html']) || !is_string($params['template_txt'])) {
            return null;
        }

        list($html, $txt) = $this->placement->place($params['template'], $params['template_html'], $params['template_txt']);

        // References to Mail::send's own templates: written through.
        $params['template_html'] = $html;
        $params['template_txt'] = $txt;

        return null;
    }
}
