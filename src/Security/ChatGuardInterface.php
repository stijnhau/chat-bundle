<?php

declare(strict_types=1);

namespace Stijnhau\ChatBundle\Security;

use Stijnhau\ChatBundle\Model\ChatUserInterface;

/**
 * Runs before every line: the app's hook for who may talk in $room, and when.
 * Throw to refuse, with a ChatException or the app's own exception. Every
 * implementation is picked up automatically (tag `stijnhau_chat.guard`).
 */
interface ChatGuardInterface
{
    /** @param object|null $room null: the room for everyone */
    public function assertMayPost(ChatUserInterface $author, ?object $room, \DateTimeImmutable $now): void;
}
