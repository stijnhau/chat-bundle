<?php

declare(strict_types=1);

namespace Stijnhau\ChatBundle\Model;

/** Someone who can chat: the app's user entity (`stijnhau_chat.user_class`). */
interface ChatUserInterface
{
    public function getId(): ?int;

    /** How the user is named next to what they say. */
    public function getChatName(): string;
}
