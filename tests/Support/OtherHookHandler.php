<?php

namespace Connectato\PrestaShop\Tests\Support;

use Connectato\PrestaShop\Hook\HookHandler;

final class OtherHookHandler implements HookHandler
{
    /** @var list<array<string, mixed>> */
    public $calls = [];

    /** @var mixed */
    private $answer;

    /**
     * @param mixed $answer
     */
    public function __construct($answer = 'handled')
    {
        $this->answer = $answer;
    }

    public function handle(array $params)
    {
        $this->calls[] = $params;

        return $this->answer;
    }
}
