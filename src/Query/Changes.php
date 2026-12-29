<?php

declare(strict_types=1);

namespace Stijnhau\ChatBundle\Query;

use Stijnhau\ChatBundle\Model\AbstractChatMessage;

/**
 * What an open page missed. A line it shows that is newer than the oldest of
 * $recentIds, but not among them, was removed; with no $recentIds, all were.
 */
final readonly class Changes
{
    /**
     * @param list<AbstractChatMessage> $messages  the new lines, oldest first
     * @param list<int>                 $recentIds the newest lines still up, oldest first
     */
    public function __construct(public array $messages, public array $recentIds)
    {
    }
}
