<?php

namespace Ferkert\Tests\Webhook;

use Ferkert\Controller\WebhookController;
use Ferkert\Model\Repository;
use Ferkert\Process\ProcessFactory;
use Ferkert\Runner\SatisBuildRunner;
use Ferkert\Service\Manager;
use Ferkert\Tests\Traits\VfsTrait;
use Ferkert\Webhook\BitbucketWebhook;
use PHPUnit\Framework\Attributes\DataProvider;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Process\Process;

class BitbucketWebhookTest extends KernelTestCase
{
    use VfsTrait;
    use ProphecyTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->vfsSetup();
        self::bootKernel();
    }

    #[DataProvider('invalidRequestProvider')]
    public function testInvalidRequestMustThrowException(Request $request): void
    {
        $this->expectException(BadRequestHttpException::class);
        $controller = self::$kernel->getContainer()->get(WebhookController::class);
        $controller->bitbucketAction($request);
    }

    public static function invalidRequestProvider(): \Generator
    {
        // invalid IP
        yield [self::createRequest('', '1.1.1.1')];

        // valid IP, missing content
        yield [Request::create('')];

        // valid IP, missing required param
        $content = ['repository' => ['full_name' => '']];
        yield [self::createRequest($content)];

        // valid content, unknown repository url
        $content = ['repository' => ['full_name' => 'test/test']];
        yield [self::createRequest($content)];

        // valid content in "data", unknown repository url
        $content = ['data' => ['repository' => ['full_name' => 'test/test']]];
        yield [self::createRequest($content)];
    }

    public function testValidRequestMustTriggerBuild(): void
    {
        $container = self::$kernel->getContainer();
        $rootPath = $container->getParameter('kernel.project_dir');

        $processFactory = $this->prophesize(ProcessFactory::class);
        /** @var SatisBuildRunner $builder */
        $builder = $container->get(SatisBuildRunner::class);
        $builder->setProcessFactory($processFactory->reveal());

        /** @var Manager $manager */
        $manager = $container->get(Manager::class);
        $manager->add(new Repository('git@bitbucket.org:test/test.git'));

        $process = $this->prophesize(Process::class);
        $process
            ->run()
            ->shouldBeCalled()
            ->willReturn(0);

        $command = [
            'bin/satis',
            'build',
            'vfs://root/satis.json',
            'var/repository',
            '--skip-errors',
            '--no-ansi',
            '--verbose',
        ];
        $command[] = '--repository-url=git@bitbucket.org:test/test.git';
        $command[] = '--repository-strict';
        $processFactory
            ->create(Argument::exact($command), Argument::type('integer'))
            ->willReturn($process->reveal());
        $processFactory
            ->getRootPath()
            ->willReturn($rootPath);

        $request = self::createRequest(['repository' => ['full_name' => 'test/test']]);
        /** @var BitbucketWebhook $webhook */
        $webhook = $container->get(BitbucketWebhook::class);
        $response = $webhook->getResponse($request);

        $this->assertEquals(0, $response->getContent());
    }

    /**
     * @param mixed[]|string $content The payload, or the body of the request
     */
    protected static function createRequest(array|string $content, string $ipAddress = '127.0.0.1'): Request
    {
        return Request::create('', 'GET', [], [], [], ['REMOTE_ADDR' => $ipAddress], json_encode($content));
    }
}
