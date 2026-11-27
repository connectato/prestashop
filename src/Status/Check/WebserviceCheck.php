<?php

namespace Connectato\PrestaShop\Status\Check;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Admin\PageContext;
use Connectato\PrestaShop\Status\Admin\StatusPanel;
use Connectato\PrestaShop\Status\ApiProbe;
use Connectato\PrestaShop\Status\Check;
use Connectato\PrestaShop\Status\CheckedShop;
use Connectato\PrestaShop\Status\CheckResult;

/**
 * The Webservice is on for the shop and its API answers, as PrestaShop's
 * Webservice, at the address Connectato calls.
 */
final class WebserviceCheck implements Check
{
    public const OFF = 'off';

    public const UNREACHABLE = 'unreachable';

    /** Something answered at the API's address, not the Webservice (rewriting off, a page of the server). */
    public const FOREIGN = 'foreign';

    public const ANSWERS = 'answers';

    /** @var ApiProbe */
    private $probe;

    public function __construct(ApiProbe $probe)
    {
        $this->probe = $probe;
    }

    public function run(CheckedShop $shop)
    {
        $url = ['%url%' => $shop->apiUrl()];

        if (!\Configuration::get('PS_WEBSERVICE', null, null, $shop->shopId())) {
            return CheckResult::failed(self::OFF);
        }

        $answer = $this->probe->answer($shop);

        if ($answer->status() === 0) {
            return CheckResult::failed(self::UNREACHABLE, $url);
        }

        if ($answer->disabled()) {
            return CheckResult::failed(self::OFF);
        }

        return $answer->fromPrestaShop()
            ? CheckResult::ok(self::ANSWERS, $url)
            : CheckResult::failed(self::FOREIGN, $url + ['%status%' => (string) $answer->status()]);
    }

    public function describe(CheckResult $result, PageContext $page)
    {
        switch ($result->reason()) {
            case self::ANSWERS:
                return $page->trans('The Webservice is on and answers at %url%.', $result->parameters(), StatusPanel::DOMAIN);
            case self::OFF:
                return $page->trans('The Webservice is off for this shop.', [], StatusPanel::DOMAIN);
            case self::UNREACHABLE:
                return $page->trans('The shop\'s API did not answer at %url%.', $result->parameters(), StatusPanel::DOMAIN);
            default:
                return $page->trans('The address %url% answered HTTP %status%, not as PrestaShop\'s Webservice.', $result->parameters(), StatusPanel::DOMAIN);
        }
    }
}
