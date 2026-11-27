<?php

namespace Connectato\PrestaShop\Update;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Whether a zip is one module folder and nothing else, every entry safe to
 * extract: PrestaShop 9's SafeZipExtractor checks the same before it writes
 * anything, PrestaShop 8.0's Tools::ZipExtract checks nothing.
 */
final class ArchiveCheck
{
    private const FILE_TYPE_MASK = 0170000;

    private const SYMBOLIC_LINK = 0120000;

    /**
     * @param string $path
     * @param string $folder the only top level folder allowed, as `connectato`
     *
     * @return bool
     */
    public static function isModuleFolder($path, $folder)
    {
        $zip = new \ZipArchive();

        if ($zip->open($path) !== true) {
            return false;
        }

        $safe = $zip->numFiles > 0;

        for ($index = 0; $safe && $index < $zip->numFiles; ++$index) {
            $name = $zip->getNameIndex($index);
            $safe = is_string($name) && self::isSafeName($name, $folder) && !self::isLink($zip, $index);
        }

        $zip->close();

        return $safe;
    }

    /**
     * @param string $name
     * @param string $folder
     *
     * @return bool
     */
    private static function isSafeName($name, $folder)
    {
        if (strpos($name, $folder . '/') !== 0 || strpos($name, "\0") !== false || strpos($name, '\\') !== false) {
            return false;
        }

        foreach (explode('/', $name) as $segment) {
            if ($segment === '..' || $segment === '.') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param int $index
     *
     * @return bool
     */
    private static function isLink(\ZipArchive $zip, $index)
    {
        $system = 0;
        $attributes = 0;

        if (!$zip->getExternalAttributesIndex($index, $system, $attributes) || !is_int($attributes)) {
            return false;
        }

        return $system === \ZipArchive::OPSYS_UNIX && (($attributes >> 16) & self::FILE_TYPE_MASK) === self::SYMBOLIC_LINK;
    }
}
