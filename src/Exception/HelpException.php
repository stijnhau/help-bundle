<?php

declare(strict_types=1);

namespace Stijnhau\HelpBundle\Exception;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A help change refused by one of its rules. The message is a key in the
 * `stijnhau_help` translation domain: `$e->trans($translator)`, or hand it
 * to a `|trans` filter.
 */
final class HelpException extends \DomainException implements TranslatableInterface
{
    public const string DOMAIN = 'stijnhau_help';

    /**
     * @param array<string, string|int> $parameters
     */
    public function __construct(string $key, private readonly array $parameters = [])
    {
        parent::__construct($key);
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
