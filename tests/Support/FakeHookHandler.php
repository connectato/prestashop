<?php

namespace Connectato\PrestaShop\Tests\Support;

use Connectato\PrestaShop\Hook\HookHandler;

final class FakeHookHandler implements HookHandler
{
    /** @var list<array<string, mixed>> */
    public $calls = [];

    public function handle(array $params)
    {
        $this->calls[] = $params;

        return 'handled';
    }
}
