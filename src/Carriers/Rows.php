<?php

namespace Connectato\PrestaShop\Carriers;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Typed reads of the rows PrestaShop's database and its static getters
 * return (`Db::executeS`, `Zone::getZones`...), which say nothing of their
 * shape.
 */
final class Rows
{
    /**
     * @param mixed $rows
     *
     * @return list<array<string, mixed>>
     */
    public static function of($rows)
    {
        $read = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row)) {
                $fields = [];
                foreach ($row as $key => $value) {
                    $fields[(string) $key] = $value;
                }

                $read[] = $fields;
            }
        }

        return $read;
    }

    /**
     * @param array<string, mixed> $row
     * @param string $field
     *
     * @return int 0 when missing or not a number
     */
    public static function int(array $row, $field)
    {
        return isset($row[$field]) && is_numeric($row[$field]) ? (int) $row[$field] : 0;
    }

    /**
     * @param array<string, mixed> $row
     * @param string $field
     *
     * @return float 0 when missing or not a number
     */
    public static function float(array $row, $field)
    {
        return isset($row[$field]) && is_numeric($row[$field]) ? (float) $row[$field] : 0.0;
    }

    /**
     * @param array<string, mixed> $row
     * @param string $field
     *
     * @return string empty when missing or not text
     */
    public static function string(array $row, $field)
    {
        return isset($row[$field]) && is_scalar($row[$field]) ? (string) $row[$field] : '';
    }

    /**
     * @param array<string, mixed> $row
     * @param string $field
     *
     * @return string|null null when missing (SQL NULL) or not text
     */
    public static function nullableString(array $row, $field)
    {
        return isset($row[$field]) && is_scalar($row[$field]) ? (string) $row[$field] : null;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param string $field
     *
     * @return list<int>
     */
    public static function ints(array $rows, $field)
    {
        $ints = [];
        foreach ($rows as $row) {
            $ints[] = self::int($row, $field);
        }

        return $ints;
    }
}
