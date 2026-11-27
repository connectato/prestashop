<?php

namespace Connectato\PrestaShop\Update;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * A module's version read from its files without running them: the main
 * class's `$this->version = '...'` (as PrestaShop 9's ModuleParser reads
 * it) and `config.xml` (PrestaShop's fallback).
 */
final class PackageVersion
{
    /**
     * @param string $path the main file
     *
     * @return string empty when not found
     */
    public static function fromMainFile($path)
    {
        $code = is_file($path) ? file_get_contents($path) : false;

        if (!is_string($code) || preg_match('/\$this->version\s*=\s*\'([^\']+)\'\s*;/', $code, $match) !== 1) {
            return '';
        }

        return $match[1];
    }

    /**
     * @param string $path the module's `config.xml`
     *
     * @return string empty when not found
     */
    public static function fromConfigXml($path)
    {
        $xml = is_file($path) ? file_get_contents($path) : false;
        $config = is_string($xml) ? @simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET) : false;

        return $config instanceof \SimpleXMLElement && isset($config->version) ? trim((string) $config->version) : '';
    }
}
