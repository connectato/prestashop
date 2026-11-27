<?php

namespace Connectato\PrestaShop\Update;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The swap's one filesystem step, apart so a test can fail it midway.
 */
interface Files
{
    /**
     * @param string $from
     * @param string $to on the same filesystem
     *
     * @return bool
     */
    public function rename($from, $to);
}
