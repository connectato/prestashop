<?php

namespace Connectato\PrestaShop\Status;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Admin\PageContext;

/**
 * One line of the status panel: a check run when the page opens, bounded in
 * time, and the words of what it found.
 */
interface Check
{
    /**
     * @return CheckResult
     */
    public function run(CheckedShop $shop);

    /**
     * @return string the result as one line, in the employee's language
     */
    public function describe(CheckResult $result, PageContext $page);
}
