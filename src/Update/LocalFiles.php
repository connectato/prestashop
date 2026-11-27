<?php

namespace Connectato\PrestaShop\Update;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class LocalFiles implements Files
{
    public function rename($from, $to)
    {
        return @rename($from, $to);
    }
}
