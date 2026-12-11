<?php

namespace Ferkert\Tests\Webhook;

use Ferkert\Event\BuildEvent;
use Ferkert\Model\Repository;
use Ferkert\Service\Manager;
use Ferkert\Webhook\GithubWebhook;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

class GithubWebhookTest extends TestCase
{
    use ProphecyTrait;

    #[DataProvider('invalidRequestProvider')]
    public function testInvalidRequest(Request $request): void
    {
        $this->expectException(BadRequestHttpException::class);

        $handler = new GithubWebhook($this->getManagerMock()->reveal(), $this->getDispatcherMock()->reveal());
        $handler->getResponse($request);
    }

    public static function invalidRequestProvider(): \Generator
    {
        yield [self::createRequest([], '')];

        yield [self::createRequest([])];

        yield [self::createRequest(['repository' => []])];
    }

    public function testValidRequest(): void
    {
        $manager = $this->getManagerMock();
        $manager
            ->findByUrl(Argument::type('string'))
            ->willReturn(new Repository('git://github.com/Codertocat/Hello-World.git'))
            ->shouldBeCalledTimes(1);

        $dispatcher = $this->getDispatcherMock();
        $dispatcher
            ->dispatch(Argument::type(BuildEvent::class))
            ->will(
                function ($args) {
                    $args[0]->setStatus(0);

                    return $args[0];
                }
            )
            ->shouldBeCalledTimes(1);

        $request = self::createRequest(file_get_contents(__DIR__ . '/../fixtures/github-push.json'));
        $handler = new GithubWebhook($manager->reveal(), $dispatcher->reveal());
        $response = $handler->getResponse($request);

        $this->assertInstanceOf(StreamedResponse::class, $response);
        ob_start();
        $response->sendContent();
        $result = ob_get_clean();

        $this->assertEquals('OK', $result);
    }

    public function testValidRequestWithRepoAutoAdd(): void
    {
        $manager = $this->getManagerMock();
        $manager
            ->findByUrl(Argument::type('string'))
            ->willReturn(null)
            ->shouldBeCalledTimes(4);

        $manager
            ->add(Argument::type(Repository::class))
            ->shouldBeCalledTimes(1);

        $dispatcher = $this->getDispatcherMock();
        $dispatcher
            ->dispatch(Argument::type(BuildEvent::class))
            ->will(
                function ($args) {
                    $args[0]->setStatus(0);

                    return $args[0];
                }
            )
            ->shouldBeCalledTimes(1);

        $request = self::createRequest(file_get_contents(__DIR__ . '/../fixtures/github-push.json'));
        $handler = new GithubWebhook($manager->reveal(), $dispatcher->reveal());
        $handler->setAutoAdd(true);
        $handler->setAutoAddType('github');
        $response = $handler->getResponse($request);

        $this->assertInstanceOf(StreamedResponse::class, $response);
        ob_start();
        $response->sendContent();
        $result = ob_get_clean();

        $this->assertEquals('OK', $result);
    }

    public function testAutoAddUsesTheSshUrlAndTheGitTypeByDefault(): void
    {
        $added = null;
        $manager = $this->getManagerMock();
        $manager
            ->findByUrl(Argument::type('string'))
            ->willReturn(null);
        $manager
            ->add(Argument::type(Repository::class))
            ->will(function ($args) use (&$added): void {
                $added = $args[0];
            });

        $request = self::createRequest(file_get_contents(__DIR__ . '/../fixtures/github-push.json'));
        $handler = new GithubWebhook($manager->reveal(), $this->getDispatcherMock()->reveal());
        $handler->setAutoAdd(true);
        $handler->getResponse($request);

        $this->assertInstanceOf(Repository::class, $added);
        $this->assertSame('git@github.com:Codertocat/Hello-World.git', $added->getUrl());
        $this->assertSame('git', $added->getType());
    }

    public function testRequestSignedWithTheSecretTriggersBuild(): void
    {
        $manager = $this->getManagerMock();
        $manager
            ->findByUrl(Argument::type('string'))
            ->willReturn(new Repository('git@github.com:Codertocat/Hello-World.git'));
        $dispatcher = $this->getDispatcherMock();
        $dispatcher
            ->dispatch(Argument::type(BuildEvent::class))
            ->willReturnArgument(0)
            ->shouldBeCalledTimes(1);

        $content = (string) file_get_contents(__DIR__ . '/../fixtures/github-push.json');
        $request = self::createRequest($content);
        $request->headers->set('X-Hub-Signature-256', 'sha256=' . hash_hmac('sha256', $content, 'secret'));
        $handler = new GithubWebhook($manager->reveal(), $dispatcher->reveal());
        $handler->setSecret('secret');
        $response = $handler->getResponse($request);

        ob_start();
        $response->sendContent();
        $this->assertSame('OK', ob_get_clean());
    }

    #[DataProvider('invalidSignatureProvider')]
    public function testRequestWithInvalidSignatureIsBadRequest(?string $signature): void
    {
        $manager = $this->getManagerMock();
        $manager->findByUrl(Argument::any())->shouldNotBeCalled();

        $content = (string) file_get_contents(__DIR__ . '/../fixtures/github-push.json');
        $request = self::createRequest($content);
        if (null !== $signature) {
            $request->headers->set('X-Hub-Signature-256', $signature);
        }
        $handler = new GithubWebhook($manager->reveal(), $this->getDispatcherMock()->reveal());
        $handler->setSecret('secret');

        $this->expectException(BadRequestHttpException::class);
        $handler->getResponse($request);
    }

    public static function invalidSignatureProvider(): \Generator
    {
        yield 'no signature' => [null];

        yield 'signed with another secret' => ['sha256=' . hash_hmac('sha256', 'payload', 'other secret')];
    }

    public function testUnexpectedErrorIsServiceUnavailable(): void
    {
        $manager = $this->getManagerMock();
        $manager
            ->findByUrl(Argument::type('string'))
            ->willThrow(new \RuntimeException('Satis file is empty.'));

        $request = self::createRequest((string) file_get_contents(__DIR__ . '/../fixtures/github-push.json'));
        $handler = new GithubWebhook($manager->reveal(), $this->getDispatcherMock()->reveal());

        $this->expectException(ServiceUnavailableHttpException::class);
        $handler->getResponse($request);
    }

    /**
     * @param mixed[]|string $content The payload, or the body of the request
     */
    protected static function createRequest(array|string $content, string $event = 'push'): Request
    {
        if (!is_string($content)) {
            $content = json_encode($content);
        }
        $request = Request::create('', 'GET', [], [], [], [], $content);
        $request->headers->set('X-GitHub-Event', $event);

        return $request;
    }

    /**
     * @return ObjectProphecy<Manager>
     */
    protected function getManagerMock(): ObjectProphecy
    {
        return $this->prophesize(Manager::class);
    }

    /**
     * @return ObjectProphecy<EventDispatcher>
     */
    protected function getDispatcherMock(): ObjectProphecy
    {
        return $this->prophesize(EventDispatcher::class);
    }
}
