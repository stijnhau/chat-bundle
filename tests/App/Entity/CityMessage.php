<?php

declare(strict_types=1);

namespace Stijnhau\ChatBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\ChatBundle\Model\AbstractChatMessage;
use Stijnhau\ChatBundle\Model\ChatUserInterface;

/** Also has a room for everyone, deletes removed lines, and keeps the lines of closed accounts under their name. */
#[ORM\Entity]
#[ORM\Index(name: 'idx_city_message_room', columns: ['gang_id', 'id'])]
#[ORM\AssociationOverrides([
    new ORM\AssociationOverride(name: 'author', joinColumns: [new ORM\JoinColumn(name: 'author_id', nullable: true, onDelete: 'SET NULL')]),
])]
class CityMessage extends AbstractChatMessage
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Room $gang = null;

    #[ORM\Column(length: 64)]
    private string $authorName;

    public function __construct(ChatUserInterface $author, ?object $room, string $body, \DateTimeImmutable $createdAt)
    {
        parent::__construct($author, $room, $body, $createdAt);
        $this->authorName = $author->getChatName();
    }

    public function getRoom(): ?Room
    {
        return $this->gang;
    }

    public function getAuthorName(): string
    {
        return $this->authorName;
    }

    protected function setRoom(?object $room): void
    {
        \assert(null === $room || $room instanceof Room);
        $this->gang = $room;
    }
}
