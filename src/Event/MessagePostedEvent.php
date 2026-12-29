<?php

declare(strict_types=1);

namespace Stijnhau\ChatBundle\Event;

use Stijnhau\ChatBundle\Model\AbstractChatMessage;

/** Dispatched inside the transaction that saves the line: what a listener writes is saved with it, or not at all. */
final readonly class MessagePostedEvent
{
    public function __construct(public AbstractChatMessage $message)
    {
    }
}
