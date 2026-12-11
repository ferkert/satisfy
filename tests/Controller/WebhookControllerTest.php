<?php

declare(strict_types=1);

namespace Ferkert\Tests\Controller;

use Ferkert\Controller\WebhookController;
use Ferkert\Webhook\BitbucketWebhook;
use Ferkert\Webhook\DevOpsWebhook;
use Ferkert\Webhook\GiteaWebhook;
use Ferkert\Webhook\GithubWebhook;
use Ferkert\Webhook\GitlabWebhook;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class WebhookControllerTest extends WebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        vfsStream::setup();
    }

    /**
     * The webhooks are public: without a login, an invalid request reaches the webhook. The
     * exception is not caught, so the error is not logged to the output of the tests.
     */
    #[DataProvider('webhooks')]
    public function testInvalidRequestIsBadRequest(string $path): void
    {
        $client = self::createClient();
        $client->catchExceptions(false);

        $this->expectException(BadRequestHttpException::class);
        $client->request('POST', $path, [], [], ['CONTENT_TYPE' => 'application/json'], '{}');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function webhooks(): array
    {
        return [
            'Bitbucket' => ['/webhook/bitbucket'],
            'GitHub' => ['/webhook/github'],
            'Gitea' => ['/webhook/gitea'],
            'GitLab' => ['/webhook/gitlab'],
            'Azure DevOps' => ['/webhook/devops'],
        ];
    }

    public function testSubscribesToTheWebhooks(): void
    {
        $services = WebhookController::getSubscribedServices();

        $webhooks = [
            BitbucketWebhook::class,
            GithubWebhook::class,
            GiteaWebhook::class,
            GitlabWebhook::class,
            DevOpsWebhook::class,
        ];
        foreach ($webhooks as $webhook) {
            $this->assertContains($webhook, $services);
        }
    }
}
