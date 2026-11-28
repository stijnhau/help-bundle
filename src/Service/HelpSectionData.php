<?php

declare(strict_types=1);

namespace Stijnhau\HelpBundle\Service;

/**
 * What an admin typed for a section. Null position: last.
 * Translations: locale => {title, body}; an empty one is dropped.
 */
final readonly class HelpSectionData
{
    /**
     * @param array<string, array{title?: ?string, body?: ?string}> $translations
     */
    public function __construct(
        public string $slug,
        public string $icon,
        public string $title,
        public string $body,
        public ?int $position = null,
        public bool $faq = false,
        public array $translations = [],
    ) {
    }
}
