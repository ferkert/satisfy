<?php

namespace Ferkert\Webhook;

use Laminas\Diactoros\ResponseFactory;
use Laminas\Diactoros\ServerRequestFactory;
use Laminas\Diactoros\StreamFactory;
use Laminas\Diactoros\UploadedFileFactory;
use Psr\Http\Message\RequestInterface;
use Swop\GitHubWebHook\Event\GitHubEventFactory;
use Swop\GitHubWebHook\Exception\GitHubWebHookException;
use Swop\GitHubWebHook\Exception\InvalidGitHubRequestSignatureException;
use Swop\GitHubWebHook\Security\SignatureValidator;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\Request;

/**
 * Reads GitHub webhook requests with the GitHub webhook library, which works on PSR-7 requests.
 */
class GithubRequestReader
{
    /**
     * @throws \InvalidArgumentException If the signature of the request does not match the secret
     */
    public function validateSignature(Request $request, string $secret): void
    {
        $validator = new SignatureValidator();
        try {
            $validator->validate($this->createPsr7Request($request), $secret);
        } catch (InvalidGitHubRequestSignatureException $exception) {
            throw new \InvalidArgumentException($exception->getMessage(), $exception->getCode(), $exception);
        }
    }

    /**
     * @throws \InvalidArgumentException If the request carries no GitHub event
     *
     * @return array<string, mixed>
     */
    public function getPayload(Request $request): array
    {
        $eventFactory = new GitHubEventFactory();
        try {
            $event = $eventFactory->buildFromRequest($this->createPsr7Request($request));
        } catch (GitHubWebHookException $exception) {
            throw new \InvalidArgumentException($exception->getMessage(), 0, $exception);
        }

        return $event->getPayload();
    }

    private function createPsr7Request(Request $request): RequestInterface
    {
        $psr7Factory = new PsrHttpFactory(
            new ServerRequestFactory(),
            new StreamFactory(),
            new UploadedFileFactory(),
            new ResponseFactory()
        );

        return $psr7Factory->createRequest($request);
    }
}
