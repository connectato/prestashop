<?php

namespace Connectato\PrestaShop\Install;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * One of the module's own tables: its name without the shop's prefix and
 * its columns and keys, as in a CREATE TABLE. Never a core table.
 */
final class Table
{
    /** @var string */
    private $name;

    /** @var string */
    private $definition;

    /**
     * @param string $name without the prefix, as `connectato_delivery`
     * @param string $definition the columns and keys, between the CREATE TABLE's parentheses
     */
    public function __construct($name, $definition)
    {
        $this->name = $name;
        $this->definition = $definition;
    }

    /**
     * @return string the name with the shop's prefix
     */
    public function name()
    {
        return _DB_PREFIX_ . $this->name;
    }

    /**
     * @return string
     */
    public function create()
    {
        return 'CREATE TABLE IF NOT EXISTS `' . bqSQL($this->name()) . '` (' . $this->definition . ') ENGINE=' . bqSQL(_MYSQL_ENGINE_) . ' DEFAULT CHARSET=utf8mb4';
    }

    /**
     * @return string
     */
    public function drop()
    {
        return 'DROP TABLE IF EXISTS `' . bqSQL($this->name()) . '`';
    }
}
