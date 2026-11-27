<?php

namespace Connectato\PrestaShop\Tests\Integration\Status;

/**
 * Every row of one configuration value as the shop holds it (global, per
 * group, per shop), put back exactly: a test may switch the dev shop's
 * Webservice off, never leave it so.
 */
final class ConfigurationSnapshot
{
    /** @var string */
    private $name;

    /** @var array<mixed> */
    private $rows;

    /**
     * @param string $name
     */
    public function __construct($name)
    {
        $this->name = $name;
        $rows = \Db::getInstance()->executeS('SELECT * FROM `' . _DB_PREFIX_ . 'configuration` WHERE `name` = \'' . pSQL($name) . '\'');
        $this->rows = is_array($rows) ? $rows : [];
    }

    /**
     * @return void
     */
    public function restore()
    {
        $db = \Db::getInstance();
        $db->delete('configuration', '`name` = \'' . pSQL($this->name) . '\'');

        foreach ($this->rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $values = [];
            foreach ($row as $column => $value) {
                $values[$column] = $value === null ? null : pSQL(is_scalar($value) ? (string) $value : '');
            }
            $db->insert('configuration', $values, true);
        }

        \Configuration::resetStaticCache();
        \Configuration::loadConfiguration();
    }
}
