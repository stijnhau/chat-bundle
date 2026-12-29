<?php

declare(strict_types=1);

namespace Stijnhau\ChatBundle;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Stijnhau\ChatBundle\Event\MessagePostedEvent;
use Stijnhau\ChatBundle\Event\MessageRemovedEvent;
use Stijnhau\ChatBundle\Exception\ChatException;
use Stijnhau\ChatBundle\Live\LiveRoomsInterface;
use Stijnhau\ChatBundle\Model\AbstractChatMessage;
use Stijnhau\ChatBundle\Model\ChatUserInterface;
use Stijnhau\ChatBundle\Model\HideableInterface;
use Stijnhau\ChatBundle\Security\ChatGuardInterface;
use Stijnhau\LiveUpdateBundle\LiveUpdates;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Posting and removing lines. Open pages hear about both once they are saved
 * (see LiveRoomsInterface).
 */
final readonly class Chat
{
    /**
     * @param class-string<AbstractChatMessage> $messageClass
     * @param iterable<ChatGuardInterface>      $guards
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private EventDispatcherInterface $eventDispatcher,
        private LiveUpdates $liveUpdates,
        private string $messageClass,
        private int $maxLength,
        private iterable $guards,
        private ?RateLimiterFactoryInterface $limiter = null,
        private ?LiveRoomsInterface $liveRooms = null,
    ) {
    }

    /** For the maxlength of an input. */
    public function getMaxLength(): int
    {
        return $this->maxLength;
    }

    /**
     * $author says $body in $room (null: the room for everyone).
     *
     * @throws ChatException or whatever a guard throws
     */
    public function post(ChatUserInterface $author, ?object $room, string $body): AbstractChatMessage
    {
        $now = $this->clock->now();
        foreach ($this->guards as $guard) {
            $guard->assertMayPost($author, $room, $now);
        }
        $body = $this->line($body);
        // Last: a line that is refused anyway doesn't use any of the allowance.
        if (null !== $this->limiter && !$this->limiter->create((string) $author->getId())->consume()->isAccepted()) {
            throw ChatException::tooFast();
        }

        $message = new ($this->messageClass)($author, $room, $body, $now);
        $this->entityManager->wrapInTransaction(function () use ($message): void {
            $this->entityManager->persist($message);
            $this->entityManager->flush();
            $this->eventDispatcher->dispatch(new MessagePostedEvent($message));
        });
        $this->publish($room, ['type' => 'chat.posted', 'message' => $message->describe()]);

        return $message;
    }

    /**
     * Takes $message down on every page. Whether $by may do that is for the
     * caller to check.
     */
    public function remove(AbstractChatMessage $message, ?ChatUserInterface $by = null): void
    {
        $id = $message->getId(); // Doctrine clears it with the row.
        if (null === $id || ($message instanceof HideableInterface && $message->isHidden())) {
            return;
        }

        $this->entityManager->wrapInTransaction(function () use ($message, $by): void {
            $this->eventDispatcher->dispatch(new MessageRemovedEvent($message, $by));
            if ($message instanceof HideableInterface) {
                $message->hide($this->clock->now());
            } else {
                $this->entityManager->remove($message);
            }
        });
        $this->publish($message->getRoom(), ['type' => 'chat.removed', 'id' => $id]);
    }

    /** One line: no walls of blank lines, and nothing that looks empty. */
    private function line(string $body): string
    {
        // Null for text that isn't valid UTF-8: refused as empty.
        $line = trim((string) preg_replace('/\s+/u', ' ', $body));
        if (1 !== preg_match('/[^\p{Z}\p{C}]/u', $line)) {
            throw ChatException::emptyLine();
        }
        if (mb_strlen($line) > $this->maxLength) {
            throw ChatException::tooLong($this->maxLength);
        }

        return $line;
    }

    /** @param array<string, mixed> $data */
    private function publish(?object $room, array $data): void
    {
        if (null !== $topic = $this->liveRooms?->topic($room)) {
            $this->liveUpdates->publish($topic, $data + ['room' => $this->liveRooms->name($room)]);
        }
    }
}
