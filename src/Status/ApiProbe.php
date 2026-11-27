<?php

namespace Connectato\PrestaShop\Status;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Api\Transport;

/**
 * One call to the shop's own Webservice root, through its public address
 * and with the module's key in the `Authorization` header, as Connectato
 * calls it: whether the API answers and whether the header reaches PHP come
 * from the same answer, made once per page.
 *
 * The root is asked in XML: 9.2.1 fails on the root in JSON
 * (WebserviceOutputJSON::overrideContent, a TypeError).
 */
final class ApiProbe
{
    public const TIMEOUT_SECONDS = 5;

    /**
     * Sent when the module's key is gone: of the length PrestaShop takes
     * (32), so the Webservice answers "not active" when it arrives.
     */
    public const ABSENT_KEY = 'CONNECTATOSTATUSNOKEY00000000000';

    /** @var Transport */
    private $transport;

    /** @var ModuleWebserviceKey */
    private $keys;

    /** @var array<string, ApiAnswer> by the API's address */
    private $answers = [];

    public function __construct(Transport $transport, ModuleWebserviceKey $keys)
    {
        $this->transport = $transport;
        $this->keys = $keys;
    }

    /**
     * @return ApiAnswer
     */
    public function answer(CheckedShop $shop)
    {
        $url = $shop->apiUrl();

        if (!isset($this->answers[$url])) {
            $account = $this->keys->find($shop->shopId());
            $key = $account !== null && (string) $account->key !== '' ? (string) $account->key : self::ABSENT_KEY;

            $this->answers[$url] = new ApiAnswer($this->transport->send('GET', $url, [
                'Authorization' => 'Basic ' . base64_encode($key . ':'),
            ], '', self::TIMEOUT_SECONDS));
        }

        return $this->answers[$url];
    }
}
