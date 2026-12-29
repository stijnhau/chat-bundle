<?php

declare(strict_types=1);

namespace Stijnhau\ChatBundle\Event;

use Stijnhau\ChatBundle\Model\AbstractChatMessage;
use Stijnhau\ChatBundle\Model\ChatUserInterface;

/**
 * Dispatched inside the transaction that removes the line, just before it
 * goes: a listener can still read it, and what it writes (an audit log entry)
 * is saved together with the removal.
 */
final readonly class MessageRemovedEvent
{
    public function __construct(public AbstractChatMessage $message, public ?ChatUserInterface $by)
    {
    }
}
