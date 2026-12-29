<?php

declare(strict_types=1);

namespace Stijnhau\ChatBundle\Model;

/** For a message class whose removed lines stay in the database, out of sight. Use HideableTrait for the column. */
interface HideableInterface
{
    public function hide(\DateTimeImmutable $at): void;

    public function isHidden(): bool;
}
