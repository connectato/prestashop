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
 * The module's version against the latest release Connectato names on its
 * signed answers (`Connectato-Plugin-Latest`), compared as versions.
 */
final class VersionCheck implements Check
{
    public const LATEST_HEADER = 'Connectato-Plugin-Latest';

    /** A version as releases are named: digits and dots, an optional pre-release or build after `-` or `+`. */
    public const VERSION_PATTERN = '/^\d+(\.\d+)*([-+][0-9A-Za-z.+-]+)?$/';

    public const LATEST = 'latest';

    public const AHEAD = 'ahead';

    public const BEHIND = 'behind';

    public const NO_ANSWER = 'no_answer';

    public const NOT_NAMED = 'not_named';

    /** @var ConnectatoPing */
    private $ping;

    /** @var string */
    private $version;

    /**
     * @param string $version the module's own
     */
    public function __construct(ConnectatoPing $ping, $version)
    {
        $this->ping = $ping;
        $this->version = $version;
    }

    public function run(CheckedShop $shop)
    {
        $response = $this->ping->answer($shop->connection());

        if (!$response->successful()) {
            return CheckResult::unknown(self::NO_ANSWER);
        }

        $latest = trim($response->header(self::LATEST_HEADER));

        if (preg_match(self::VERSION_PATTERN, $latest) !== 1) {
            return CheckResult::unknown(self::NOT_NAMED);
        }

        $versions = ['%current%' => $this->version, '%latest%' => $latest];
        $order = version_compare($this->version, $latest);

        if ($order < 0) {
            return CheckResult::warning(self::BEHIND, $versions);
        }

        return CheckResult::ok($order > 0 ? self::AHEAD : self::LATEST, $versions);
    }

    public function describe(CheckResult $result, PageContext $page)
    {
        switch ($result->reason()) {
            case self::LATEST:
                return $page->trans('The module is at the latest release, %current%.', $result->parameters(), StatusPanel::DOMAIN);
            case self::AHEAD:
                return $page->trans('The module, at %current%, is newer than the latest release, %latest%.', $result->parameters(), StatusPanel::DOMAIN);
            case self::BEHIND:
                return $page->trans('Release %latest% is out; this shop runs %current%.', $result->parameters(), StatusPanel::DOMAIN);
            case self::NO_ANSWER:
                return $page->trans('The latest release is not known: the check with Connectato failed.', [], StatusPanel::DOMAIN);
            default:
                return $page->trans('Connectato names no latest release.', [], StatusPanel::DOMAIN);
        }
    }
}
