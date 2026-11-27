<?php

namespace Connectato\PrestaShop\Tests\Support;

use Connectato\PrestaShop\Update\Installation;
use Connectato\PrestaShop\Update\ReleaseChannel;
use Connectato\PrestaShop\Update\Tree;

/**
 * A shop's `modules/` of its own in a temporary folder, the module in it
 * at some version, and release zips signed with a throwaway key pair: the
 * update runs on real files without touching the shop's own module.
 */
final class ReleaseFixture
{
    public const NAME = 'connectato';

    /** @var string */
    public $root;

    /** @var string */
    public $modulesDir;

    /** @var string */
    public $composerInstalled;

    /** @var non-empty-string */
    private $secretKey;

    /** @var string base64 */
    public $publicKey;

    public function __construct()
    {
        $this->root = sys_get_temp_dir() . '/connectato-update-test-' . bin2hex(random_bytes(6));
        $this->modulesDir = $this->root . '/modules/';
        $this->composerInstalled = $this->root . '/vendor/composer/installed.json';
        mkdir($this->modulesDir, 0755, true);

        $keyPair = sodium_crypto_sign_keypair();
        /** @var non-empty-string $secretKey */
        $secretKey = sodium_crypto_sign_secretkey($keyPair);
        $this->secretKey = $secretKey;
        $this->publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));
    }

    /**
     * @return ReleaseChannel
     */
    public static function channel()
    {
        return new ReleaseChannel('https://api.github.test/repos/connectato/prestashop', 'https://github.test/connectato/prestashop');
    }

    /**
     * @return Installation
     */
    public function installation()
    {
        return new Installation($this->modulesDir, self::NAME, $this->composerInstalled);
    }

    /**
     * @return string
     */
    public function moduleDir()
    {
        return $this->modulesDir . self::NAME;
    }

    /**
     * Puts the module in `modules/` at this version.
     *
     * @param string $version
     * @param array<string, string> $files more files, path in the module => content
     *
     * @return void
     */
    public function install($version, array $files = [])
    {
        foreach (self::files($version, $version) + $files as $path => $content) {
            $target = $this->moduleDir() . '/' . $path;
            if (!is_dir(dirname($target))) {
                mkdir(dirname($target), 0755, true);
            }
            file_put_contents($target, $content);
        }
    }

    /**
     * A release zip: one `connectato/` folder with the module at this version.
     *
     * @param string $version in the main class
     * @param array{config?: string, entries?: array<string, string>, link?: string} $options
     *                                                                                        config.xml's version, more entries (full names), an entry stored as a link
     *
     * @return string the zip's bytes
     */
    public function zip($version, array $options = [])
    {
        $path = $this->root . '/' . bin2hex(random_bytes(6)) . '.zip';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);

        foreach (self::files($version, isset($options['config']) ? $options['config'] : $version) as $name => $content) {
            $zip->addFromString(self::NAME . '/' . $name, $content);
        }

        foreach (isset($options['entries']) ? $options['entries'] : [] as $name => $content) {
            $zip->addFromString($name, $content);
        }

        if (isset($options['link'])) {
            $zip->addFromString($options['link'], '/etc/passwd');
            $zip->setExternalAttributesName($options['link'], \ZipArchive::OPSYS_UNIX, 0120777 << 16);
        }

        $zip->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    /**
     * @param string $bytes
     *
     * @return string the signature file's content, as the release workflow writes it
     */
    public function sign($bytes)
    {
        return base64_encode(sodium_crypto_sign_detached($bytes, $this->secretKey)) . "\n";
    }

    /**
     * @return list<string> what is left beside the module in `modules/`
     */
    public function leftovers()
    {
        $names = scandir($this->modulesDir);

        return array_values(array_diff(is_array($names) ? $names : [], ['.', '..', self::NAME]));
    }

    /**
     * @return void
     */
    public function remove()
    {
        if (is_dir($this->modulesDir)) {
            chmod($this->modulesDir, 0755);
        }
        if (is_dir($this->moduleDir())) {
            chmod($this->moduleDir(), 0755);
        }

        Tree::remove($this->root);
    }

    /**
     * @param string $version
     * @param string $configVersion
     *
     * @return array<string, string>
     */
    private static function files($version, $configVersion)
    {
        return [
            self::NAME . '.php' => "<?php\n\nclass ConnectatoFixture\n{\n    public function __construct()\n    {\n        \$this->version = '" . $version . "';\n    }\n}\n",
            'config.xml' => "<?xml version=\"1.0\" encoding=\"UTF-8\" ?>\n<module>\n    <name>" . self::NAME . "</name>\n    <version><![CDATA[" . $configVersion . "]]></version>\n</module>\n",
            'src/Release.php' => "<?php\n\nreturn '" . $version . "';\n",
        ];
    }
}
