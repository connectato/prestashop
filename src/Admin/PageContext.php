<?php

namespace Connectato\PrestaShop\Admin;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The configuration page as a panel sees it: the shop it acts on, the
 * page's own address (where forms post and returns land), the employee's
 * form token, and helpers to translate and render.
 */
final class PageContext
{
    /** @var \Context */
    private $context;

    /** @var \Shop */
    private $shop;

    /** @var \Link */
    private $link;

    /** @var string */
    private $url;

    /** @var string */
    private $token;

    /** @var string */
    private $modulePath;

    /**
     * @param string $url
     * @param string $token
     * @param string $modulePath
     */
    public function __construct(\Context $context, \Shop $shop, \Link $link, $url, $token, $modulePath)
    {
        $this->context = $context;
        $this->shop = $shop;
        $this->link = $link;
        $this->url = $url;
        $this->token = $token;
        $this->modulePath = $modulePath;
    }

    /**
     * @return int
     */
    public function shopId()
    {
        return (int) $this->shop->id;
    }

    /**
     * @return \Shop
     */
    public function shop()
    {
        return $this->shop;
    }

    /**
     * @return \Link
     */
    public function link()
    {
        return $this->link;
    }

    /**
     * @return string this page's absolute address, on the shop's own host
     */
    public function url()
    {
        return $this->url;
    }

    /**
     * The shop's address as buyers reach it.
     *
     * @return string
     */
    public function shopUrl()
    {
        $url = $this->shop->getBaseURL(true);

        return is_string($url) ? $url : '';
    }

    /**
     * @return string
     */
    public function token()
    {
        return $this->token;
    }

    /**
     * A request value as text, empty when missing or not text.
     *
     * @param string $name
     *
     * @return string
     */
    public function input($name)
    {
        $value = \Tools::getValue($name);

        return is_string($value) ? $value : '';
    }

    /**
     * @param string $text
     * @param array<string, string> $parameters
     * @param string $domain as `Modules.Connectato.Admin`
     *
     * @return string
     */
    public function trans($text, array $parameters, $domain)
    {
        return (string) $this->context->getTranslator()->trans($text, $parameters, $domain);
    }

    /**
     * Renders one of the module's templates; the panel's variables under
     * `connectato`, with the page's form address and token beside them.
     *
     * @param string $template from the module's root, as `views/templates/admin/connection.tpl`
     * @param string $panel the panel's key, posted back by its forms
     * @param array<string, mixed> $variables
     *
     * @return string
     */
    public function render($template, $panel, array $variables)
    {
        $smarty = $this->context->smarty;

        if ($smarty === null) {
            throw new \LogicException('The back office has no Smarty in its context.');
        }

        $smarty->assign(['connectato' => $variables + [
            'panel' => $panel,
            'form_action' => $this->url,
            'form_token' => $this->token,
        ]]);

        return (string) $smarty->fetch($this->modulePath . $template);
    }
}
