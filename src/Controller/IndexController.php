<?php

namespace Playbloom\Controller;

use Playbloom\Model\Configuration;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class IndexController extends AbstractController
{
    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    #[Route('/', name: 'index')]
    public function indexAction(): Response
    {
        $indexFile = $this->projectDir . '/' . Configuration::OUTPUT_DIR . '/index.html';
        if (!file_exists($indexFile)) {
            return $this->render('unavailable.html.twig');
        }

        $html = (string) file_get_contents($indexFile);
        // the package page marks admin-only parts, see templates/package_page.html.twig
        if (!$this->isGranted('ROLE_ADMIN')) {
            $html = (string) preg_replace('#<!-- admin -->.*?<!-- /admin -->#s', '', $html);
        }

        return new Response($html);
    }
}
