<?php

declare(strict_types=1);

namespace Stijnhau\ChatBundle\Model;

use Doctrine\ORM\Mapping as ORM;

/** The column behind HideableInterface. */
trait HideableTrait
{
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $removedAt = null;

    public function hide(\DateTimeImmutable $at): void
    {
        $this->removedAt ??= $at;
    }

    public function isHidden(): bool
    {
        return null !== $this->removedAt;
    }

    public function getRemovedAt(): ?\DateTimeImmutable
    {
        return $this->removedAt;
    }
}
