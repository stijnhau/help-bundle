<?php

declare(strict_types=1);

namespace Stijnhau\HelpBundle\Controller;

use Stijnhau\HelpBundle\Query\HelpReader;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The ready-made help page (stijnhau_help.ui): every section in order, an
 * FAQ section as questions to open. Import with
 *
 *     stijnhau_help:
 *         resource: '@StijnhauHelpBundle/config/routes.php'
 *         prefix: /help
 *         trailing_slash_on_root: false
 *
 * Open to everyone. Override any template under templates/bundles/StijnhauHelpBundle/.
 */
final class HelpController extends AbstractController
{
    public function __construct(private readonly HelpReader $reader)
    {
    }

    #[Route('', name: 'stijnhau_help', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $sections = $this->reader->ordered();
        $faq = [];
        foreach ($sections as $section) {
            if ($section->isFaq()) {
                $faq[$section->getId()] = HelpReader::faqItems($section->getLocalizedBody($request->getLocale()));
            }
        }

        return $this->render('@StijnhauHelp/help/index.html.twig', ['sections' => $sections, 'faq' => $faq]);
    }
}
