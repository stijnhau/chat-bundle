<?php

declare(strict_types=1);

namespace Stijnhau\ChatBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\ChatBundle\Model\AbstractChatMessage;
use Stijnhau\ChatBundle\Model\HideableInterface;
use Stijnhau\ChatBundle\Model\HideableTrait;

/** Always in a room, hides removed lines, and has its own column name and length. */
#[ORM\Entity]
#[ORM\AttributeOverrides([
    new ORM\AttributeOverride('body', new ORM\Column(length: 20)),
    new ORM\AttributeOverride('createdAt', new ORM\Column(name: 'sent_at')),
])]
class RaceMessage extends AbstractChatMessage implements HideableInterface
{
    use HideableTrait;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Room $room;

    public function getRoom(): Room
    {
        return $this->room;
    }

    protected function setRoom(?object $room): void
    {
        \assert($room instanceof Room);
        $this->room = $room;
    }
}
