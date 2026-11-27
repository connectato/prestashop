<?php

namespace Connectato\PrestaShop\Events;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Whether the request can hand its answer to the browser before it goes on
 * working, and doing so: PHP-FPM (`fastcgi_finish_request`) and LiteSpeed
 * (`litespeed_finish_request`) can; Apache's mod_php and others cannot.
 */
class RequestEnd
{
    /**
     * @return bool
     */
    public function canAnswerFirst()
    {
        return function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
    }

    /**
     * @return void
     */
    public function answerFirst()
    {
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
    }

    /**
     * Whether a buyer waits on this request: a storefront page, not the back
     * office, the command line or the module's own flush call.
     *
     * @return bool
     */
    public function buyerWaits()
    {
        $context = \Context::getContext();

        return $context !== null
            && $context->controller instanceof \FrontController
            && get_class($context->controller) !== 'ConnectatoFlushModuleFrontController';
    }
}
