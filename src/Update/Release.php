<?php

namespace Connectato\PrestaShop\Update;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * One published release: its version and its tag (`v` + the version).
 * Versions are X.Y.Z only: PrestaShop skips an upgrade script whose version
 * holds a dash (Module::loadUpgradeVersionList).
 */
final class Release
{
    public const VERSION_PATTERN = '/^\d+\.\d+\.\d+$/';

    /** @var string */
    private $version;

    /**
     * @param string $version as `1.2.0`
     */
    public function __construct($version)
    {
        $this->version = $version;
    }

    /**
     * @param string $tag as `v1.2.0`
     *
     * @return self|null null when the tag is not `v` + an X.Y.Z version
     */
    public static function fromTag($tag)
    {
        if (strpos($tag, 'v') !== 0 || preg_match(self::VERSION_PATTERN, substr($tag, 1)) !== 1) {
            return null;
        }

        return new self(substr($tag, 1));
    }

    /**
     * @return string
     */
    public function version()
    {
        return $this->version;
    }

    /**
     * @return string
     */
    public function tag()
    {
        return 'v' . $this->version;
    }

    /**
     * @param string $installed
     *
     * @return bool
     */
    public function isNewerThan($installed)
    {
        return version_compare($this->version, $installed, '>');
    }
}
