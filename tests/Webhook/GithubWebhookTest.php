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
