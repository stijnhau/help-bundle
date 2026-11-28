<?php

declare(strict_types=1);

namespace Stijnhau\HelpBundle\Controller;

use Stijnhau\HelpBundle\Exception\HelpException;
use Stijnhau\HelpBundle\Form\HelpSectionType;
use Stijnhau\HelpBundle\Model\AbstractHelpSection;
use Stijnhau\HelpBundle\Query\HelpReader;
use Stijnhau\HelpBundle\Service\HelpAdmin;
use Stijnhau\HelpBundle\Service\HelpSectionData;
use Stijnhau\ModerationBundle\Model\ModeratableUserInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The ready-made help admin (stijnhau_help.ui): the sections in order,
 * writing, editing, moving and deleting them. Import with
 *
 *     stijnhau_help_admin:
 *         resource: '@StijnhauHelpBundle/config/routes_admin.php'
 *         prefix: /admin/help
 *         trailing_slash_on_root: false
 *
 * Every page requires stijnhau_help.ui.admin_role; HelpAdmin then checks the
 * user is an admin in the moderation bundle's sense too.
 */
final class AdminHelpController extends AbstractController
{
    public function __construct(
        private readonly HelpReader $reader,
        private readonly HelpAdmin $help,
        private readonly TranslatorInterface $translator,
        private readonly string $adminRole,
    ) {
    }

    #[Route('', name: 'stijnhau_help_admin', methods: ['GET'])]
    public function index(): Response
    {
        $this->denyAccessUnlessGranted($this->adminRole);

        return $this->render('@StijnhauHelp/admin/index.html.twig', ['sections' => $this->reader->ordered()]);
    }

    #[Route('/new', name: 'stijnhau_help_admin_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $admin = $this->admin();
        $form = $this->createForm(HelpSectionType::class, ['icon' => '📖'], ['locales' => $this->help->getLocales()])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->help->create($admin, self::input($form));
                $this->flash('flash.created');

                return $this->redirectToRoute('stijnhau_help_admin', [], 303);
            } catch (HelpException $e) {
                $form->addError(new FormError($e->trans($this->translator)));
            }
        }

        return $this->render('@StijnhauHelp/admin/form.html.twig', ['form' => $form, 'section' => null], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/{id<\d+>}/edit', name: 'stijnhau_help_admin_edit', methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request): Response
    {
        $admin = $this->admin();
        $section = $this->reader->find($id) ?? throw $this->createNotFoundException();
        $form = $this->createForm(HelpSectionType::class, self::data($section), ['locales' => $this->help->getLocales()])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->help->update($admin, $section, self::input($form));
                $this->flash('flash.updated');

                return $this->redirectToRoute('stijnhau_help_admin', [], 303);
            } catch (HelpException $e) {
                $form->addError(new FormError($e->trans($this->translator)));
            }
        }

        return $this->render('@StijnhauHelp/admin/form.html.twig', ['form' => $form, 'section' => $section], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/{id<\d+>}/move/{direction<up|down>}', name: 'stijnhau_help_admin_move', methods: ['POST'])]
    public function move(int $id, string $direction, Request $request): Response
    {
        $admin = $this->admin();
        $section = $this->reader->find($id) ?? throw $this->createNotFoundException();
        $this->assertCsrf($request, $id);
        $this->help->move($admin, $section, 'up' === $direction);

        return $this->redirectToRoute('stijnhau_help_admin', [], 303);
    }

    #[Route('/{id<\d+>}/delete', name: 'stijnhau_help_admin_delete', methods: ['POST'])]
    public function delete(int $id, Request $request): Response
    {
        $admin = $this->admin();
        $section = $this->reader->find($id) ?? throw $this->createNotFoundException();
        $this->assertCsrf($request, $id);
        $this->help->delete($admin, $section);
        $this->flash('flash.deleted');

        return $this->redirectToRoute('stijnhau_help_admin', [], 303);
    }

    private function admin(): ModeratableUserInterface
    {
        $this->denyAccessUnlessGranted($this->adminRole);
        $user = $this->getUser();
        if (!$user instanceof ModeratableUserInterface) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    private static function input(FormInterface $form): HelpSectionData
    {
        $d = $form->getData();

        return new HelpSectionData(
            (string) ($d['slug'] ?? ''),
            (string) ($d['icon'] ?? ''),
            (string) ($d['title'] ?? ''),
            (string) ($d['body'] ?? ''),
            isset($d['position']) ? (int) $d['position'] : null,
            (bool) ($d['faq'] ?? false),
            $d['translations'] ?? [],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function data(AbstractHelpSection $s): array
    {
        return ['slug' => $s->getSlug(), 'icon' => $s->getIcon(), 'title' => $s->getTitle(), 'body' => $s->getBody(), 'position' => $s->getPosition(), 'faq' => $s->isFaq(), 'translations' => $s->getTranslations()];
    }

    private function assertCsrf(Request $request, int $id): void
    {
        if (!$this->isCsrfTokenValid('help-'.$id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    private function flash(string $key): void
    {
        $this->addFlash('success', $this->translator->trans($key, [], HelpException::DOMAIN));
    }
}
