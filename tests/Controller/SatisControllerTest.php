<?php

namespace Ferkert\Tests\Controller;

use Ferkert\Controller\SatisController;
use Ferkert\Runner\SatisBuildRunner;
use Ferkert\Service\Manager;
use Ferkert\Tests\Traits\UserTrait;
use Ferkert\Validator\EnvValidator;
use org\bovigo\vfs\vfsStream;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class SatisControllerTest extends WebTestCase
{
    use UserTrait;

    protected function setUp(): void
    {
        parent::setUp();
        vfsStream::setup();
    }

    public function testBuildPage(): void
    {
        $client = self::createClient();
        self::loginAdmin($client);

        $client->request('GET', '/admin/satis/build');

        $this->assertResponseIsSuccessful();
    }

    public function testBuildRunStreamsTheOutputOfTheBuild(): void
    {
        $client = self::createClient();
        self::loginAdmin($client);
        $runner = $this->createStub(SatisBuildRunner::class);
        $runner->method('run')->willReturn((static function (): \Generator {
            yield "'bin/satis' 'build'";
            yield 'OK';
        })());
        self::getContainer()->set(SatisBuildRunner::class, $runner);

        $client->request('GET', '/admin/satis/buildRun');

        $this->assertResponseIsSuccessful();
        $contentType = (string) $client->getResponse()->headers->get('Content-Type');
        $this->assertStringStartsWith('text/event-stream', $contentType);
        $this->assertSame(
            "data: 'bin/satis' 'build'\n\ndata: OK\n\ndata: __done__\n\n",
            $client->getInternalResponse()->getContent(),
        );
    }

    public function testBuildIsOnlyForAdmins(): void
    {
        $client = self::createClient();
        $client->loginUser(self::createUser('reader'));

        $client->request('GET', '/admin/satis/buildRun');

        $this->assertResponseStatusCodeSame(403);
    }

    public function testProtectedControllersSubscribeToTheValidatorAndTheManager(): void
    {
        $services = SatisController::getSubscribedServices();

        $this->assertContains(EnvValidator::class, $services);
        $this->assertContains(Manager::class, $services);
    }
}
