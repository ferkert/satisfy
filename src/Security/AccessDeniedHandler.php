<?php

declare(strict_types=1);

namespace Playbloom\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Authorization\AccessDeniedHandlerInterface;
use Twig\Environment;

/**
 * Signed-in users without the admin role get a 403 page instead of the exception page.
 */
class AccessDeniedHandler implements AccessDeniedHandlerInterface
{
    public function __construct(private readonly Environment $twig)
    {
    }

    #[\Override]
    public function handle(Request $request, AccessDeniedException $accessDeniedException): Response
    {
        return new Response($this->twig->render('views/forbidden.html.twig'), Response::HTTP_FORBIDDEN);
    }
}
