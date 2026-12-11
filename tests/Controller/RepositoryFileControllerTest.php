<?php

namespace Ferkert\Tests\Controller;

use Ferkert\Model\Configuration;
use Ferkert\Tests\Traits\UserTrait;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Response;

class RepositoryFileControllerTest extends WebTestCase
{
    use UserTrait;

    protected function setUp(): void
    {
        parent::setUp();
        vfsStream::setup();
    }

    public function testMissingCredentialsGetBasicAuthChallenge(): void
    {
        $client = self::createClient();

        $client->request('GET', '/packages.json');

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertStringStartsWith('Basic ', (string) $client->getResponse()->headers->get('WWW-Authenticate'));
    }

    public function testWrongCredentialsGetBasicAuthChallenge(): void
    {
        $client = self::createClient();
        self::createUser('reader', false, 'right-password');

        $client->request('GET', '/p2/acme/package.json', [], [], [
            'PHP_AUTH_USER' => 'reader',
            'PHP_AUTH_PW' => 'wrong-password',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertStringStartsWith('Basic ', (string) $client->getResponse()->headers->get('WWW-Authenticate'));
    }

    public function testFileIsServedWithValidCredentials(): void
    {
        $client = self::createClient();
        self::createUser('reader', false, 'right-password');

        $this->withRepositoryFile(function (string $name) use ($client): void {
            $client->request('GET', '/' . $name, [], [], [
                'PHP_AUTH_USER' => 'reader',
                'PHP_AUTH_PW' => 'right-password',
            ]);

            $this->assertResponseIsSuccessful();
            $this->assertSame('{"packages":[]}', $client->getInternalResponse()->getContent());
        });
    }

    #[DataProvider('traversalPaths')]
    public function testPathOutsideTheOutputDirectoryIsNotFound(string $path): void
    {
        $client = self::createClient();
        self::createUser('reader', false, 'right-password');

        $this->withRepositoryFile(function () use ($client, $path): void {
            $client->request('GET', $path, [], [], [
                'PHP_AUTH_USER' => 'reader',
                'PHP_AUTH_PW' => 'right-password',
            ]);

            $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        });
    }

    public function testPathWithNulByteIsNotFound(): void
    {
        $client = self::createClient();
        self::createUser('reader', false, 'right-password');

        $this->withRepositoryFile(function (string $name) use ($client): void {
            $client->request('GET', '/' . $name . '%00.txt', [], [], [
                'PHP_AUTH_USER' => 'reader',
                'PHP_AUTH_PW' => 'right-password',
            ]);

            $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        });
    }

    /**
     * @return array<string, array{string}>
     */
    public static function traversalPaths(): array
    {
        return [
            'existing .env in the project root' => ['/../../.env'],
            'existing composer.json in the project root' => ['/../../composer.json'],
        ];
    }

    /**
     * The controller serves the real output directory of the project, so the test puts a
     * uniquely named file there and removes it (and the directory, if the test created it).
     *
     * @param callable(string): void $test
     */
    private function withRepositoryFile(callable $test): void
    {
        $filesystem = new Filesystem();
        $dir = self::getContainer()->getParameter('kernel.project_dir') . '/' . Configuration::OUTPUT_DIR;
        $createdDir = !$filesystem->exists($dir);
        $name = 'test-' . bin2hex(random_bytes(6)) . '.json';
        $filesystem->dumpFile($dir . '/' . $name, '{"packages":[]}');

        try {
            $test($name);
        } finally {
            $filesystem->remove($createdDir ? $dir : $dir . '/' . $name);
        }
    }
}
