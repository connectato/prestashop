<?php

namespace Connectato\PrestaShop\Tests\Support\Events;

use Connectato\PrestaShop\Events\SelfWake;
use Connectato\PrestaShop\Events\WakeToken;

final class RecordingWake extends SelfWake
{
    /** @var list<array{0: int, 1: int}> */
    public $calls = [];

    public function __construct()
    {
        parent::__construct(new WakeToken());
    }

    public function wake($shopId, $limit)
    {
        $this->calls[] = [(int) $shopId, (int) $limit];
    }
}
