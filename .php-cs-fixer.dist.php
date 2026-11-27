<?php

$config = new PrestaShop\CodingStandards\CsFixer\Config();

$config
    ->setUsingCache(true)
    ->setCacheFile(__DIR__ . '/.php-cs-fixer.cache')
    ->setRules(array_merge($config->getRules(), [
        // PHP 7.2 takes a trailing comma in arrays only, never in calls or parameters.
        'trailing_comma_in_multiline' => ['elements' => ['arrays']],
    ]))
    ->getFinder()
    ->in(__DIR__)
    ->exclude(['vendor', 'tools', 'docker', 'build'])
    ->notPath('#^tests/vendor#');

return $config;
