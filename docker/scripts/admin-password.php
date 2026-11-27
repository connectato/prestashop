<?php

/*
 * Development only (make tunnel): sets the first employee's password.
 *
 * php admin-password.php <password>
 */
if (PHP_SAPI !== 'cli' || $argc !== 2) {
    exit(1);
}

require '/var/www/html/config/config.inc.php';

$employee = new Employee(1);
$employee->passwd = PrestaShop\PrestaShop\Adapter\ServiceLocator::get(PrestaShop\PrestaShop\Core\Crypto\Hashing::class)->hash($argv[1]);

exit($employee->update() ? 0 : 1);
