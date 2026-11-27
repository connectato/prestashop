<?php

namespace Connectato\PrestaShop\Tests\Support\Pickup;

/**
 * A buyer's session in the shop's front office, as their browser sends it:
 * the shop's own cookie, holding the cart and the language, sealed the way
 * PrestaShop's Cookie seals it (its checksum with `_COOKIE_IV_`, encrypted
 * with `_NEW_COOKIE_KEY_`), named as the front office names it for the
 * shop's address.
 */
final class ShopSession
{
    /**
     * The `Cookie:` header of a session holding the cart.
     *
     * @param int $shopId
     * @param int $languageId
     *
     * @return string
     */
    public static function header($shopId, \Cart $cart, $languageId)
    {
        $content = '';
        foreach ([
            'date_add' => date('Y-m-d H:i:s'),
            'id_lang' => (int) $languageId,
            'id_currency' => (int) $cart->id_currency,
            'id_cart' => (int) $cart->id,
        ] as $key => $value) {
            $content .= $key . '|' . $value . '¤';
        }
        $content .= 'checksum|' . hash('sha256', _COOKIE_IV_ . $content);

        return 'Cookie: ' . self::name($shopId) . '=' . (new \PhpEncryption(_NEW_COOKIE_KEY_))->encrypt($content);
    }

    /**
     * The front office's cookie name for the shop, read from PrestaShop's
     * own Cookie as a request to the shop's address builds it.
     *
     * @param int $shopId
     *
     * @return string
     */
    private static function name($shopId)
    {
        $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : null;
        $_SERVER['HTTP_HOST'] = \Tools::getShopDomain();

        try {
            $cookie = new \Cookie('ps-s' . (int) $shopId, '', null, null, false, (bool) \Configuration::get('PS_SSL_ENABLED'));
            $cookie->disallowWriting();

            return $cookie->getName();
        } finally {
            if ($host === null) {
                unset($_SERVER['HTTP_HOST']);
            } else {
                $_SERVER['HTTP_HOST'] = $host;
            }
        }
    }
}
