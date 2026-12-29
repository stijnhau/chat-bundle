<?php

declare(strict_types=1);

namespace Stijnhau\ChatBundle\Live;

/**
 * Where a room's lines go live: the service named in `stijnhau_chat.live_rooms`.
 * Updates are private, so a browser only gets those of topics its page was
 * given (live_update_url() of stijnhau/live-update-bundle): give it a room's
 * topic only after checking that the user may read that room.
 */
interface LiveRoomsInterface
{
    /** @return string|null null: this room isn't live */
    public function topic(?object $room): ?string;

    /** What pages call the room ("room" in the update), for one that listens to several. */
    public function name(?object $room): string;
}
