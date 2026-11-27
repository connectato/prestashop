<?php

namespace Connectato\PrestaShop\Events;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * An order carrier row as stored just before PrestaShop updates it, so the
 * update after can tell whether its tracking number or carrier changed:
 * the row is updated for other reasons too (its invoice, weight, costs).
 */
final class ShippingSnapshots
{
    /** @var array<int, array{tracking_number: string, id_carrier: int}> */
    private $before = [];

    /**
     * @return void
     */
    public function remember(\OrderCarrier $orderCarrier)
    {
        $id = (int) $orderCarrier->id;

        if ($id <= 0) {
            return;
        }

        $row = \Db::getInstance()->getRow(
            'SELECT `tracking_number`, `id_carrier` FROM `' . _DB_PREFIX_ . 'order_carrier` WHERE `id_order_carrier` = ' . $id,
            false
        );

        if (is_array($row) && is_numeric($row['id_carrier'] ?? null)) {
            $tracking = $row['tracking_number'] ?? '';
            $this->before[$id] = [
                'tracking_number' => is_scalar($tracking) ? trim((string) $tracking) : '',
                'id_carrier' => (int) $row['id_carrier'],
            ];
        }
    }

    /**
     * Whether the update changed the tracking number or the carrier; true
     * when the row was not seen before it (nothing to compare with).
     *
     * @return bool
     */
    public function changed(\OrderCarrier $orderCarrier)
    {
        $id = (int) $orderCarrier->id;

        if (!isset($this->before[$id])) {
            return true;
        }

        $before = $this->before[$id];
        unset($this->before[$id]);

        return $before['tracking_number'] !== trim((string) $orderCarrier->tracking_number)
            || $before['id_carrier'] !== (int) $orderCarrier->id_carrier;
    }
}
