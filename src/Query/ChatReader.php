<?php

declare(strict_types=1);

namespace Stijnhau\ChatBundle\Query;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Stijnhau\ChatBundle\Model\AbstractChatMessage;
use Stijnhau\ChatBundle\Model\HideableInterface;

/**
 * Reads a room (null: the room for everyone). Whether the user may read it is
 * for the caller to check. Index the room and id columns together.
 */
final readonly class ChatReader
{
    /** How many ids since() reports, so an open page can drop removed lines. */
    private const int RECENT_IDS = 100;

    /** @param class-string<AbstractChatMessage> $messageClass */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private string $messageClass,
        private string $roomField,
        private int $pageSize,
    ) {
    }

    /** The newest lines, or the newest before $beforeId. */
    public function latest(?object $room, ?int $beforeId = null): Page
    {
        // One more than a page, to know whether there are older ones.
        $query = $this->query($room)->orderBy('m.id', 'DESC')->setMaxResults($this->pageSize + 1);
        if (null !== $beforeId) {
            $query->andWhere('m.id < :before')->setParameter('before', $beforeId);
        }
        /** @var list<AbstractChatMessage> $found */
        $found = $query->getQuery()->getResult();
        $messages = array_reverse(\array_slice($found, 0, $this->pageSize));

        return new Page($messages, \count($found) > $this->pageSize ? $messages[0]->getId() : null);
    }

    /** What happened after $afterId, the newest line a page has: at most a page of new lines, and which are still up. */
    public function since(?object $room, int $afterId): Changes
    {
        /** @var list<AbstractChatMessage> $messages */
        $messages = $this->query($room)
            ->andWhere('m.id > :after')->setParameter('after', $afterId)
            ->orderBy('m.id', 'ASC')->setMaxResults($this->pageSize)
            ->getQuery()->getResult();
        $ids = $this->query($room)->select('m.id')->orderBy('m.id', 'DESC')->setMaxResults(self::RECENT_IDS)
            ->getQuery()->getSingleColumnResult();

        return new Changes($messages, array_reverse(array_map(intval(...), $ids)));
    }

    private function query(?object $room): QueryBuilder
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('m', 'author')->from($this->messageClass, 'm')->leftJoin('m.author', 'author');
        if (null === $room) {
            $query->andWhere(\sprintf('m.%s IS NULL', $this->roomField));
        } else {
            $query->andWhere(\sprintf('m.%s = :room', $this->roomField))->setParameter('room', $room);
        }
        if (is_subclass_of($this->messageClass, HideableInterface::class)) {
            $query->andWhere('m.removedAt IS NULL');
        }

        return $query;
    }
}
