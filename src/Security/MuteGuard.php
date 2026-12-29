<?php

declare(strict_types=1);

namespace Stijnhau\ChatBundle\Security;

use Stijnhau\ChatBundle\Exception\ChatException;
use Stijnhau\ChatBundle\Model\ChatUserInterface;
use Stijnhau\ModerationBundle\Model\ModeratableUserInterface;

/**
 * Users muted with stijnhau/moderation-bundle can't chat. Runs after the
 * app's own guards, so one of those can refuse in its own words.
 */
final class MuteGuard implements ChatGuardInterface
{
    public function assertMayPost(ChatUserInterface $author, ?object $room, \DateTimeImmutable $now): void
    {
        if ($author instanceof ModeratableUserInterface && $author->isMuted($now)) {
            throw ChatException::muted($author->getMutedUntil() ?? $now, $author->getMuteReason());
        }
    }
}
