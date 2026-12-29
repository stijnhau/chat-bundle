<?php

declare(strict_types=1);

namespace Stijnhau\ChatBundle\Tests\App;

use Stijnhau\ChatBundle\Model\ChatUserInterface;
use Stijnhau\ChatBundle\Security\ChatGuardInterface;
use Stijnhau\ChatBundle\Tests\App\Entity\Room;

final class ClosedRoomGuard implements ChatGuardInterface
{
    public function assertMayPost(ChatUserInterface $author, ?object $room, \DateTimeImmutable $now): void
    {
        if ($room instanceof Room && 'closed' === $room->name) {
            throw new \RuntimeException('Closed.');
        }
    }
}
