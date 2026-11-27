<?php

namespace Connectato\PrestaShop\Tests\Support;

use Connectato\PrestaShop\Update\Files;

/**
 * Real renames, but the ones a test names fail (1 is the first call).
 */
final class FailingFiles implements Files
{
    /** @var list<int> */
    private $failing;

    /** @var int */
    private $calls = 0;

    /**
     * @param list<int> $failing
     */
    public function __construct(array $failing)
    {
        $this->failing = $failing;
    }

    public function rename($from, $to)
    {
        ++$this->calls;

        return !in_array($this->calls, $this->failing, true) && rename($from, $to);
    }
}
