<?php

namespace Connectato\PrestaShop\Update;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * A folder and everything under it, walked without following links: a link
 * is removed itself, never what it points to.
 */
final class Tree
{
    /**
     * @param string $path
     *
     * @return bool
     */
    public static function remove($path)
    {
        if (is_link($path) || is_file($path)) {
            return @unlink($path);
        }

        if (!is_dir($path)) {
            return true;
        }

        $removed = true;
        foreach (self::children($path) as $child) {
            $removed = self::remove($child) && $removed;
        }

        return @rmdir($path) && $removed;
    }

    /**
     * @param string $path
     *
     * @return list<string> every PHP file under the folder
     */
    public static function phpFiles($path)
    {
        if (is_link($path)) {
            return [];
        }

        if (is_file($path)) {
            return substr($path, -4) === '.php' ? [$path] : [];
        }

        $files = [];
        foreach (is_dir($path) ? self::children($path) : [] as $child) {
            $files = array_merge($files, self::phpFiles($child));
        }

        return $files;
    }

    /**
     * Forgets the cached code of each file, so the next request compiles
     * what is on disk even where opcache never checks timestamps.
     *
     * @param list<string> $files
     *
     * @return void
     */
    public static function invalidateOpcache(array $files)
    {
        if (function_exists('opcache_invalidate')) {
            foreach ($files as $file) {
                @opcache_invalidate($file, true);
            }
        }

        clearstatcache(true);
    }

    /**
     * @param string $path
     *
     * @return list<string>
     */
    private static function children($path)
    {
        $names = @scandir($path);
        $children = [];

        foreach (is_array($names) ? $names : [] as $name) {
            if ($name !== '.' && $name !== '..') {
                $children[] = rtrim($path, '/') . '/' . $name;
            }
        }

        return $children;
    }
}
