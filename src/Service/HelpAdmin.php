<?php

declare(strict_types=1);

namespace Stijnhau\HelpBundle\Service;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Stijnhau\HelpBundle\Event\HelpChangedEvent;
use Stijnhau\HelpBundle\Exception\HelpException;
use Stijnhau\HelpBundle\Model\AbstractHelpSection;
use Stijnhau\HelpBundle\Query\HelpReader;
use Stijnhau\ModerationBundle\Model\ModeratableUserInterface;
use Stijnhau\ModerationBundle\Service\AuditLog;

/**
 * Editing the help page - creating, updating, reordering and deleting
 * sections. Only admins (stijnhau/moderation-bundle's isAdmin()) may, and
 * every change goes in its audit log when one is configured. Bodies are
 * sanitized HTML. Refusals are HelpExceptions.
 */
final class HelpAdmin
{
    public const string CREATED = 'created';
    public const string UPDATED = 'updated';
    public const string MOVED = 'moved';
    public const string DELETED = 'deleted';

    private const string SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /**
     * @param class-string<AbstractHelpSection> $sectionClass
     * @param list<string>                      $locales
     * @param array<string, string>             $actionNames HelpAdmin::* => what the audit log calls it
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        private readonly RichTextSanitizer $sanitizer,
        private readonly HelpReader $reader,
        private readonly ?AuditLog $auditLog,
        private readonly string $sectionClass,
        private readonly int $bodyMaxLength,
        private readonly array $locales,
        private readonly array $actionNames,
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
    ) {
    }

    /** @throws HelpException */
    public function create(ModeratableUserInterface $admin, HelpSectionData $data): AbstractHelpSection
    {
        $this->assertAdmin($admin);
        [$slug, $icon, $title, $body, $translations] = $this->content($data, null);

        $section = new ($this->sectionClass)($slug, $icon, $title, $body, $data->position ?? $this->nextPosition(), $data->faq);
        $section->setTranslations($translations);
        $this->entityManager->persist($section);
        $this->entityManager->flush();
        $this->save(self::CREATED, $section, $admin);

        return $section;
    }

    /** @throws HelpException */
    public function update(ModeratableUserInterface $admin, AbstractHelpSection $section, HelpSectionData $data): void
    {
        $this->assertAdmin($admin);
        [$slug, $icon, $title, $body, $translations] = $this->content($data, $section);

        $section->update($slug, $icon, $title, $body, $data->position ?? $section->getPosition(), $data->faq, $translations, $this->clock->now());
        $this->save(self::UPDATED, $section, $admin);
    }

    /**
     * Swaps places with its neighbour, then renumbers 10, 20, 30... so equal
     * or gappy positions can't get stuck.
     *
     * @throws HelpException
     */
    public function move(ModeratableUserInterface $admin, AbstractHelpSection $section, bool $up): void
    {
        $this->assertAdmin($admin);
        $ordered = $this->reader->ordered();
        $i = array_search($section, $ordered, true);
        $j = $up ? $i - 1 : $i + 1;
        if (false === $i || !isset($ordered[$j])) {
            return;
        }

        [$ordered[$i], $ordered[$j]] = [$ordered[$j], $ordered[$i]];
        foreach ($ordered as $k => $each) {
            $each->setPosition(($k + 1) * 10);
        }
        $this->save(self::MOVED, $section, $admin);
    }

    /** @throws HelpException */
    public function delete(ModeratableUserInterface $admin, AbstractHelpSection $section): void
    {
        $this->assertAdmin($admin);
        $this->save(self::DELETED, $section, $admin);
        $this->entityManager->remove($section);
        $this->entityManager->flush();
    }

    /**
     * @return list<string>
     */
    public function getLocales(): array
    {
        return $this->locales;
    }

    private function assertAdmin(ModeratableUserInterface $admin): void
    {
        if (!$admin->isAdmin()) {
            throw new HelpException('error.not_admin');
        }
    }

    /**
     * @return array{string, string, string, string, array<string, array{title: string, body: string}>}
     */
    private function content(HelpSectionData $data, ?AbstractHelpSection $current): array
    {
        $slug = trim($data->slug);
        if ('' === $slug) {
            throw new HelpException('error.slug_required');
        }
        if (mb_strlen($slug) > AbstractHelpSection::SLUG_MAX_LENGTH || !preg_match(self::SLUG_PATTERN, $slug)) {
            throw new HelpException('error.slug_invalid');
        }
        $existing = $this->reader->findBySlug($slug);
        if (null !== $existing && $existing !== $current) {
            throw new HelpException('error.slug_taken');
        }

        $icon = trim($data->icon);
        if ('' === $icon) {
            throw new HelpException('error.icon_required');
        }
        if (mb_strlen($icon) > AbstractHelpSection::ICON_MAX_LENGTH) {
            throw new HelpException('error.icon_too_long');
        }

        $title = $this->title($data->title, true);
        $body = $this->body($data->body, true);

        $translations = [];
        foreach ($data->translations as $locale => $translation) {
            if (!\in_array($locale, $this->locales, true)) {
                throw new HelpException('error.unknown_locale', ['%locale%' => (string) $locale]);
            }
            $t = $this->title((string) ($translation['title'] ?? ''), false);
            $b = $this->body((string) ($translation['body'] ?? ''), false);
            if ('' !== $t || '' !== $b) {
                $translations[$locale] = ['title' => $t, 'body' => $b];
            }
        }

        return [$slug, $icon, $title, $body, $translations];
    }

    private function title(string $title, bool $required): string
    {
        $title = trim($title);
        if ($required && '' === $title) {
            throw new HelpException('error.title_required');
        }
        if (mb_strlen($title) > AbstractHelpSection::TITLE_MAX_LENGTH) {
            throw new HelpException('error.title_too_long');
        }

        return $title;
    }

    private function body(string $body, bool $required): string
    {
        $body = trim($body);
        if ('' !== $body) {
            $body = $this->sanitizer->sanitize($body);
            if (RichTextSanitizer::isBlank($body)) {
                $body = '';
            }
        }
        if ($required && '' === $body) {
            throw new HelpException('error.body_required');
        }
        if (mb_strlen($body) > $this->bodyMaxLength) {
            throw new HelpException('error.body_too_long');
        }

        return $body;
    }

    private function nextPosition(): int
    {
        $positions = array_map(static fn (AbstractHelpSection $s) => $s->getPosition(), $this->reader->ordered());

        return ([] === $positions ? 0 : max($positions)) + 10;
    }

    private function save(string $action, AbstractHelpSection $section, ModeratableUserInterface $admin): void
    {
        $name = $this->actionNames[$action] ?? null;
        if (null !== $this->auditLog && null !== $name) {
            $this->auditLog->record($name, $admin, \sprintf('%s (#%s)', $section->getTitle(), $section->getSlug()), ['section' => $section->getId()], flush: false);
        }
        $this->eventDispatcher?->dispatch(new HelpChangedEvent($action, $section, $admin));
        $this->entityManager->flush();
    }
}
