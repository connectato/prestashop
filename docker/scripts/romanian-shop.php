<?php

/*
 * Development only: makes the shop a Romanian one, as Connectato's delivery
 * options expect (their prices are in RON): PrestaShop's own Romanian
 * localization pack (its currency, language, taxes, states, units), RON as
 * the default currency, Romanian as the default language.
 *
 * php romanian-shop.php
 */
if (PHP_SAPI !== 'cli' || $argc !== 1) {
    exit(1);
}

require '/var/www/html/config/config.inc.php';

// The pack adds currencies through PrestaShop's command bus: the kernel is booted as bin/console boots it.
$kernelClass = class_exists('AdminKernel') ? 'AdminKernel' : 'AppKernel';
$kernel = new $kernelClass('dev', false);
$kernel->boot();
$GLOBALS['kernel'] = $kernel;

$context = Context::getContext();
$context->employee = new Employee(1);

$pack = new LocalizationPack();
$xml = (string) file_get_contents(_PS_ROOT_DIR_ . '/localization/ro.xml');
if (!$pack->loadLocalisationPack($xml, ['currencies', 'languages', 'taxes', 'states', 'units'], false, 'ro')) {
    fwrite(STDERR, implode(PHP_EOL, $pack->getErrors()) . PHP_EOL);
    exit(1);
}

$currency = (int) Currency::getIdByIsoCode('RON');
$language = (int) Language::getIdByIso('ro');
if ($currency === 0 || $language === 0) {
    fwrite(STDERR, 'RON or Romanian is missing after the pack.' . PHP_EOL);
    exit(1);
}

Configuration::updateValue('PS_CURRENCY_DEFAULT', $currency);
Configuration::updateValue('PS_LANG_DEFAULT', $language);
Configuration::updateValue('PS_COUNTRY_DEFAULT', (int) Country::getByIso('RO'));

$employee = new Employee(1);
$employee->id_lang = $language;
$employee->update();

Tools::clearAllCache();

exit(0);
