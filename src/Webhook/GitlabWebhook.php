<?php

namespace Ferkert\Webhook;

use Ferkert\Model\Repository;
use Ferkert\Model\RepositoryInterface;
use Symfony\Component\HttpFoundation\Request;

class GitlabWebhook extends AbstractWebhook
{
    private const string HTTP_TOKEN = 'X-GITLAB-TOKEN';
    private const string BODY_HTTP_URL_KEY = 'git_http_url';
    private const string BODY_SSH_URL_KEY = 'git_ssh_url';

    protected bool $autoAdd = false;

    protected string $autoAddType = 'git';

    /**
     * Payload fields compared with the repository URLs in satis.json, in this order. The first
     * one found is the URL of an auto-added repository.
     *
     * @var string[]
     */
    protected array $urlCheckOrder = [self::BODY_HTTP_URL_KEY, self::BODY_SSH_URL_KEY];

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

    /**
     * Compares the SSH URL of the payload before the HTTP URL.
     *
     * @return $this
     */
    public function setPreferSshUrlType(bool $preferSshUrlType): self
    {
        $this->urlCheckOrder = $preferSshUrlType
            ? [self::BODY_SSH_URL_KEY, self::BODY_HTTP_URL_KEY]
            : [self::BODY_HTTP_URL_KEY, self::BODY_SSH_URL_KEY];

        return $this;
    }

    protected function getRepository(Request $request): RepositoryInterface
    {
        $content = json_decode($request->getContent(), true);

        // Starting from GitLab 8.5:
        // - the repository key is deprecated in favor of the project key
        // - the project.ssh_url key is deprecated in favor of the project.git_ssh_url key
        // - the project.http_url key is deprecated in favor of the project.git_http_url key
        $repositoryData = $content['repository'] ?? [];
        if (empty($repositoryData)) {
            $repositoryData = $content['project'] ?? [];
        }

        $urls = [];
        $originalUrls = [];
        foreach ($this->urlCheckOrder as $key) {
            if (empty($repositoryData[$key])) {
                continue;
            }
            $url = $repositoryData[$key];
            $originalUrls[] = $url;
            $urls[] = $this->getUrlPattern($url);
        }

        $repository = $this->findRepository($urls);
        if ($repository instanceof RepositoryInterface) {
            return $repository;
        }
        if (!$this->autoAdd || [] === $originalUrls) {
            $error = sprintf('Cannot find specified repository "%s"', implode(' OR ', $originalUrls));
            throw new \InvalidArgumentException($error);
        }

        $repository = new Repository($originalUrls[0], $this->autoAddType);
        $this->manager->add($repository);

        return $repository;
    }

    protected function getUrlPattern(string $url): string
    {
        $pattern = '#^' . $url . '$#';

        return str_replace(['.', ':'], ['\.', '\:'], $pattern);
    }

    protected function validate(Request $request): void
    {
        if (!$this->isValidToken($request->headers->get(self::HTTP_TOKEN))) {
            throw new \InvalidArgumentException('Invalid Token');
        }
    }
}
