<?php

declare(strict_types=1);

namespace Playbloom\Controller;

use Playbloom\Model\Configuration;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Serves the files Satis builds (packages.json, p2/, include/, archives) from the output
 * directory, which is outside the document root. The "composer" firewall authenticates
 * these requests with HTTP Basic.
 */
class RepositoryFileController extends AbstractController
{
    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /**
     * The lowest priority keeps every other route ahead of this catch-all.
     */
    #[Route('/{path}', name: 'repository_file', requirements: ['path' => '.+'], methods: ['GET'], priority: -100)]
    public function fileAction(Request $request, string $path): Response
    {
        // the router decodes %00, and realpath() throws on a NUL byte
        if (str_contains($path, "\0")) {
            return $this->notFound();
        }

        $root = realpath($this->projectDir . '/' . Configuration::OUTPUT_DIR);
        $file = realpath($this->projectDir . '/' . Configuration::OUTPUT_DIR . '/' . $path);

        // realpath() resolves "..", so this also rejects paths and symlinks that lead outside.
        // A plain response, not an exception: Composer only needs the status, and missing files
        // are no errors worth logging.
        if (
            false === $root
            || false === $file
            || !is_file($file)
            || !str_starts_with($file, $root . DIRECTORY_SEPARATOR)
        ) {
            return $this->notFound();
        }

        $response = new BinaryFileResponse($file);
        $response->isNotModified($request);

        return $response;
    }

    private function notFound(): Response
    {
        return new Response('Not Found', Response::HTTP_NOT_FOUND, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
