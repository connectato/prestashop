<?php

namespace Connectato\PrestaShop\Install;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Every table the module's features declare: created on install (and by an
 * upgrade that adds one; CREATE TABLE IF NOT EXISTS), dropped on uninstall.
 */
final class Schema
{
    /** @var list<Table> */
    private $tables;

    /**
     * @param list<Table> $tables
     */
    public function __construct(array $tables)
    {
        $this->tables = $tables;
    }

    /**
     * @return list<Table>
     */
    public function tables()
    {
        return $this->tables;
    }

    /**
     * @return bool
     */
    public function create()
    {
        foreach ($this->tables as $table) {
            if (!\Db::getInstance()->execute($table->create())) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return bool
     */
    public function drop()
    {
        $dropped = true;

        foreach ($this->tables as $table) {
            $dropped = \Db::getInstance()->execute($table->drop()) && $dropped;
        }

        return $dropped;
    }
}
