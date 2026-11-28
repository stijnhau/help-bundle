<?php

declare(strict_types=1);

namespace Stijnhau\HelpBundle\Query;

use Doctrine\ORM\EntityManagerInterface;
use Stijnhau\HelpBundle\Model\AbstractHelpSection;

/** The help page's sections in display order, one by id or anchor, and an FAQ body split into questions. */
final class HelpReader
{
    /**
     * @param class-string<AbstractHelpSection> $sectionClass
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly string $sectionClass,
    ) {
    }

    /**
     * @return list<AbstractHelpSection>
     */
    public function ordered(): array
    {
        return $this->entityManager->getRepository($this->sectionClass)->findBy([], ['position' => 'ASC', 'id' => 'ASC']);
    }

    public function find(int $id): ?AbstractHelpSection
    {
        return $this->entityManager->find($this->sectionClass, $id);
    }

    public function findBySlug(string $slug): ?AbstractHelpSection
    {
        return $this->entityManager->getRepository($this->sectionClass)->findOneBy(['slug' => $slug]);
    }

    /**
     * Splits an FAQ section's (sanitized) body into questions and answers:
     * every <h3> is a question, and what follows it up to the next <h3> is its answer.
     *
     * @return list<array{question: string, answer: string}>
     */
    public static function faqItems(string $html): array
    {
        $parts = preg_split('#<h3[^>]*>(.*?)</h3>#is', $html, -1, \PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $items = [];
        for ($i = 1; $i + 1 < \count($parts); $i += 2) {
            $items[] = ['question' => trim($parts[$i]), 'answer' => trim($parts[$i + 1])];
        }

        return $items;
    }
}
