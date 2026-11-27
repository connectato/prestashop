<?php

/*
 * Prints the module's version (the main class's), as the release tag must
 * name it: `v` + this.
 */
require __DIR__ . '/Module.php';

echo ReleaseModule::version(dirname(__DIR__, 2)), "\n";
