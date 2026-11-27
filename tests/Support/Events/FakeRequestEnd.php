<?php

namespace Connectato\PrestaShop\Tests\Support\Events;

use Connectato\PrestaShop\Events\RequestEnd;

/**
 * The request's end as a test sets it: by default the command line's (no
 * answer to hand first, no buyer waiting).
 */
final class FakeRequestEnd extends RequestEnd
{
    /** @var bool */
    public $canAnswerFirst = false;

    /** @var bool */
    public $buyerWaits = false;

    /** @var bool */
    public $answered = false;

    public function canAnswerFirst()
    {
        return $this->canAnswerFirst;
    }

    public function answerFirst()
    {
        $this->answered = true;
    }

    public function buyerWaits()
    {
        return $this->buyerWaits;
    }
}
