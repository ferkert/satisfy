<?php

/** @noinspection PhpUndefinedMethodInspection */

declare(strict_types=1);

namespace Ferkert\Tests\Webhook;

use Ferkert\Event\BuildEvent;
use Ferkert\Model\Repository;
use Ferkert\Service\Manager;
use Ferkert\Webhook\DevOpsWebhook;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class DevOpsWebhookTest extends TestCase
{
    use ProphecyTrait;

    protected const SECRET = '12345';

    #[DataProvider('invalidRequestProvider')]
    public function testInvalidRequest(Request $request): void
    {
        $this->expectException(BadRequestHttpException::class);

        /** @noinspection PhpParamsInspection */
        $handler = new DevOpsWebhook(
            $this->getManagerMock()->reveal(),
            $this->getDispatcherMock()->reveal(),
            self::SECRET
        );
        $handler->getResponse($request);
    }

    public function testValidRequest(): void
    {
        $manager = $this->getManagerMock();
        $manager
            ->findByUrl(Argument::type('string'))
            ->willReturn(new Repository('https://dev.azure.com/path/to/repo/_git/satisfy'))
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

        $request = self::createRequest(file_get_contents(__DIR__ . '/../fixtures/devops-push.json'), self::SECRET);
        /** @noinspection PhpParamsInspection */
        $handler = new DevOpsWebhook($manager->reveal(), $dispatcher->reveal(), self::SECRET);
        $response = $handler->getResponse($request);

        self::assertEquals(Response::HTTP_OK, $response->getStatusCode());
        self::assertEquals(0, $response->getContent());
    }

    public function testInvalidTokenRequest(): void
    {
        $manager = $this->getManagerMock();
        $manager
            ->findByUrl(Argument::type('string'))
            ->willReturn(new Repository('https://dev.azure.com/path/to/repo/_git/satisfy'))
            ->shouldBeCalledTimes(0);

        $dispatcher = $this->getDispatcherMock();
        $dispatcher
            ->dispatch(Argument::type(BuildEvent::class))
            ->shouldBeCalledTimes(0);

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Invalid Token');
        $request = self::createRequest(file_get_contents(__DIR__ . '/../fixtures/devops-push.json'), 'invalid-token');
        /** @noinspection PhpParamsInspection */
        $handler = new DevOpsWebhook($manager->reveal(), $dispatcher->reveal(), self::SECRET);
        $response = $handler->getResponse($request);

        self::assertEquals(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
    }

    public function testUnknownRepositoryIsBadRequest(): void
    {
        $manager = $this->getManagerMock();
        $manager
            ->findByUrl('#/path/to/repo/_git/satisfy$#')
            ->willReturn(null)
            ->shouldBeCalledTimes(1);
        $dispatcher = $this->getDispatcherMock();
        $dispatcher->dispatch(Argument::any())->shouldNotBeCalled();

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Invalid Repository');
        $request = self::createRequest(file_get_contents(__DIR__ . '/../fixtures/devops-push.json'), self::SECRET);
        $handler = new DevOpsWebhook($manager->reveal(), $dispatcher->reveal(), self::SECRET);
        $handler->getResponse($request);
    }

    public static function invalidRequestProvider(): \Generator
    {
        yield [self::createRequest([], '')];

        yield [self::createRequest([], self::SECRET)];

        yield [self::createRequest(['resource' => ['repository' => ['url' => '']]])];
    }

    /**
     * @param mixed[]|string $content The payload, or the body of the request
     */
    protected static function createRequest(array|string $content, ?string $token = null): Request
    {
        if (!is_string($content)) {
            $content = json_encode($content);
        }
        $request = Request::create('', 'GET', [], [], [], [], $content);
        if (null !== $token) {
            $request->headers->set('X-DEVOPS-TOKEN', $token);
        }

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
