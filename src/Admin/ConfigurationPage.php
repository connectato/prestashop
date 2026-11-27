<?php

namespace Connectato\PrestaShop\Admin;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The module's page in the back office (its "Configure"): the panels the
 * features contribute, in order, acting on one shop at a time (one
 * Connectato store per shop). Every other setting lives in Connectato.
 */
final class ConfigurationPage
{
    public const DOMAIN = 'Modules.Connectato.Admin';

    public const MESSAGES = 'views/templates/admin/messages.tpl';

    /** @var \Module */
    private $module;

    /** @var list<AdminPanel> */
    private $panels;

    /** @var ActionToken */
    private $tokens;

    /**
     * @param list<AdminPanel> $panels
     */
    public function __construct(\Module $module, array $panels, ActionToken $tokens)
    {
        $this->module = $module;
        $this->panels = $panels;
        $this->tokens = $tokens;
    }

    /**
     * @return string
     */
    public function render()
    {
        $context = \Context::getContext();

        if ($context === null || $context->shop === null || $context->link === null) {
            throw new \LogicException('The back office has no shop or link in its context.');
        }

        $employeeId = $context->employee instanceof \Employee ? (int) $context->employee->id : 0;
        $page = new PageContext(
            $context,
            $context->shop,
            $context->link,
            $this->pageUrl($context->link),
            $this->tokens->forEmployee($employeeId),
            $this->module->getLocalPath()
        );

        if (\Shop::isFeatureActive() && \Shop::getContext() !== \Shop::CONTEXT_SHOP) {
            return $this->messages($page, [['warning', $page->trans('No shop is selected: the connection to Connectato is set per shop.', [], self::DOMAIN)]]);
        }

        $messages = $this->handle($page, $employeeId);
        $html = '';
        foreach ($this->panels as $panel) {
            $html .= $panel->render($page);
        }

        return $this->messages($page, $messages) . $html;
    }

    /**
     * A form posted by one panel (after the module's own token), else a
     * plain visit every panel may recognize.
     *
     * @param int $employeeId
     *
     * @return list<array{0: string, 1: string}>
     */
    private function handle(PageContext $page, $employeeId)
    {
        if (\Tools::isSubmit('connectato_action')) {
            if (!$this->tokens->isValid(\Tools::getValue('connectato_token'), $employeeId)) {
                return [['danger', $page->trans('The form expired.', [], self::DOMAIN)]];
            }

            foreach ($this->panels as $panel) {
                if ($panel->key() === $page->input('connectato_panel')) {
                    return $panel->handle($page, $page->input('connectato_action'));
                }
            }

            return [];
        }

        $messages = [];
        foreach ($this->panels as $panel) {
            $messages = array_merge($messages, $panel->arrive($page));
        }

        return $messages;
    }

    /**
     * This page's absolute address on the shop's own host.
     *
     * @return string
     */
    private function pageUrl(\Link $links)
    {
        $link = $links->getAdminLink('AdminModules', true, [], ['configure' => (string) $this->module->name]);

        if (preg_match('#^https?://#i', $link) === 1) {
            return $link;
        }

        $origin = \Tools::getShopDomainSsl(true);

        return strpos($link, '/') === 0
            ? $origin . $link
            : $origin . __PS_BASE_URI__ . basename(_PS_ADMIN_DIR_) . '/' . $link;
    }

    /**
     * @param list<array{0: string, 1: string}> $messages
     *
     * @return string
     */
    private function messages(PageContext $page, array $messages)
    {
        return $messages === [] ? '' : $page->render(self::MESSAGES, '', ['messages' => $messages]);
    }
}
