<?php

namespace Connectato\PrestaShop\Delivery\Entity;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * An order's delivery as the buyer chose it: the Connectato option, its kind
 * and carriers, and the pickup point (flat `point_*` fields, empty for a
 * door delivery). Exposed read only as the Webservice resource
 * `connectato_deliveries`, which Connectato's PrestaShop driver reads; an
 * ObjectModel only because the Webservice needs one. Each row belongs to its
 * order's shop (`id_shop`): a Webservice key lists only its own shops' rows.
 */
class ConnectatoDelivery extends \ObjectModel
{
    public const TABLE = 'connectato_delivery';

    public const RESOURCE = 'connectato_deliveries';

    /** @var int the order's shop */
    public $id_shop;

    /** @var int */
    public $id_order;

    /** @var int */
    public $id_cart;

    /** @var string the option's public id (`dlo_...`) */
    public $option_id;

    /** @var string `address` or `pickup_point` */
    public $kind;

    /** @var string our carrier codes, comma separated */
    public $carriers;

    /** @var string the map's point reference (`carrier:country:id`) */
    public $point_ref;

    /** @var string */
    public $point_carrier;

    /** @var string */
    public $point_carrier_point_id;

    /** @var string */
    public $point_type;

    /** @var string */
    public $point_name;

    /** @var string */
    public $point_address;

    /** @var string */
    public $point_city;

    /** @var string */
    public $point_postal_code;

    /** @var string */
    public $point_country_code;

    /** @var string */
    public $date_add;

    /** @var string */
    public $date_upd;

    /** @var array<string, mixed> */
    public static $definition = [
        'table' => self::TABLE,
        'primary' => 'id_connectato_delivery',
        'fields' => [
            'id_shop' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId', 'required' => true],
            'id_order' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId', 'required' => true],
            'id_cart' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId', 'required' => true],
            'option_id' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 64],
            'kind' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 32],
            'carriers' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 255],
            'point_ref' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 330],
            'point_carrier' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 64],
            'point_carrier_point_id' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 255],
            'point_type' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 32],
            'point_name' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 255],
            'point_address' => ['type' => self::TYPE_STRING, 'validate' => 'isAddress', 'size' => 255],
            'point_city' => ['type' => self::TYPE_STRING, 'validate' => 'isCityName', 'size' => 128],
            'point_postal_code' => ['type' => self::TYPE_STRING, 'validate' => 'isPostCode', 'size' => 32],
            'point_country_code' => ['type' => self::TYPE_STRING, 'validate' => 'isLanguageIsoCode', 'size' => 2],
            'date_add' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            'date_upd' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
        ],
    ];

    /** @var array<string, mixed> */
    protected $webserviceParameters = [
        'objectNodeName' => 'connectato_delivery',
        'objectsNodeName' => self::RESOURCE,
        'fields' => [
            'id_order' => ['xlink_resource' => 'orders'],
            'id_cart' => ['xlink_resource' => 'carts'],
        ],
    ];

    /**
     * The Webservice's list of rows, only of the shops the request reaches
     * (the key's, `WebserviceRequest::$shopIDs`). PrestaShop's own filter is
     * not relied on: for a `fk_shop` table it reads the shops through
     * get_class_vars(), which on PHP 8 gives the declared empty list, so no
     * shop filter at all (8.0.5 and 9.2.1 ObjectModel::getWebserviceObjectList).
     *
     * @param string $sql_join
     * @param string $sql_filter
     * @param string $sql_sort
     * @param string $sql_limit
     *
     * @return array<mixed>|null as the parent answers
     */
    public function getWebserviceObjectList($sql_join, $sql_filter, $sql_sort, $sql_limit)
    {
        $shops = [];
        foreach (\WebserviceRequest::$shopIDs as $shopId) {
            if (is_numeric($shopId)) {
                $shops[] = (int) $shopId;
            }
        }

        $context = \Context::getContext();
        if ($shops === [] && $context !== null && $context->shop !== null) {
            $shops[] = (int) $context->shop->id;
        }

        $byShop = $shops === [] ? ' AND 0' : ' AND main.`id_shop` IN (' . implode(', ', $shops) . ')';

        return parent::getWebserviceObjectList($sql_join, $byShop . ' ' . $sql_filter, $sql_sort, $sql_limit);
    }
}
