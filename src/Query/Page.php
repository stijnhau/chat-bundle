<?php

declare(strict_types=1);

namespace Stijnhau\ChatBundle\Query;

use Stijnhau\ChatBundle\Model\AbstractChatMessage;

/** A stretch of a room's history, oldest line first. */
final readonly class Page
{
    /**
     * @param list<AbstractChatMessage> $messages
     * @param int|null                  $olderBefore ask ChatReader::latest() for lines before this id; null: there are none
     */
    public function __construct(public array $messages, public ?int $olderBefore)
    {
    }
}
