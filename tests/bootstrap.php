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
// Its dev environment with debug, as bin/console's default: dev without debug
// is neither the console's nor the back office's (prod), and on 8.1 and 8.2
// the Symfony cache rebuilt after an install fails in it.
$kernel = new $kernelClass('dev', true);
$kernel->boot();
$GLOBALS['kernel'] = $kernel;

require_once dirname(__DIR__) . '/vendor/autoload.php';
