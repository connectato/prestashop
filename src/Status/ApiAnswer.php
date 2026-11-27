<?php

namespace Connectato\PrestaShop\Status;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Api\Response;

/**
 * The shop's answer to a call to its own Webservice, read as PrestaShop
 * writes it (webservice/dispatcher.php and WebserviceRequest, 8.0 to 9.2):
 * - a call whose key never reached PHP is stopped by the dispatcher itself:
 *   a bare `401 Unauthorized`, PrestaShop's realm in `WWW-Authenticate`;
 * - every call that reached WebserviceRequest, refused or not, carries
 *   `X-Powered-By: PrestaShop Webservice`; the Webservice switched off
 *   answers 503 (code 22, its only 503).
 */
final class ApiAnswer
{
    public const WEBSERVICE_MARK = 'PrestaShop Webservice';

    public const DISABLED_STATUS = 503;

    /** @var Response */
    private $response;

    public function __construct(Response $response)
    {
        $this->response = $response;
    }

    /**
     * @return int 0 when nothing answered
     */
    public function status()
    {
        return $this->response->status();
    }

    /**
     * WebserviceRequest answered: the dispatcher had a key.
     *
     * @return bool
     */
    public function fromWebservice()
    {
        return stripos($this->response->header('X-Powered-By'), self::WEBSERVICE_MARK) !== false;
    }

    /**
     * The dispatcher answered that it received no key.
     *
     * @return bool
     */
    public function noKeyReceived()
    {
        return $this->response->status() === 401
            && !$this->fromWebservice()
            && stripos($this->response->header('WWW-Authenticate'), self::WEBSERVICE_MARK) !== false;
    }

    /**
     * PrestaShop's Webservice answered, whatever it said.
     *
     * @return bool
     */
    public function fromPrestaShop()
    {
        return $this->fromWebservice() || $this->noKeyReceived();
    }

    /**
     * @return bool
     */
    public function disabled()
    {
        return $this->fromWebservice() && $this->response->status() === self::DISABLED_STATUS;
    }
}
