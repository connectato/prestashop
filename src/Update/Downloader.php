<?php

namespace Connectato\PrestaShop\Update;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Fetches one release file. Never throws: a failed download is null.
 */
interface Downloader
{
    /**
     * @param string $url
     *
     * @return string|null the file's bytes, null when it could not be fetched whole
     */
    public function get($url);
}
