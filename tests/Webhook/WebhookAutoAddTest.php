<?php

namespace Playbloom\Tests\Webhook;

use PHPUnit\Framework\Attributes\DataProvider;
use Playbloom\Process\ProcessFactory;
use Playbloom\Runner\SatisBuildRunner;
use Playbloom\Service\Manager;
use Playbloom\Tests\Traits\VfsTrait;
use Playbloom\Webhook\GiteaWebhook;
use Playbloom\Webhook\GithubWebhook;
use Playbloom\Webhook\GitlabWebhook;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Process\Process;

/**
 * With the default configuration, a webhook that adds an unknown repository must write one
 * that Satis can build: with a type, and with a URL the VCS host still serves.
 */
class WebhookAutoAddTest extends KernelTestCase
{
    use VfsTrait;
    use ProphecyTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->vfsSetup();
        self::bootKernel();

        // the GitLab webhook builds at once; no real Satis process
        $process = $this->prophesize(Process::class);
        $process->run()->willReturn(0);
        $processFactory = $this->prophesize(ProcessFactory::class);
        $processFactory->create(Argument::cetera())->willReturn($process->reveal());
        self::getContainer()->get(SatisBuildRunner::class)->setProcessFactory($processFactory->reveal());
    }

    #[DataProvider('githubPayloadWebhookProvider')]
    public function testGithubPayloadAddsTheSshUrlAsGitRepository(string $webhookClass): void
    {
        /** @var GithubWebhook $webhook */
        $webhook = self::getContainer()->get($webhookClass);
        $webhook->setAutoAdd(true);

        $request = Request::create(
            '',
            'POST',
            content: file_get_contents(__DIR__ . '/../fixtures/github-push.json')
        );
        $request->headers->set('X-GitHub-Event', 'push');
        $webhook->getResponse($request);

        $this->assertSavedRepository('git@github.com:Codertocat/Hello-World.git', 'git');
    }

    public static function githubPayloadWebhookProvider(): \Generator
    {
        yield 'GitHub' => [GithubWebhook::class];
        yield 'Gitea' => [GiteaWebhook::class];
    }

    public function testGitlabPayloadAddsAGitRepository(): void
    {
        $container = self::getContainer();
        // the service as config/services.yaml defines it, with auto_add_repo enabled
        $webhook = new GitlabWebhook(
            $container->get(Manager::class),
            $container->get('event_dispatcher'),
            $container->getParameter('gitlab.secret'),
            true,
            $container->getParameter('gitlab.auto_add_repo_type'),
            $container->getParameter('gitlab.prefer_ssh_url_type'),
        );

        $request = Request::create(
            '',
            'POST',
            content: file_get_contents(__DIR__ . '/../fixtures/gitlab-push-nonexistant.json')
        );
        $request->headers->set('X-Gitlab-Token', $container->getParameter('gitlab.secret'));
        $webhook->getResponse($request);

        $this->assertSavedRepository('https://gitlab.com/example/nonexistant.git', 'git');
    }

    private function assertSavedRepository(string $url, string $type): void
    {
        $config = json_decode(file_get_contents('vfs://root/satis.json'), true);

        $this->assertCount(1, $config['repositories']);
        $this->assertSame($url, $config['repositories'][0]['url']);
        $this->assertSame($type, $config['repositories'][0]['type']);
    }
}
