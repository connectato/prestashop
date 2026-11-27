<?php

namespace Connectato\PrestaShop\Carriers;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The store's pickup point map, as Connectato gives it with the options:
 * its publishable key and the address of the loader a page includes.
 */
final class PickupMap
{
    /** @var string */
    private $key;

    /** @var string */
    private $script;

    /**
     * @param string $key
     * @param string $script
     */
    public function __construct($key, $script)
    {
        $this->key = $key;
        $this->script = $script;
    }

    /**
     * @return string
     */
    public function key()
    {
        return $this->key;
    }

    /**
     * @return string
     */
    public function script()
    {
        return $this->script;
    }
}
