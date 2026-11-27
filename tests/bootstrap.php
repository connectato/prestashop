<?php

/*
 * The tests run inside a shop's container (docker/compose.yml): PrestaShop
 * is booted as bin/console boots it, kernel included (a module's install
 * reaches the Symfony translator), then the module's autoloader is added.
 */
$root = getenv('_PS_ROOT_DIR_') ?: '/var/www/html';

require_once $root . '/config/config.inc.php';

// PrestaShop 9 split the kernel per application; 8 has AppKernel only.
$kernelClass = class_exists('AdminKernel') ? 'AdminKernel' : 'AppKernel';
$kernel = new $kernelClass('dev', false);
$kernel->boot();
$GLOBALS['kernel'] = $kernel;

require_once dirname(__DIR__) . '/vendor/autoload.php';
