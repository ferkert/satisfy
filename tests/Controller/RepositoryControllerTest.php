<?php

namespace Ferkert\Tests\Controller;

use Ferkert\Tests\Traits\UserTrait;
use Ferkert\Tests\Traits\VfsTrait;
use org\bovigo\vfs\vfsStream;
use org\bovigo\vfs\vfsStreamFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class RepositoryControllerTest extends WebTestCase
{
    use UserTrait;
    use VfsTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->vfsSetup();
    }

    protected function tearDown(): void
    {
        $this->vfsTearDown();
        parent::tearDown();
    }

    public function testRepositoryIndex(): void
    {
        $client = self::createClient();
        self::loginAdmin($client);
        $crawler = $client->request('GET', '/admin');
        $response = $client->getResponse();

        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
        $code = $crawler->filterXPath('//code');
        $this->assertJson($code->text());
        $config = json_decode($code->text());
        $this->assertNotEmpty($config->repositories);
        if (isset($config->repositories[0]->options)) {
            $this->assertNotEmpty($config->repositories[0]->options);
        }
    }

    public function testRepositoryCRUD(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        self::loginAdmin($client);
        $crawler = $client->request('GET', '/admin/new');
        $response = $client->getResponse();

        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
        $form = $crawler->filterXPath('//form');
        $this->assertEquals(Request::METHOD_POST, strtoupper($form->attr('method')));

        // form validation must fail due to invalid url
        $client->submit($form->form());
        $response = $client->getResponse();
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());

        $url = 'git@github.com:YourAccount/YourRepo.git';
        $request = ['type' => 'git', 'url' => $url];
        $client->submit(
            $form->form(),
            ['repository' => $request]
        );
        $response = $client->getResponse();

        $this->assertEquals(Response::HTTP_FOUND, $response->getStatusCode());

        $this->assertTrue($this->vfsRoot->hasChild('satis.json'));
        /** @var vfsStreamFile $configHandle */
        $configHandle = $this->vfsRoot->getChild('satis.json');
        $config = $configHandle->getContent();

        $this->assertJson($config);
        $config = json_decode($config, false);
        $this->assertNotEmpty($config);

        // a new configuration gets the default name and Satisfy's package page template
        $this->assertEquals('ferkert/satisfy', $config->name);
        $this->assertEquals('templates/package_page.html.twig', $config->{'twig-template'});

        self::assertObjectHasProperty('repositories', $config);
        $this->assertIsArray($config->repositories);
        $this->assertEquals($url, $config->repositories[0]->url);
        $this->assertEquals('git', $config->repositories[0]->type);
        $this->assertEquals('dist', $config->repositories[0]->{'installation-source'});

        // update repository
        $params = [
            'type' => 'github',
            'url' => $url2 = 'git@github.com:account/repository.git',
            'installationSource' => 'source',
        ];
        $crawler = $client->request('GET', '/admin/edit/' . md5($url));
        $form = $crawler->filterXPath('//form');
        $client->submit($form->form(), ['repository' => $params]);

        $response = $client->getResponse();
        $this->assertEquals(302, $response->getStatusCode());

        /** @var vfsStreamFile $configHandle */
        $configHandle = $this->vfsRoot->getChild('satis.json');
        $config = json_decode($configHandle->getContent());
        $this->assertEquals($url2, $config->repositories[0]->url);
        $this->assertEquals('github', $config->repositories[0]->type);
        $this->assertEquals('source', $config->repositories[0]->{'installation-source'});

        // remove repository
        $crawler = $client->request('GET', '/admin/delete/' . md5($url2));
        $form = $crawler->filterXPath('//form');
        $client->submit($form->form());
        $response = $client->getResponse();
        $this->assertEquals(302, $response->getStatusCode());
    }

    public function testUploadWithoutFileShowsValidationError(): void
    {
        $client = self::createClient();
        self::loginAdmin($client);
        $crawler = $client->request('GET', '/admin/upload');
        $this->assertEquals(Response::HTTP_OK, $client->getResponse()->getStatusCode());

        $client->submit($crawler->filterXPath('//form')->form());

        $this->assertEquals(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        $this->assertSelectorTextContains('form', 'This value should not be blank.');
    }

    public function testUploadAddsTheRepositoriesOfTheLockFile(): void
    {
        $client = self::createClient();
        self::loginAdmin($client);

        $this->uploadLockFile($client);

        $this->assertResponseRedirects('/admin');
        $config = json_decode((string) file_get_contents('vfs://root/satis.json'), true);
        $this->assertSame(
            [['git', 'https://github.com/acme/foo.git'], ['hg', 'https://example.com/acme/bar']],
            array_map(
                static fn (array $repository): array => [$repository['type'], $repository['url']],
                $config['repositories'],
            ),
        );
    }

    public function testUploadShowsErrorIfTheConfigurationCannotBeSaved(): void
    {
        $client = self::createClient();
        self::loginAdmin($client);
        $this->createReadOnlyConfiguration();

        $this->uploadLockFile($client);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('form', 'Unable to persist the data to "vfs://root/satis.json"');
    }

    public function testNewShowsErrorIfTheConfigurationCannotBeSaved(): void
    {
        $client = self::createClient();
        self::loginAdmin($client);
        $this->createReadOnlyConfiguration();

        $crawler = $client->request('GET', '/admin/new');
        $client->submit($crawler->filterXPath('//form')->form(), [
            'repository' => ['type' => 'git', 'url' => 'git@github.com:acme/bar.git'],
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('form', 'Unable to persist the data to "vfs://root/satis.json"');
    }

    public function testEditShowsErrorIfTheConfigurationCannotBeSaved(): void
    {
        $client = self::createClient();
        self::loginAdmin($client);
        $this->createReadOnlyConfiguration();

        $crawler = $client->request('GET', '/admin/edit/' . md5('git@github.com:acme/foo.git'));
        $client->submit($crawler->filterXPath('//form')->form(), [
            'repository' => ['url' => 'git@github.com:acme/bar.git'],
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('form', 'Unable to persist the data to "vfs://root/satis.json"');
    }

    public function testDeleteShowsErrorIfTheConfigurationCannotBeSaved(): void
    {
        $client = self::createClient();
        self::loginAdmin($client);
        $this->createReadOnlyConfiguration();

        $crawler = $client->request('GET', '/admin/delete/' . md5('git@github.com:acme/foo.git'));
        $client->submit($crawler->filterXPath('//form')->form());

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('form', 'Unable to persist the data to "vfs://root/satis.json"');
    }

    #[DataProvider('unknownRepositoryPaths')]
    public function testUnknownRepositoryRedirectsToTheList(string $path): void
    {
        $client = self::createClient();
        self::loginAdmin($client);

        $client->request('GET', $path);

        $this->assertResponseRedirects('/admin');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unknownRepositoryPaths(): array
    {
        return [
            'edit' => ['/admin/edit/' . md5('git@github.com:acme/unknown.git')],
            'delete' => ['/admin/delete/' . md5('git@github.com:acme/unknown.git')],
        ];
    }

    /**
     * A satis.json with the repository git@github.com:acme/foo.git that cannot be changed.
     */
    private function createReadOnlyConfiguration(): void
    {
        vfsStream::newFile('satis.json', 0444)->at($this->vfsRoot)->setContent((string) json_encode([
            'name' => 'test/test',
            'homepage' => 'http://localhost',
            'repositories' => [['type' => 'git', 'url' => 'git@github.com:acme/foo.git']],
        ]));
    }

    private function uploadLockFile(KernelBrowser $client): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'composer-lock');
        $source = static fn (string $type, string $url): array => [
            'type' => $type,
            'url' => $url,
            'reference' => 'abc',
        ];
        file_put_contents($file, json_encode([
            'packages' => [['name' => 'acme/foo', 'source' => $source('git', 'https://github.com/acme/foo.git')]],
            'packages-dev' => [['name' => 'acme/bar', 'source' => $source('hg', 'https://example.com/acme/bar')]],
        ], JSON_THROW_ON_ERROR));

        try {
            $crawler = $client->request('GET', '/admin/upload');
            $form = $crawler->filterXPath('//form')->form();
            /** @var FileFormField $field */
            $field = $form['composer_lock[file]'];
            $field->upload($file);
            $client->submit($form);
        } finally {
            unlink($file);
        }
    }
}
