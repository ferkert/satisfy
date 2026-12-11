<?php

namespace Playbloom\Webhook;

use PHPMD\Attribute\SuppressWarnings;
use PHPMD\Rule\CleanCode\BooleanArgumentFlag;
use Playbloom\Model\Repository;
use Playbloom\Model\RepositoryInterface;
use Playbloom\Service\Manager;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;

class GitlabWebhook extends AbstractWebhook
{
    private const string HTTP_TOKEN = 'X-GITLAB-TOKEN';
    private const string BODY_HTTP_URL_KEY = 'git_http_url';
    private const string BODY_SSH_URL_KEY = 'git_ssh_url';

    /** @var bool */
    protected $autoAdd = false;

    /** @var string */
    protected $autoAddType = '';

    /** @var array */
    protected $urlCheckOrder = [self::BODY_HTTP_URL_KEY, self::BODY_SSH_URL_KEY];

    /**
     * The flags are the gitlab.* parameters of the service configuration.
     */
    #[SuppressWarnings(BooleanArgumentFlag::class)]
    public function __construct(
        Manager $manager,
        EventDispatcherInterface $dispatcher,
        ?string $secret = null,
        ?bool $autoAdd = false,
        ?string $autoAddType = 'git',
        ?bool $preferSshUrlType = false,
    ) {
        parent::__construct($manager, $dispatcher);
        $this->secret = $secret;
        $this->autoAdd = $autoAdd;
        $this->autoAddType = $autoAddType;
        if ($preferSshUrlType) {
            $this->urlCheckOrder = [self::BODY_SSH_URL_KEY, self::BODY_HTTP_URL_KEY];
        }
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
