<?php

namespace Connectato\PrestaShop\Tests\Support;

use Connectato\PrestaShop\Support\Listener;

final class SecondListener implements Listener
{
    /** @var list<array{0: int, 1: array<string, mixed>}> */
    public $calls = [];

    public function handle($shopId, array $payload)
    {
        $this->calls[] = [$shopId, $payload];
    }
}
