<?php

/*
 * Development only (make tunnel): moves the shop to another domain, over
 * HTTPS or not, and rewrites what depends on it.
 *
 * php shop-domain.php <domain> <ssl: 0|1>
 */
if (PHP_SAPI !== 'cli' || $argc !== 3) {
    exit(1);
}

require '/var/www/html/config/config.inc.php';

$domain = $argv[1];
$ssl = $argv[2] === '1' ? 1 : 0;

Db::getInstance()->update('shop_url', ['domain' => pSQL($domain), 'domain_ssl' => pSQL($domain)]);
Configuration::updateGlobalValue('PS_SHOP_DOMAIN', $domain);
Configuration::updateGlobalValue('PS_SHOP_DOMAIN_SSL', $domain);
Configuration::updateGlobalValue('PS_SSL_ENABLED', $ssl);
Configuration::updateGlobalValue('PS_SSL_ENABLED_EVERYWHERE', $ssl);

exit(Tools::generateHtaccess() ? 0 : 1);
