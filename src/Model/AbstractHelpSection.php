<?php

declare(strict_types=1);

namespace Stijnhau\HelpBundle\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * One section of the help page: an anchor (the slug, as in /help#getting-started),
 * an icon, a title and a rich-text body, in display order. An FAQ section's
 * body is questions and answers: every <h3> is a question, what follows it
 * its answer (see HelpReader::faqItems()). `translations` holds other
 * languages' versions, locale => {title, body}; a missing or empty one falls
 * back to the main text. The app maps a concrete subclass.
 */
#[ORM\MappedSuperclass]
abstract class AbstractHelpSection
{
    public const int SLUG_MAX_LENGTH = 60;
    public const int ICON_MAX_LENGTH = 16;
    public const int TITLE_MAX_LENGTH = 200;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null;

    #[ORM\Column(length: self::SLUG_MAX_LENGTH, unique: true)]
    protected string $slug;

    #[ORM\Column(length: self::ICON_MAX_LENGTH)]
    protected string $icon;

    /** Lower comes first. */
    #[ORM\Column]
    protected int $position;

    #[ORM\Column]
    protected bool $faq;

    #[ORM\Column(length: self::TITLE_MAX_LENGTH)]
    protected string $title;

    #[ORM\Column(type: 'text')]
    protected string $body;

    /** @var array<string, array{title: string, body: string}> */
    #[ORM\Column(type: 'json')]
    protected array $translations = [];

    #[ORM\Column(nullable: true)]
    protected ?\DateTimeImmutable $updatedAt = null;

    public function __construct(string $slug, string $icon, string $title, string $body, int $position = 0, bool $faq = false)
    {
        $this->slug = $slug;
        $this->icon = $icon;
        $this->title = $title;
        $this->body = $body;
        $this->position = $position;
        $this->faq = $faq;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getIcon(): string
    {
        return $this->icon;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): void
    {
        $this->position = $position;
    }

    public function isFaq(): bool
    {
        return $this->faq;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    /**
     * @return array<string, array{title: string, body: string}>
     */
    public function getTranslations(): array
    {
        return $this->translations;
    }

    /**
     * @param array<string, array{title: string, body: string}> $translations
     */
    public function setTranslations(array $translations): void
    {
        $this->translations = $translations;
    }

    public function getLocalizedTitle(?string $locale): string
    {
        $title = null !== $locale ? ($this->translations[$locale]['title'] ?? '') : '';

        return '' !== $title ? $title : $this->title;
    }

    public function getLocalizedBody(?string $locale): string
    {
        $body = null !== $locale ? ($this->translations[$locale]['body'] ?? '') : '';

        return '' !== $body ? $body : $this->body;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * @param array<string, array{title: string, body: string}> $translations
     */
    public function update(string $slug, string $icon, string $title, string $body, int $position, bool $faq, array $translations, \DateTimeImmutable $at): void
    {
        $this->slug = $slug;
        $this->icon = $icon;
        $this->title = $title;
        $this->body = $body;
        $this->position = $position;
        $this->faq = $faq;
        $this->translations = $translations;
        $this->updatedAt = $at;
    }
}
