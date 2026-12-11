<?php

namespace Ferkert\Webhook;

use Ferkert\Model\Repository;
use Ferkert\Model\RepositoryInterface;
use Ferkert\Service\Manager;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

class GithubWebhook extends AbstractWebhook
{
    /**
     * Payload fields compared with the repository URLs in satis.json. The first one found is the
     * URL of an auto-added repository; GitHub no longer serves git_url (git://).
     *
     * @var string[]
     */
    protected array $sourceUrls = ['ssh_url', 'clone_url', 'git_url', 'svn_url'];

    protected bool $autoAdd = false;

    protected string $autoAddType = 'git';

    public function __construct(
        Manager $manager,
        EventDispatcherInterface $dispatcher,
        protected GithubRequestReader $requestReader = new GithubRequestReader(),
    ) {
        parent::__construct($manager, $dispatcher);
    }

    /**
     * @param string[] $sourceUrls
     *
     * @return $this
     */
    public function setSourceUrls(array $sourceUrls): self
    {
        $this->sourceUrls = $sourceUrls;

        return $this;
    }

    /**
     * @return $this
     */
    public function setAutoAdd(bool $autoAdd): self
    {
        $this->autoAdd = $autoAdd;

        return $this;
    }

    /**
     * @return $this
     */
    public function setAutoAddType(string $autoAddType): self
    {
        $this->autoAddType = $autoAddType;

        return $this;
    }

    public function getResponse(Request $request): Response
    {
        try {
            $this->validate($request);
            $repository = $this->getRepository($request);
        } catch (\InvalidArgumentException $exception) {
            throw new BadRequestHttpException($exception->getMessage(), $exception);
        } catch (\Throwable) {
            throw new ServiceUnavailableHttpException();
        }

        $callback = function () use ($repository): void {
            echo 'OK';
            $this->handle($repository);
        };

        // instruct client to close connection after 2 bytes "OK"
        return new StreamedResponse($callback, Response::HTTP_OK, ['Connection' => 'close', 'Content-Length' => 2]);
    }

    protected function validate(Request $request): void
    {
        if (!empty($this->secret)) {
            $this->requestReader->validateSignature($request, $this->secret);
        }
    }

    protected function getUrlPattern(string $url): string
    {
        $pattern = '#^' . $url . '$#';

        return str_replace(['.', ':'], ['\.', '\:'], $pattern);
    }

    protected function getRepository(Request $request): RepositoryInterface
    {
        $payload = $this->requestReader->getPayload($request);
        $repositoryData = $payload['repository'] ?? [];

        $urls = [];
        $originalUrls = [];
        foreach ($this->sourceUrls as $key) {
            $url = $repositoryData[$key] ?? null;
            if (!empty($url)) {
                $originalUrls[] = $url;
                $urls[] = $this->getUrlPattern($url);
            }
        }

        $repository = $this->findRepository($urls);
        if ($repository instanceof RepositoryInterface) {
            return $repository;
        }
        if (!$this->autoAdd || [] === $originalUrls) {
            throw new \InvalidArgumentException('Cannot find specified repository');
        }

        $repository = new Repository($originalUrls[0], $this->autoAddType);
        $this->manager->add($repository);

        return $repository;
    }
}
