<?php

declare(strict_types=1);

namespace Stijnhau\ChatBundle\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\DataProvider;
use Stijnhau\ChatBundle\Chat;
use Stijnhau\ChatBundle\Event\MessagePostedEvent;
use Stijnhau\ChatBundle\Event\MessageRemovedEvent;
use Stijnhau\ChatBundle\Exception\ChatException;
use Stijnhau\ChatBundle\Model\AbstractChatMessage;
use Stijnhau\ChatBundle\Query\ChatReader;
use Stijnhau\ChatBundle\Tests\App\Entity\CityMessage;
use Stijnhau\ChatBundle\Tests\App\Entity\RaceMessage;
use Stijnhau\ChatBundle\Tests\App\Entity\Room;
use Stijnhau\ChatBundle\Tests\App\Entity\User;
use Stijnhau\ChatBundle\Tests\App\TestKernel;
use Stijnhau\LiveUpdateBundle\Test\RecordingHub;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ChatTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private User $alice;
    private Room $gang;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function setUp(): void
    {
        $this->boot('test');
    }

    public function testALineIsSavedAndGoesLive(): void
    {
        $message = $this->chat()->post($this->alice, $this->gang, "  Hello\n\n\tthere  ");

        self::assertInstanceOf(CityMessage::class, $message);
        self::assertSame('Hello there', $message->getBody());
        self::assertSame($this->gang, $message->getRoom());
        self::assertTrue($message->isBy($this->alice));
        self::assertEquals(new \DateTimeImmutable('2026-01-01 12:00:00 UTC'), $message->getCreatedAt());
        self::assertSame([[
            'type' => 'chat.posted',
            'message' => ['id' => $message->getId(), 'authorId' => $this->alice->getId(), 'author' => 'alice', 'body' => 'Hello there', 'at' => '2026-01-01T12:00:00+00:00'],
            'room' => 'gang',
        ]], RecordingHub::data('urn:test:room:'.$this->gang->id.':chat'));
        self::assertTrue(RecordingHub::updates()[0]->isPrivate());
    }

    public function testRoomsAreSeparate(): void
    {
        $other = $this->save(new Room('other'));
        $this->chat()->post($this->alice, null, 'everyone');
        $this->chat()->post($this->alice, $this->gang, 'gang');
        $this->chat()->post($this->alice, $other, 'other');

        self::assertSame(['everyone'], $this->bodies($this->reader()->latest(null)->messages));
        self::assertSame(['gang'], $this->bodies($this->reader()->latest($this->gang)->messages));
        self::assertSame(['other'], $this->bodies($this->reader()->since($other, 0)->messages));
        self::assertCount(1, $this->reader()->since($other, 0)->recentIds);
        self::assertSame('city', RecordingHub::data('urn:test:chat:global')[0]['room']);
    }

    public function testARoomCanStayOffLine(): void
    {
        $quiet = $this->save(new Room('quiet'));
        $this->chat()->remove($this->chat()->post($this->alice, $quiet, 'psst'));

        self::assertSame([], RecordingHub::updates());
    }

    /** @return iterable<string, array{string, string}> */
    public static function badLines(): iterable
    {
        yield 'nothing' => ['', 'error.empty'];
        yield 'blank' => [" \n\t ", 'error.empty'];
        yield 'zero-width space' => ["\u{200B}\u{200B}", 'error.empty'];
        yield 'not UTF-8' => ["\xff\xfe", 'error.empty'];
        yield 'too long' => [str_repeat('é', 501), 'error.too_long'];
    }

    #[DataProvider('badLines')]
    public function testBadLinesAreRefused(string $body, string $error): void
    {
        $this->assertRefused($error, $body);
        self::assertSame([], $this->reader()->latest($this->gang)->messages);
        self::assertSame([], RecordingHub::updates());
    }

    public function testTheLongestLineAndEmojiArrive(): void
    {
        $family = "👩\u{200D}👧";
        self::assertSame(500, mb_strlen($this->chat()->post($this->alice, $this->gang, str_repeat('é', 500))->getBody()));
        self::assertSame($family, $this->chat()->post($this->alice, $this->gang, $family)->getBody());
    }

    public function testOnlyAcceptedLinesUseTheAllowance(): void
    {
        for ($i = 0; $i < 10; ++$i) {
            $this->assertRefused('error.empty', '');
        }
        for ($i = 0; $i < 5; ++$i) {
            $this->chat()->post($this->alice, 0 === $i % 2 ? null : $this->gang, 'line');
        }
        $this->assertRefused('error.too_fast', 'one too many');

        $this->chat()->post($this->save(new User('bob')), $this->gang, 'my own allowance');
    }

    public function testAMutedUserCannotChat(): void
    {
        $this->alice->applyMute(new \DateTimeImmutable('2026-01-02 08:30 UTC'), 'Spam', new \DateTimeImmutable('2026-01-01 UTC'));
        $error = $this->assertRefused('error.muted_reason', 'Hello');
        self::assertSame("You're muted until 2026-01-02 08:30: Spam", $error->trans(self::getContainer()->get(TranslatorInterface::class)));

        $this->alice->applyMute(new \DateTimeImmutable('2026-01-02 08:30 UTC'), null, new \DateTimeImmutable('2026-01-01 UTC'));
        $this->assertRefused('error.muted', 'Hello');

        $this->alice->applyMute(new \DateTimeImmutable('2026-01-01 11:59 UTC'), null, new \DateTimeImmutable('2025-12-31 UTC'));
        $this->chat()->post($this->alice, $this->gang, 'Free again');
    }

    public function testTheAppsGuardSpeaksFirst(): void
    {
        $this->alice->applyMute(new \DateTimeImmutable('2026-01-02 UTC'), null, new \DateTimeImmutable('2026-01-01 UTC'));

        $this->expectExceptionObject(new \RuntimeException('Closed.'));
        $this->chat()->post($this->alice, $this->save(new Room('closed')), 'Hello');
    }

    public function testHistoryComesAPageAtATime(): void
    {
        foreach (['1', '2', '3', '4'] as $body) {
            $this->chat()->post($this->alice, $this->gang, $body);
        }

        $page = $this->reader()->latest($this->gang);
        self::assertSame(['3', '4'], $this->bodies($page->messages));
        self::assertSame($page->messages[0]->getId(), $page->olderBefore);

        // Exactly a page is left: nothing older.
        $page = $this->reader()->latest($this->gang, $page->olderBefore);
        self::assertSame(['1', '2'], $this->bodies($page->messages));
        self::assertNull($page->olderBefore);
    }

    public function testAnOpenPageCatchesUp(): void
    {
        $first = $this->chat()->post($this->alice, $this->gang, '1');
        $second = $this->chat()->post($this->alice, $this->gang, '2');
        $third = $this->chat()->post($this->alice, $this->gang, '3');
        $secondId = (int) $second->getId();
        $this->chat()->remove($second);

        $changes = $this->reader()->since($this->gang, $secondId);
        self::assertSame(['3'], $this->bodies($changes->messages));
        self::assertSame([$first->getId(), $third->getId()], $changes->recentIds);
    }

    public function testRemovingDeletesTheLineEverywhere(): void
    {
        $message = $this->chat()->post($this->alice, $this->gang, 'Rude');
        $id = $message->getId();
        RecordingHub::clear();
        $seen = [];
        $this->listen(MessageRemovedEvent::class, static function (MessageRemovedEvent $e) use (&$seen): void {
            $seen[] = [$e->message->getId(), $e->message->getBody(), $e->by];
        });

        $this->chat()->remove($message, $this->alice);
        $this->chat()->remove($message, $this->alice);

        self::assertSame([[$id, 'Rude', $this->alice]], $seen);
        self::assertSame([['type' => 'chat.removed', 'id' => $id, 'room' => 'gang']], RecordingHub::data());
        self::assertSame(0, $this->em->getRepository(CityMessage::class)->count());
    }

    public function testWhatAListenerWritesIsSavedWithTheLine(): void
    {
        $this->listen(MessagePostedEvent::class, fn (MessagePostedEvent $e) => $this->em->persist(new Room('about '.$e->message->getId())));
        $message = $this->chat()->post($this->alice, $this->gang, 'Hello');
        self::assertNotNull($this->em->getRepository(Room::class)->findOneBy(['name' => 'about '.$message->getId()]));
    }

    public function testALineIsNotSavedNorAnnouncedWhenAListenerFails(): void
    {
        $this->listen(MessagePostedEvent::class, static fn () => throw new \LogicException('Broken.'));
        try {
            $this->chat()->post($this->alice, $this->gang, 'Hello');
            self::fail('The listener\'s exception was swallowed.');
        } catch (\LogicException) {
        }

        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM CityMessage'));
        self::assertSame([], RecordingHub::updates());
    }

    public function testAnAppCanKeepTheLinesOfAClosedAccount(): void
    {
        $this->chat()->post($this->alice, $this->gang, 'Remember me');
        $this->em->getConnection()->executeStatement('DELETE FROM app_user');
        $this->em->clear();

        $message = $this->reader()->latest($this->em->find(Room::class, $this->gang->id))->messages[0];
        self::assertNull($message->getAuthor());
        self::assertNull($message->describe()['authorId']);
        self::assertSame('alice', $message->describe()['author']);
        self::assertFalse($message->isBy(new User('new')));
    }

    public function testRemovedLinesCanStayHidden(): void
    {
        $this->boot('race');
        $message = $this->chat()->post($this->alice, $this->gang, 'Rude');
        $this->chat()->post($this->alice, $this->gang, 'Fine');
        $this->chat()->remove($message);
        $this->em->clear();
        $room = $this->em->find(Room::class, $this->gang->id);

        self::assertSame(['Fine'], $this->bodies($this->reader()->latest($room)->messages));
        self::assertCount(1, $this->reader()->since($room, 0)->recentIds);
        $kept = $this->em->getRepository(RaceMessage::class)->findOneBy(['body' => 'Rude']);
        self::assertEquals(new \DateTimeImmutable('2026-01-01 12:00:00 UTC'), $kept?->getRemovedAt());
    }

    public function testTheDefaultsAndOwnColumns(): void
    {
        $this->boot('race');
        $this->assertRefused('error.too_long', str_repeat('x', 21));
        for ($i = 0; $i < 10; ++$i) {
            $this->chat()->post($this->alice, $this->gang, 'no limit');
        }
        self::assertSame([], RecordingHub::updates());

        $metadata = $this->em->getClassMetadata(RaceMessage::class);
        self::assertSame('sent_at', $metadata->getColumnName('createdAt'));
        self::assertSame(20, $metadata->getFieldMapping('body')->length);

        // An account's lines go with it.
        $this->em->getConnection()->executeStatement('DELETE FROM app_user');
        self::assertSame(0, $this->em->getRepository(RaceMessage::class)->count());
    }

    public function testEveryLanguageHasEveryText(): void
    {
        $translator = self::getContainer()->get('translator');
        $texts = $translator->getCatalogue('en')->all('stijnhau_chat');
        self::assertCount(5, $texts);
        foreach (['nl', 'fr'] as $locale) {
            self::assertSame(array_keys($texts), array_keys($translator->getCatalogue($locale)->all('stijnhau_chat')));
        }
    }

    private function boot(string $environment): void
    {
        self::ensureKernelShutdown();
        self::bootKernel(['environment' => $environment]);
        RecordingHub::clear();
        $this->em = self::getContainer()->get('doctrine.orm.entity_manager');
        $this->em->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        (new SchemaTool($this->em))->createSchema($this->em->getMetadataFactory()->getAllMetadata());
        $this->alice = $this->save(new User('alice'));
        $this->gang = $this->save(new Room('gang'));
    }

    private function chat(): Chat
    {
        return self::getContainer()->get('test.chat');
    }

    private function reader(): ChatReader
    {
        return self::getContainer()->get('test.reader');
    }

    private function listen(string $event, callable $listener): void
    {
        self::getContainer()->get(EventDispatcherInterface::class)->addListener($event, $listener);
    }

    private function assertRefused(string $error, string $body): ChatException
    {
        try {
            $this->chat()->post($this->alice, $this->gang, $body);
        } catch (ChatException $e) {
            self::assertSame($error, $e->getKey());

            return $e;
        }
        self::fail('The line was accepted.');
    }

    /**
     * @template T of object
     *
     * @param T $entity
     *
     * @return T
     */
    private function save(object $entity): object
    {
        $this->em->persist($entity);
        $this->em->flush();

        return $entity;
    }

    /**
     * @param list<AbstractChatMessage> $messages
     *
     * @return list<string>
     */
    private function bodies(array $messages): array
    {
        return array_map(static fn (AbstractChatMessage $m): string => $m->getBody(), $messages);
    }
}
