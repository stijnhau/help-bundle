<?php

declare(strict_types=1);

namespace Stijnhau\HelpBundle\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Stijnhau\HelpBundle\Exception\HelpException;
use Stijnhau\HelpBundle\Model\AbstractHelpSection;
use Stijnhau\HelpBundle\Query\HelpReader;
use Stijnhau\HelpBundle\Service\HelpAdmin;
use Stijnhau\HelpBundle\Service\HelpSectionData;
use Stijnhau\HelpBundle\Tests\App\Entity\AuditLogEntry;
use Stijnhau\HelpBundle\Tests\App\Entity\User;
use Stijnhau\HelpBundle\Tests\App\TestKernel;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HelpTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = self::getContainer()->get('doctrine.orm.entity_manager');
        (new SchemaTool($this->em))->createSchema($this->em->getMetadataFactory()->getAllMetadata());
    }

    public function testOnlyAdminsEditAndEveryChangeIsAudited(): void
    {
        [$admin, $player] = $this->users();
        $data = new HelpSectionData('getting-started', '🚀', 'Getting started', '<p>Sign up <script>x()</script>and <b>play</b>.</p>', translations: ['nl' => ['title' => 'Aan de slag', 'body' => '']]);

        try {
            $this->help()->create($player, $data);
            self::fail('Players may not edit help.');
        } catch (HelpException $e) {
            self::assertSame('error.not_admin', $e->getKey());
        }

        $first = $this->help()->create($admin, $data);
        self::assertSame('<p>Sign up and <b>play</b>.</p>', $first->getBody());
        self::assertSame('Aan de slag', $first->getLocalizedTitle('nl'));
        self::assertSame($first->getBody(), $first->getLocalizedBody('nl'), 'A missing translated body falls back.');
        self::assertSame(10, $first->getPosition());

        $faq = $this->help()->create($admin, new HelpSectionData('faq', '❓', 'FAQ', '<h3>Is it free?</h3><p>Yes.</p><h3>Can I quit?</h3><p>Any time.</p>', faq: true));
        self::assertSame(20, $faq->getPosition());
        self::assertSame([['question' => 'Is it free?', 'answer' => '<p>Yes.</p>'], ['question' => 'Can I quit?', 'answer' => '<p>Any time.</p>']], HelpReader::faqItems($faq->getBody()));

        $this->help()->move($admin, $faq, true);
        self::assertSame(['faq', 'getting-started'], array_map(static fn (AbstractHelpSection $s) => $s->getSlug(), $this->reader()->ordered()));

        $this->help()->delete($admin, $first);
        $log = array_map(static fn (AuditLogEntry $e) => $e->getAction(), $this->em->getRepository(AuditLogEntry::class)->findBy([], ['id' => 'ASC']));
        self::assertSame(['help.created', 'help.created', 'help.moved', 'help.deleted'], $log);
    }

    public function testTheRulesRefuseBadSections(): void
    {
        [$admin] = $this->users();
        $this->help()->create($admin, new HelpSectionData('rules', '📜', 'Rules', '<p>Be nice.</p>'));
        foreach ([
            'error.slug_invalid' => new HelpSectionData('Not A Slug', '📜', 'T', 'B'),
            'error.slug_taken' => new HelpSectionData('rules', '📜', 'T', 'B'),
            'error.icon_required' => new HelpSectionData('x', ' ', 'T', 'B'),
            'error.title_required' => new HelpSectionData('x', '📜', '', 'B'),
            'error.body_required' => new HelpSectionData('x', '📜', 'T', '<p></p>'),
            'error.unknown_locale' => new HelpSectionData('x', '📜', 'T', 'B', translations: ['de' => ['title' => 'T']]),
        ] as $key => $data) {
            try {
                $this->help()->create($admin, $data);
                self::fail('Expected '.$key);
            } catch (HelpException $e) {
                self::assertSame($key, $e->getKey());
            }
        }
    }

    public function testThePagesEditAndShowTheHelp(): void
    {
        [$admin, $player] = $this->users();
        $this->client->loginUser($player);
        $this->client->request('GET', '/admin/help');
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser($admin);
        $crawler = $this->client->request('GET', '/admin/help/new');
        $this->client->submit($crawler->selectButton('Save')->form([
            'help_section[title]' => 'Questions',
            'help_section[slug]' => 'questions',
            'help_section[icon]' => '❓',
            'help_section[faq]' => true,
            'help_section[body]' => '<h3>How do I win?</h3><p>Score the most points.</p>',
        ]));
        self::assertResponseRedirects('/admin/help', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.help-admin-sections', 'Questions');

        $this->client->loginUser($player);
        $this->client->request('GET', '/help');
        self::assertSelectorTextContains('#questions summary', 'How do I win?');
        self::assertSelectorTextContains('#questions details', 'Score the most points.');
    }

    /**
     * @return list<User>
     */
    private function users(): array
    {
        $users = [new User('admin', true), new User('player')];
        array_walk($users, $this->em->persist(...));
        $this->em->flush();

        return $users;
    }

    private function help(): HelpAdmin
    {
        return self::getContainer()->get('test.'.HelpAdmin::class);
    }

    private function reader(): HelpReader
    {
        return self::getContainer()->get('test.'.HelpReader::class);
    }
}
