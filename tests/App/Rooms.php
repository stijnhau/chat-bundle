<?php

declare(strict_types=1);

namespace Stijnhau\ChatBundle\Tests\App;

use Stijnhau\ChatBundle\Live\LiveRoomsInterface;
use Stijnhau\ChatBundle\Tests\App\Entity\Room;
use Stijnhau\LiveUpdateBundle\Topics;

final readonly class Rooms implements LiveRoomsInterface
{
    public function __construct(private Topics $topics)
    {
    }

    public function topic(?object $room): ?string
    {
        \assert(null === $room || $room instanceof Room);

        return match ($room?->name) {
            null => $this->topics->name('chat', 'global'),
            'quiet' => null,
            default => $this->topics->name('room', (int) $room->id, 'chat'),
        };
    }

    public function name(?object $room): string
    {
        return null === $room ? 'city' : 'gang';
    }
}
