<?php

namespace Connectato\PrestaShop\Display\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Display\Mail\MailBlocks;
use Connectato\PrestaShop\Hook\HookHandler;

/**
 * `actionGetExtraMailTemplateVars` (Mail::send, 8.0 to 9.x, after the
 * template is read and before its variables are filled): the delivery's
 * variables for every email, filled for one about an order (`{id_order}`)
 * delivered through Connectato, in the email's language.
 */
final class AddMailVariables implements HookHandler
{
    /** @var MailBlocks */
    private $blocks;

    public function __construct(MailBlocks $blocks)
    {
        $this->blocks = $blocks;
    }

    public function handle(array $params)
    {
        if (!array_key_exists('extra_template_vars', $params) || !is_array($params['extra_template_vars'])) {
            return null;
        }

        $variables = isset($params['template_vars']) && is_array($params['template_vars']) ? $params['template_vars'] : [];
        $orderId = isset($variables['{id_order}']) ? $variables['{id_order}'] : null;
        $languageId = isset($params['id_lang']) && is_numeric($params['id_lang']) ? (int) $params['id_lang'] : 0;

        // A reference to Mail::send's own array: written through.
        $params['extra_template_vars'] = array_merge($params['extra_template_vars'], $this->blocks->variables($orderId, $languageId));

        return null;
    }
}
