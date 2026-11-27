<?php

/*
 * The module as the release reads it, without running PrestaShop: the main
 * class's metadata and the updater's public key, read from the source.
 */
final class ReleaseModule
{
    public const NAME = 'connectato';

    /**
     * @param string $root the repository (or a build tree)
     *
     * @return array{name: string, displayName: string, version: string, description: string, author: string, tab: string, need_instance: int, is_configurable: int}
     */
    public static function metadata($root)
    {
        $code = self::read($root . '/' . self::NAME . '.php');

        return [
            'name' => self::match($code, '/\$this->name\s*=\s*\'([^\']+)\'/'),
            'displayName' => self::match($code, '/\$this->displayName\s*=\s*\'([^\']+)\'/'),
            'version' => self::version($root),
            'description' => self::match($code, '/\$this->description\s*=\s*\$this->trans\(\s*\'((?:[^\'\\\\]|\\\\.)+)\'/'),
            'author' => self::match($code, '/\$this->author\s*=\s*\'([^\']+)\'/'),
            'tab' => self::match($code, '/\$this->tab\s*=\s*\'([^\']+)\'/'),
            'need_instance' => (int) self::match($code, '/\$this->need_instance\s*=\s*(\d+)/'),
            'is_configurable' => preg_match('/function\s+getContent\s*\(/', $code) === 1 ? 1 : 0,
        ];
    }

    /**
     * @param string $root
     *
     * @return string the main class's `$this->version`, X.Y.Z
     */
    public static function version($root)
    {
        $version = self::match(self::read($root . '/' . self::NAME . '.php'), '/\$this->version\s*=\s*\'([^\']+)\'\s*;/');

        if (preg_match('/^\d+\.\d+\.\d+$/', $version) !== 1) {
            throw new RuntimeException(sprintf('The module version "%s" is not X.Y.Z.', $version));
        }

        return $version;
    }

    /**
     * @param string $root
     *
     * @return string base64 of the 32 public bytes the updater checks with
     */
    public static function publicKey($root)
    {
        return self::match(self::read($root . '/src/Update/ReleaseSignature.php'), '/PUBLIC_KEY\s*=\s*\'([^\']+)\'/');
    }

    /**
     * PrestaShop's own config.xml for the module (Module::_generateConfigXml).
     *
     * @param array{name: string, displayName: string, version: string, description: string, author: string, tab: string, need_instance: int, is_configurable: int} $module
     *
     * @return string
     */
    public static function configXml(array $module)
    {
        $text = static function ($value) {
            return str_replace('&amp;', '&', htmlentities($value, ENT_COMPAT, 'UTF-8'));
        };

        return '<?xml version="1.0" encoding="UTF-8" ?>
<module>
    <name>' . $module['name'] . '</name>
    <displayName><![CDATA[' . $text($module['displayName']) . ']]></displayName>
    <version><![CDATA[' . $module['version'] . ']]></version>
    <description><![CDATA[' . $text($module['description']) . ']]></description>
    <author><![CDATA[' . $text($module['author']) . ']]></author>
    <tab><![CDATA[' . $text($module['tab']) . ']]></tab>
    <is_configurable>' . $module['is_configurable'] . '</is_configurable>
    <need_instance>' . $module['need_instance'] . '</need_instance>
</module>
';
    }

    /**
     * @param string $path
     *
     * @return string
     */
    private static function read($path)
    {
        $content = is_file($path) ? file_get_contents($path) : false;

        if (!is_string($content)) {
            throw new RuntimeException(sprintf('%s cannot be read.', $path));
        }

        return $content;
    }

    /**
     * @param string $subject
     * @param string $pattern
     *
     * @return string
     */
    private static function match($subject, $pattern)
    {
        if (preg_match($pattern, $subject, $match) !== 1) {
            throw new RuntimeException(sprintf('The main class has no match for %s.', $pattern));
        }

        return stripslashes($match[1]);
    }
}
