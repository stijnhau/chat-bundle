<?php

declare(strict_types=1);

namespace Stijnhau\ChatBundle\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * One line in a chat room, in plain text. The app maps a concrete subclass
 * with an association to its room (`stijnhau_chat.room_field`), nullable when
 * there is also a room for everyone.
 *
 * Lines go with their author's account. To keep them, make the author
 * nullable with #[ORM\AssociationOverrides], and keep the name in a column of
 * the app's own (see the README). #[ORM\AttributeOverrides] can change a
 * column's name or length, but not its type.
 */
#[ORM\MappedSuperclass]
abstract class AbstractChatMessage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null;

    #[ORM\ManyToOne(targetEntity: ChatUserInterface::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    protected ?ChatUserInterface $author;

    #[ORM\Column(length: 500)]
    protected string $body;

    #[ORM\Column]
    protected \DateTimeImmutable $createdAt;

    /** Chat creates messages with these arguments: a subclass's constructor has to take the same. */
    public function __construct(ChatUserInterface $author, ?object $room, string $body, \DateTimeImmutable $createdAt)
    {
        $this->author = $author;
        $this->body = $body;
        $this->createdAt = $createdAt;
        $this->setRoom($room);
    }

    /** Null: the room for everyone. */
    abstract public function getRoom(): ?object;

    abstract protected function setRoom(?object $room): void;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAuthor(): ?ChatUserInterface
    {
        return $this->author;
    }

    public function getAuthorName(): string
    {
        return $this->author?->getChatName() ?? '';
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isBy(ChatUserInterface $user): bool
    {
        return $this->author === $user || (null !== $user->getId() && $this->author?->getId() === $user->getId());
    }

    /**
     * What a page needs to show the line, also when it arrives live. The same
     * for every reader; override it to add something, such as an avatar.
     *
     * @return array<string, mixed>
     */
    public function describe(): array
    {
        return [
            'id' => $this->id,
            'authorId' => $this->author?->getId(),
            'author' => $this->getAuthorName(),
            'body' => $this->body,
            'at' => $this->createdAt->format(\DATE_ATOM),
        ];
    }
}
