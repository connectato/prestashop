<?php

namespace Connectato\PrestaShop\Support;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Where Connectato lives: the app the merchant is sent to, and the API the
 * module calls. Production unless the server's environment names another
 * (a development shop pointed at a local Connectato).
 */
final class Endpoints
{
    public const APP = 'https://connectato.com';

    public const API = 'https://api.connectato.com';

    /** @var string */
    private $app;

    /** @var string */
    private $api;

    /**
     * @param string $app
     * @param string $api
     */
    public function __construct($app, $api)
    {
        $this->app = rtrim($app, '/');
        $this->api = rtrim($api, '/');
    }

    /**
     * @return self
     */
    public static function fromEnvironment()
    {
        $app = getenv('CONNECTATO_APP_URL');
        $api = getenv('CONNECTATO_API_URL');

        return new self(
            is_string($app) && $app !== '' ? $app : self::APP,
            is_string($api) && $api !== '' ? $api : self::API
        );
    }

    /**
     * Where the merchant connects this shop: Connectato's install entry for
     * a PrestaShop store.
     *
     * @return string
     */
    public function install()
    {
        return $this->app . '/integrations/store/prestashop/install';
    }

    /**
     * @param string $path a plugin API path, as `connect` or `ping`
     *
     * @return string
     */
    public function plugin($path)
    {
        return $this->api . '/plugin/v1/' . ltrim($path, '/');
    }
}
