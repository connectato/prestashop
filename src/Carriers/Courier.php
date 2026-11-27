<?php

namespace Connectato\PrestaShop\Carriers;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * One courier an option ships through, as Connectato names it: our carrier
 * code (what the order's delivery names), its name and its logo's address.
 */
final class Courier
{
    /** @var string */
    private $code;

    /** @var string */
    private $name;

    /** @var string|null */
    private $logo;

    /**
     * @param string $code
     * @param string $name
     * @param string|null $logo an absolute URL on Connectato
     */
    public function __construct($code, $name, $logo)
    {
        $this->code = $code;
        $this->name = $name;
        $this->logo = $logo;
    }

    /**
     * @return string
     */
    public function code()
    {
        return $this->code;
    }

    /**
     * @return string
     */
    public function name()
    {
        return $this->name;
    }

    /**
     * @return string|null
     */
    public function logo()
    {
        return $this->logo;
    }

    /**
     * @return array{code: string, name: string, logo: string|null}
     */
    public function toArray()
    {
        return ['code' => $this->code, 'name' => $this->name, 'logo' => $this->logo];
    }
}
