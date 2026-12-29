# stijnhau/chat-bundle

Chat rooms for Symfony apps: short lines of plain text, live over [Mercure](https://mercure.rocks). Made for
[CityWars](https://github.com/stijnhau/CityWars) (alliance chat), [Crime-Life](https://github.com/stijnhau/Crime-life)
(city and gang chat) and [F1Manager](https://github.com/stijnhau/F1Manager) (the race watch party).

| Piece | What it does |
| --- | --- |
| `Chat` | `post()` checks a line, saves it and sends it to open pages. `remove()` takes it down everywhere. |
| `Query\ChatReader` | `latest()`: a page of history. `since()`: what an open page missed, removed lines included. |
| `Model\AbstractChatMessage` | Doctrine mapped superclass: author, body, time. The app adds the room. |
| `Security\ChatGuardInterface` | The app's hook for who may talk in a room, and when. |
| `Live\LiveRoomsInterface` | Which live topic a room has. |

A room is any entity of the app's: an alliance, a gang, a race. `null` is a room for everyone. Who may read a room or
remove a line is for the app to check before calling the bundle, and pages and routes are the app's too.

## Install

```sh
composer require stijnhau/chat-bundle
```

1. The user entity implements `Stijnhau\ChatBundle\Model\ChatUserInterface` (`getId()`, `getChatName()`).
2. Map a message entity:

   ```php
   #[ORM\Entity]
   #[ORM\Index(name: 'idx_chat_room', columns: ['room_id', 'id'])]
   class ChatMessage extends AbstractChatMessage
   {
       #[ORM\ManyToOne]
       #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')] // nullable: true for a room for everyone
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
   ```

3. Configure `config/packages/stijnhau_chat.yaml`. Only the first two are required:

   ```yaml
   stijnhau_chat:
       user_class: App\Entity\User
       message_class: App\Entity\ChatMessage
       room_field: room       # the message's association to its room
       max_length: 500        # at most the body column's length
       page_size: 50
       limiter: ~             # a framework.rate_limiter name; default: no limit
       live_rooms: ~          # see Live; default: nothing goes live
   ```

4. Configure [stijnhau/live-update-bundle](https://github.com/stijnhau/live-update-bundle), which this one needs.
5. `bin/console make:migration`. The bundle ships no migrations.

## What a line has to pass

In this order:

1. The app's guards: every `ChatGuardInterface` is picked up. Throw to refuse, with your own exception if you like.
2. Mutes from [stijnhau/moderation-bundle](https://github.com/stijnhau/moderation-bundle), if the user entity has them.
3. The text: white space, line breaks included, becomes single spaces. Empty or too long is refused.
4. The rate limit, per user over all rooms. It comes last, so a refused line doesn't use any of it.

`ChatException::getKey()` is a key in the `stijnhau_chat` translation domain (en/nl/fr included), and
`$e->trans($translator)` gives the text. The body is stored as typed: escape it on the page, as Twig does.

## Live

```php
final readonly class ChatRooms implements LiveRoomsInterface
{
    public function __construct(private Topics $topics) {}

    public function topic(?object $room): string
    {
        return $this->topics->name('room', $room->getId(), 'chat');
    }

    public function name(?object $room): string
    {
        return 'room-'.$room->getId();
    }
}
```

Name it in `live_rooms`. Pages allowed to read the room listen with `live_update_url(topic)` and get:

```json
{"type": "chat.posted", "room": "room-3", "message": {"id": 12, "authorId": 1, "author": "alice", "body": "Hi", "at": "2026-01-01T12:00:00+00:00"}}
{"type": "chat.removed", "room": "room-3", "id": 12}
```

Override `AbstractChatMessage::describe()` to send more, such as an avatar. An update can get lost, so a page should
also ask `since()` now and then. It returns the new lines, plus the ids of the newest 100 still up: a shown line newer
than the oldest of those, but not among them, was removed.

## Removing lines

Removed lines are deleted. To keep them out of sight instead, for example as evidence, let the message class implement
`HideableInterface` and use `HideableTrait` (it adds a `removedAt` column).

## Closed accounts

An account's lines are deleted with it. To keep them under the author's name:

```php
#[ORM\AssociationOverrides([
    new ORM\AssociationOverride(name: 'author', joinColumns: [new ORM\JoinColumn(name: 'author_id', nullable: true, onDelete: 'SET NULL')]),
])]
class ChatMessage extends AbstractChatMessage
{
    #[ORM\Column(length: 64)]
    private string $authorName;

    public function __construct(ChatUserInterface $author, ?object $room, string $body, \DateTimeImmutable $createdAt)
    {
        parent::__construct($author, $room, $body, $createdAt);
        $this->authorName = $author->getChatName();
    }

    public function getAuthorName(): string
    {
        return $this->authorName;
    }
}
```

`#[ORM\AttributeOverrides]` can rename the bundle's columns or change their length, but not their type.

## Events

`MessagePostedEvent` and `MessageRemovedEvent` (with who removed it) are dispatched inside the transaction, so what a
listener writes, such as an audit log entry, is saved together with the change.

## Development

```sh
composer install
vendor/bin/phpunit
```

## License

MIT, see [LICENSE](LICENSE).
