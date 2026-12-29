<?php

declare(strict_types=1);

namespace Stijnhau\ChatBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\ChatBundle\Model\ChatUserInterface;
use Stijnhau\ModerationBundle\Model\ModeratableUserInterface;
use Stijnhau\ModerationBundle\Model\ModerationTrait;

#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
class User implements ChatUserInterface, ModeratableUserInterface
{
    use ModerationTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(#[ORM\Column] public string $name)
    {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getChatName(): string
    {
        return $this->name;
    }

    public function getModerationName(): string
    {
        return $this->name;
    }

    public function isAdmin(): bool
    {
        return false;
    }

    public function grantAdmin(): void
    {
    }

    public function revokeAdmin(): void
    {
    }
}
