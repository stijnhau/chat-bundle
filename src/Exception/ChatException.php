<?php

declare(strict_types=1);

namespace Stijnhau\ChatBundle\Exception;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A line refused by one of the bundle's own rules. The message is a key in
 * the `stijnhau_chat` translation domain: translate it with
 * `$e->trans($translator)`, or hand the exception to a `|trans` filter.
 * (Chat guards may throw the app's own exceptions instead.)
 */
final class ChatException extends \DomainException implements TranslatableInterface
{
    public const string DOMAIN = 'stijnhau_chat';

    /**
     * @param array<string, string|int> $parameters
     */
    public function __construct(string $key, private readonly array $parameters = [])
    {
        parent::__construct($key);
    }

    public static function emptyLine(): self
    {
        return new self('error.empty');
    }

    public static function tooLong(int $max): self
    {
        return new self('error.too_long', ['%max%' => $max]);
    }

    public static function tooFast(): self
    {
        return new self('error.too_fast');
    }

    public static function muted(\DateTimeImmutable $until, ?string $reason): self
    {
        $parameters = ['%until%' => $until->format('Y-m-d H:i')];

        return null === $reason || '' === $reason
            ? new self('error.muted', $parameters)
            : new self('error.muted_reason', $parameters + ['%reason%' => $reason]);
    }

    public function getKey(): string
    {
        return $this->getMessage();
    }

    /**
     * @return array<string, string|int>
     */
    public function getParameters(): array
    {
        return $this->parameters;
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans($this->getMessage(), $this->parameters, self::DOMAIN, $locale);
    }
}
