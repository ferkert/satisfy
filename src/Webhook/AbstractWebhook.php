<?php

namespace Ferkert\Webhook;

use Ferkert\Event\BuildEvent;
use Ferkert\Model\RepositoryInterface;
use Ferkert\Service\Manager;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

abstract class AbstractWebhook
{
    protected ?string $secret = null;

    public function __construct(protected Manager $manager, protected EventDispatcherInterface $dispatcher)
    {
    }

    /**
     * @return $this
     */
    public function setSecret(?string $secret): self
    {
        $this->secret = $secret;

        return $this;
    }

    /**
     * Compares the token of a request with the secret in constant time. Without a secret, only
     * a request without a token is valid.
     */
    protected function isValidToken(?string $token): bool
    {
        if (null === $this->secret || null === $token) {
            return $this->secret === $token;
        }

        return hash_equals($this->secret, $token);
    }

    /**
     * @throws BadRequestHttpException
     * @throws ServiceUnavailableHttpException
     */
    public function getResponse(Request $request): Response
    {
        try {
            $this->validate($request);
            $repository = $this->getRepository($request);
            $status = $this->handle($repository);
        } catch (\InvalidArgumentException $exception) {
            throw new BadRequestHttpException($exception->getMessage(), $exception);
        } catch (\Throwable $exception) {
            throw new ServiceUnavailableHttpException(null, '', $exception, $exception->getCode());
        }

        return new Response((string) $status, 0 === $status ? Response::HTTP_OK : Response::HTTP_INTERNAL_SERVER_ERROR);
    }

    public function handle(RepositoryInterface $repository): ?int
    {
        $event = new BuildEvent($repository);
        $this->dispatcher->dispatch($event);

        return $event->getStatus();
    }

    /**
     * @throws \InvalidArgumentException
     */
    abstract protected function validate(Request $request): void;

    /**
     * @throws \InvalidArgumentException
     */
    abstract protected function getRepository(Request $request): RepositoryInterface;

    /**
     * @param string[] $urls Patterns of the repository URL, see getUrlPattern() of the webhooks
     */
    protected function findRepository(array $urls): ?RepositoryInterface
    {
        foreach ($urls as $url) {
            $repository = $this->manager->findByUrl($url);
            if ($repository) {
                return $repository;
            }
        }

        return null;
    }
}
