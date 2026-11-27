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
 * The `Authorization` header Connectato sends its key in reaches PHP: some
 * servers (PHP as CGI or FastCGI without the pass-through rule) drop it, and
 * the dispatcher then answers that it got no key. Read from the probe's
 * answer, which sends the key only in that header.
 */
final class AuthorizationHeaderCheck implements Check
{
    public const REACHES = 'reaches';

    public const DROPPED = 'dropped';

    public const UNCHECKED = 'unchecked';

    /** @var ApiProbe */
    private $probe;

    public function __construct(ApiProbe $probe)
    {
        $this->probe = $probe;
    }

    public function run(CheckedShop $shop)
    {
        $answer = $this->probe->answer($shop);

        if ($answer->noKeyReceived()) {
            return CheckResult::failed(self::DROPPED);
        }

        return $answer->fromWebservice() ? CheckResult::ok(self::REACHES) : CheckResult::unknown(self::UNCHECKED);
    }

    public function describe(CheckResult $result, PageContext $page)
    {
        switch ($result->reason()) {
            case self::REACHES:
                return $page->trans('The Authorization header reaches PrestaShop.', [], StatusPanel::DOMAIN);
            case self::DROPPED:
                return $page->trans('The web server does not pass the Authorization header on to PrestaShop.', [], StatusPanel::DOMAIN);
            default:
                return $page->trans('The Authorization header was not checked: the shop\'s Webservice did not answer.', [], StatusPanel::DOMAIN);
        }
    }
}
