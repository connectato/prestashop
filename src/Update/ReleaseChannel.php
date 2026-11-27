<?php

namespace Connectato\PrestaShop\Update;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Where the module's releases are published: the GitHub repository's API
 * (the latest release) and its pages (each release, its files). Production
 * unless the server's environment names another (a test shop pointed at a
 * fake GitHub); a zip from anywhere else still needs the release signature.
 */
final class ReleaseChannel
{
    public const API = 'https://api.github.com/repos/connectato/prestashop';

    public const WEB = 'https://github.com/connectato/prestashop';

    /** @var string */
    private $api;

    /** @var string */
    private $web;

    /**
     * @param string $api
     * @param string $web
     */
    public function __construct($api, $web)
    {
        $this->api = rtrim($api, '/');
        $this->web = rtrim($web, '/');
    }

    /**
     * @return self
     */
    public static function fromEnvironment()
    {
        $api = getenv('CONNECTATO_RELEASES_API');
        $web = getenv('CONNECTATO_RELEASES_WEB');

        return new self(
            is_string($api) && $api !== '' ? $api : self::API,
            is_string($web) && $web !== '' ? $web : self::WEB
        );
    }

    /**
     * GitHub's latest release: the newest that is neither a draft nor a
     * prerelease.
     *
     * @return string
     */
    public function latest()
    {
        return $this->api . '/releases/latest';
    }

    /**
     * A file published on a release, as GitHub names its download address.
     *
     * @param string $tag
     * @param string $name
     *
     * @return string
     */
    public function asset($tag, $name)
    {
        return $this->web . '/releases/download/' . rawurlencode($tag) . '/' . rawurlencode($name);
    }

    /**
     * @param string $tag
     *
     * @return string
     */
    public function page($tag)
    {
        return $this->web . '/releases/tag/' . rawurlencode($tag);
    }

    /**
     * The only scheme a download may use, redirects included.
     *
     * @return string `https` in production
     */
    public function scheme()
    {
        return strtolower((string) parse_url($this->web, PHP_URL_SCHEME));
    }
}
