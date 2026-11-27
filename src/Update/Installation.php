<?php

namespace Connectato\PrestaShop\Update;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The module where the shop runs it: its folder in `modules/`, the version
 * on disk and the one PrestaShop recorded, and whether the folder may be
 * replaced (writable, not installed by the shop's composer).
 */
final class Installation
{
    public const COMPOSER_PACKAGE = 'connectato/prestashop';

    /** @var string */
    private $modulesDir;

    /** @var string */
    private $name;

    /** @var string */
    private $composerInstalled;

    /**
     * @param string $modulesDir the shop's `modules/`
     * @param string $name the module's folder, as `connectato`
     * @param string $composerInstalled the shop's `vendor/composer/installed.json`
     */
    public function __construct($modulesDir, $name, $composerInstalled)
    {
        $this->modulesDir = rtrim($modulesDir, '/') . '/';
        $this->name = $name;
        $this->composerInstalled = $composerInstalled;
    }

    /**
     * @param string $name
     *
     * @return self
     */
    public static function inShop($name)
    {
        return new self(_PS_MODULE_DIR_, $name, _PS_ROOT_DIR_ . '/vendor/composer/installed.json');
    }

    /**
     * @return string
     */
    public function name()
    {
        return $this->name;
    }

    /**
     * @return string
     */
    public function moduleDir()
    {
        return $this->modulesDir . $this->name;
    }

    /**
     * The version of the files on disk, as PrestaShop 9 reads it.
     *
     * @return string
     */
    public function installedVersion()
    {
        return PackageVersion::fromMainFile($this->moduleDir() . '/' . $this->name . '.php');
    }

    /**
     * The version PrestaShop recorded at its last install or upgrade.
     *
     * @return string empty when the module is not installed
     */
    public function registeredVersion()
    {
        $version = \Db::getInstance()->getValue(
            'SELECT `version` FROM `' . _DB_PREFIX_ . "module` WHERE `name` = '" . pSQL($this->name) . "'"
        );

        return is_string($version) ? $version : '';
    }

    /**
     * Renaming the folder needs both: `modules/` for its entries, the folder
     * itself for its `..`.
     *
     * @return bool
     */
    public function isWritable()
    {
        return is_writable($this->modulesDir) && is_writable($this->moduleDir());
    }

    /**
     * Whether the shop's composer installed this folder: its next install
     * would put back the version it holds.
     *
     * @return bool
     */
    public function isComposerManaged()
    {
        $json = is_file($this->composerInstalled) ? json_decode((string) file_get_contents($this->composerInstalled), true) : null;
        // Composer 2 lists the packages under `packages`, composer 1 at the root.
        $packages = is_array($json) && isset($json['packages']) && is_array($json['packages']) ? $json['packages'] : (is_array($json) ? $json : []);
        $moduleDir = realpath($this->moduleDir());

        foreach ($packages as $package) {
            if (!is_array($package) || !isset($package['name']) || $package['name'] !== self::COMPOSER_PACKAGE) {
                continue;
            }

            $installPath = isset($package['install-path']) && is_string($package['install-path'])
                ? realpath(dirname($this->composerInstalled) . '/' . $package['install-path'])
                : false;

            if ($installPath === false || $installPath === $moduleDir) {
                return true;
            }
        }

        return false;
    }

    /**
     * A new, empty folder beside the module's, on the same filesystem so a
     * rename between them is atomic. Its name starts with a dot and holds no
     * `<name>.php`, so PrestaShop never lists it as a module.
     *
     * @return string|null
     */
    public function newWorkDir()
    {
        $path = $this->modulesDir . '.' . $this->name . '-update-' . bin2hex(random_bytes(8));

        if (!@mkdir($path, 0755)) {
            return null;
        }

        // Nothing in it is served, on Apache.
        file_put_contents($path . '/.htaccess', "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");

        return $path;
    }
}
