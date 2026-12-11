<?php

declare(strict_types=1);

namespace Playbloom\Tests\Webhook;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Playbloom\Event\BuildEvent;
use Playbloom\Model\Repository;
use Playbloom\Service\Manager;
use Playbloom\Webhook\GiteaWebhook;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class GiteaWebhookTest extends TestCase
{
    use ProphecyTrait;

    private const string SECRET = 'webhook-secret';

    public function testValidSignature(): void
    {
        $content = self::getPayload();
        $request = self::createRequest($content, hash_hmac('sha256', $content, self::SECRET));

        $this->assertBuildIsTriggered($request);
    }

    public function testValidSecretInPayload(): void
    {
        $content = self::getPayload(['secret' => self::SECRET]);

        $this->assertBuildIsTriggered(self::createRequest($content));
    }

    #[DataProvider('invalidRequestProvider')]
    public function testInvalidRequest(string $secret, Request $request): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Invalid Gitea Signature');

        $manager = $this->prophesize(Manager::class);
        $manager->findByUrl(Argument::any())->shouldNotBeCalled();
        $dispatcher = $this->prophesize(EventDispatcher::class);
        $dispatcher->dispatch(Argument::any())->shouldNotBeCalled();

        $webhook = new GiteaWebhook($manager->reveal(), $dispatcher->reveal());
        $webhook->setSecret($secret);
        $webhook->getResponse($request);
    }

    public static function invalidRequestProvider(): \Generator
    {
        $content = self::getPayload();

        yield 'wrong signature' => [self::SECRET, self::createRequest($content, 'invalid')];

        yield 'signature with another secret' => [
            self::SECRET,
            self::createRequest($content, hash_hmac('sha256', $content, 'another-secret')),
        ];

        yield 'no secret in payload' => [self::SECRET, self::createRequest($content)];

        yield 'wrong secret in payload' => [self::SECRET, self::createRequest(self::getPayload(['secret' => 'wrong']))];

        // a loose comparison takes true for equal to every non-empty string
        yield 'true as secret in payload' => [self::SECRET, self::createRequest(self::getPayload(['secret' => true]))];

        // a loose comparison takes numeric strings for equal numbers
        yield 'numeric secret in payload' => ['1e3', self::createRequest(self::getPayload(['secret' => '1000']))];
    }

    private function assertBuildIsTriggered(Request $request): void
    {
        $manager = $this->prophesize(Manager::class);
        $manager
            ->findByUrl(Argument::type('string'))
            ->willReturn(new Repository('git@github.com:Codertocat/Hello-World.git'));
        $dispatcher = $this->prophesize(EventDispatcher::class);
        $dispatcher
            ->dispatch(Argument::type(BuildEvent::class))
            ->will(static function (array $args): BuildEvent {
                $args[0]->setStatus(0);

                return $args[0];
            })
            ->shouldBeCalledTimes(1);

        $webhook = new GiteaWebhook($manager->reveal(), $dispatcher->reveal());
        $webhook->setSecret(self::SECRET);
        $response = $webhook->getResponse($request);

        $this->assertInstanceOf(StreamedResponse::class, $response);
        ob_start();
        $response->sendContent();
        $this->assertSame('OK', ob_get_clean());
    }

    /**
     * @param array<string, mixed> $fields Added to the push payload
     */
    private static function getPayload(array $fields = []): string
    {
        $payload = json_decode((string) file_get_contents(__DIR__ . '/../fixtures/github-push.json'), true);

        return json_encode($fields + $payload, JSON_THROW_ON_ERROR);
    }

    private static function createRequest(string $content, ?string $signature = null): Request
    {
        $request = Request::create('', 'POST', content: $content);
        // Gitea sends the event in the GitHub header too
        $request->headers->set('X-GitHub-Event', 'push');
        if (null !== $signature) {
            $request->headers->set('X-Gitea-Signature', $signature);
        }

        return $request;
    }
}
