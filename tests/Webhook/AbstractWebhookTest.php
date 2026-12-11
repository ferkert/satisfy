<?php

namespace Ferkert\Tests\Webhook;

use Ferkert\Model\Repository;
use Ferkert\Model\RepositoryInterface;
use Ferkert\Service\Manager;
use Ferkert\Webhook\AbstractWebhook;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

class AbstractWebhookTest extends TestCase
{
    use ProphecyTrait;

    public function testGetResponseReturnsTheCommandExitCode(): void
    {
        $webhook = $this->createWebhook(0);

        $response = $webhook->getResponse(Request::create('/'));

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals('0', $response->getContent());
    }

    public function testGetResponseWithErrorsReturns500(): void
    {
        $webhook = $this->createWebhook(1);

        $response = $webhook->getResponse(Request::create('/'));

        $this->assertEquals(500, $response->getStatusCode());
        $this->assertEquals('1', $response->getContent());
    }

    public function testInvalidArgumentIsBadRequest(): void
    {
        $webhook = $this->createWebhook(0, new \InvalidArgumentException('Invalid request data'));

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Invalid request data');
        $webhook->getResponse(Request::create('/'));
    }

    public function testOtherErrorIsServiceUnavailableWithItsCode(): void
    {
        $error = new \RuntimeException('Cannot acquire lock', 23);
        $webhook = $this->createWebhook(0, $error);

        try {
            $webhook->getResponse(Request::create('/'));
            $this->fail('The error must not be ignored');
        } catch (ServiceUnavailableHttpException $exception) {
            $this->assertSame(23, $exception->getCode());
            $this->assertSame($error, $exception->getPrevious());
        }
    }

    #[DataProvider('tokenProvider')]
    public function testIsValidToken(?string $secret, ?string $token, bool $expected): void
    {
        $webhook = $this->createWebhook(0);
        $webhook->setSecret($secret);

        $this->assertSame($expected, new \ReflectionMethod($webhook, 'isValidToken')->invoke($webhook, $token));
    }

    public static function tokenProvider(): \Generator
    {
        yield 'no secret, no token' => [null, null, true];

        yield 'no secret, a token' => [null, 'token', false];

        yield 'empty secret, no token' => ['', null, false];

        yield 'empty secret, empty token' => ['', '', true];

        yield 'matching token' => ['secret', 'secret', true];

        yield 'wrong token' => ['secret', 'wrong', false];

        yield 'token in another case' => ['secret', 'SECRET', false];

        yield 'no token' => ['secret', null, false];

        // a loose comparison takes numeric strings for equal numbers
        yield 'numeric token' => ['1e3', '1000', false];
    }

    /**
     * @param \Throwable|null $error Thrown when the webhook handles the repository
     */
    public function createWebhook(int $status, ?\Throwable $error = null): AbstractWebhook
    {
        $manager = $this->prophesize(Manager::class);

        $webhook = new class($manager->reveal(), new EventDispatcher()) extends AbstractWebhook {
            public ?int $status = null;

            public ?\Throwable $error = null;

            public function handle(RepositoryInterface $repository): ?int
            {
                if ($this->error instanceof \Throwable) {
                    throw $this->error;
                }

                return $this->status;
            }

            protected function validate(Request $request): void
            {
            }

            protected function getRepository(Request $request): RepositoryInterface
            {
                return new Repository('git@git.example.com', 'git');
            }
        };

        $webhook->status = $status;
        $webhook->error = $error;

        return $webhook;
    }
}
