<?php

namespace Connectato\PrestaShop\Status\Check;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Admin\PageContext;
use Connectato\PrestaShop\Status\Admin\StatusPanel;
use Connectato\PrestaShop\Status\Check;
use Connectato\PrestaShop\Status\CheckedShop;
use Connectato\PrestaShop\Status\CheckResult;
use Connectato\PrestaShop\Status\ConnectatoPing;

/**
 * Connectato answers the signed ping and knows the shop. Its refusals
 * (`AuthenticateStorePlugin`): 401 a store it does not know or a signature
 * it does not take, 409 a store not at work there (paused, awaiting a
 * reconnect, held by the plan).
 */
final class ConnectatoCheck implements Check
{
    public const KNOWN = 'known';

    public const UNREACHABLE = 'unreachable';

    public const UNKNOWN_SHOP = 'unknown_shop';

    public const NOT_AT_WORK = 'not_at_work';

    public const REFUSED = 'refused';

    /** @var ConnectatoPing */
    private $ping;

    public function __construct(ConnectatoPing $ping)
    {
        $this->ping = $ping;
    }

    public function run(CheckedShop $shop)
    {
        $response = $this->ping->answer($shop->connection());

        if ($response->successful()) {
            return CheckResult::ok(self::KNOWN);
        }

        switch ($response->status()) {
            case 0:
                return CheckResult::failed(self::UNREACHABLE);
            case 401:
                return CheckResult::failed(self::UNKNOWN_SHOP);
            case 409:
                return CheckResult::failed(self::NOT_AT_WORK);
            default:
                return CheckResult::failed(self::REFUSED, ['%status%' => (string) $response->status()]);
        }
    }

    public function describe(CheckResult $result, PageContext $page)
    {
        switch ($result->reason()) {
            case self::KNOWN:
                return $page->trans('Connectato is reachable and knows this shop.', [], StatusPanel::DOMAIN);
            case self::UNREACHABLE:
                return $page->trans('Connectato could not be reached.', [], StatusPanel::DOMAIN);
            case self::UNKNOWN_SHOP:
                return $page->trans('Connectato does not know this shop or refused its signature.', [], StatusPanel::DOMAIN);
            case self::NOT_AT_WORK:
                return $page->trans('Connectato knows this shop, but its store is not at work there: paused, waiting for a reconnect or held by the plan.', [], StatusPanel::DOMAIN);
            default:
                return $page->trans('Connectato refused the check (HTTP %status%).', $result->parameters(), StatusPanel::DOMAIN);
        }
    }
}
