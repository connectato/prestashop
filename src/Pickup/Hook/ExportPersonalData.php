<?php

namespace Connectato\PrestaShop\Pickup\Hook;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Hook\HookHandler;
use Connectato\PrestaShop\Pickup\PersonalData;
use Connectato\PrestaShop\Pickup\Texts;

/**
 * `actionExportGDPRData`: psgdpr's export of a customer (their account
 * cast to an array, or only an email), answered as psgdpr reads it: JSON,
 * a list of flat rows, or a sentence when there is none.
 */
final class ExportPersonalData implements HookHandler
{
    /** @var PersonalData */
    private $data;

    /** @var Texts */
    private $texts;

    public function __construct(PersonalData $data, Texts $texts)
    {
        $this->data = $data;
        $this->texts = $texts;
    }

    public function handle(array $params)
    {
        $rows = $this->data->export($params);

        return (string) json_encode($rows === [] ? $this->texts->nothingKept() : $rows);
    }
}
