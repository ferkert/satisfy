<?php

namespace Ferkert\Tests\Controller;

use Ferkert\Persister\JsonPersister;
use Ferkert\Tests\Traits\UserTrait;
use org\bovigo\vfs\vfsStream;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

class ConfigurationControllerTest extends WebTestCase
{
    use UserTrait;

    protected function setUp(): void
    {
        parent::setUp();
        vfsStream::setup();
    }

    public function testSubmitDefaultValues(): void
    {
        $client = self::createClient();
        self::loginAdmin($client);
        $crawler = $client->request('GET', '/admin/configuration');
        $response = $client->getResponse();
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());

        $form = $crawler->filterXPath('//form');
        $client->submit($form->form());
        $response = $client->getResponse();
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
    }

    /**
     * Every option of satis.json reaches its field and comes back unchanged.
     */
    public function testSubmitKeepsAllOptions(): void
    {
        $satis = json_decode(file_get_contents(__DIR__ . '/../fixtures/satis-full.json'), true);
        $satis['name'] = 'test/test';
        file_put_contents('vfs://root/satis.json', json_encode($satis));

        $client = self::createClient();
        self::loginAdmin($client);
        /** @var JsonPersister $persister */
        $persister = self::getContainer()->get(JsonPersister::class);
        $persister->flush($persister->load());
        $expected = json_decode(file_get_contents('vfs://root/satis.json'), true);

        $crawler = $client->request('GET', '/admin/configuration');
        $client->submit($crawler->filterXPath('//form')->form());

        $this->assertSelectorExists('.alert.theme-success');
        self::assertEquals($expected, json_decode(file_get_contents('vfs://root/satis.json'), true));
    }

    public function testSubmitChangedOptions(): void
    {
        $client = self::createClient();
        self::loginAdmin($client);
        $crawler = $client->request('GET', '/admin/configuration');
        $client->submit($crawler->filterXPath('//form')->form(), [
            'configuration[packageSelection][requireAll]' => true,
            'configuration[packageSelection][minimumStability]' => 'beta',
            'configuration[outputOptions][prettyPrint]' => false,
            'configuration[outputOptions][twigTemplate]' => 'templates/custom.html.twig',
        ]);

        $this->assertSelectorExists('.alert.theme-success');
        $saved = json_decode(file_get_contents('vfs://root/satis.json'), true);
        self::assertTrue($saved['require-all']);
        self::assertSame('beta', $saved['minimum-stability']);
        self::assertFalse($saved['pretty-print']);
        self::assertSame('templates/custom.html.twig', $saved['twig-template']);
    }

    public function testAddStabilityPerPackage(): void
    {
        $values = $this->getMinimalValues();
        $values['configuration']['packageSelection']['minimumStabilityPerPackage'] = [
            [
                'package' => $package = 'psr/log',
                'stability' => $stability = 'alpha',
            ],
        ];

        $client = self::createClient();
        self::loginAdmin($client);
        $client->request('POST', '/admin/configuration', $values);
        $response = $client->getResponse();
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
        $form = $client->getCrawler()->filterXPath('//form')->form();
        $values = $form->getValues();

        $entry = 'configuration[packageSelection][minimumStabilityPerPackage][0]';
        self::assertArrayHasKey($entry . '[package]', $values);
        self::assertArrayHasKey($entry . '[stability]', $values);
        self::assertEquals($package, $values[$entry . '[package]']);
        self::assertEquals($stability, $values[$entry . '[stability]']);
    }

    /**
     * Every new collection entry needs its own model object; a shared empty_data
     * instance made all entries added in one submit end up with the last entry's values.
     */
    public function testAddSeveralCollectionEntriesAtOnce(): void
    {
        // an output-dir from an older satis.json is replaced when saving
        file_put_contents('vfs://root/satis.json', json_encode(['name' => 'test/test', 'output-dir' => 'public']));

        $client = self::createClient();
        self::loginAdmin($client);
        $crawler = $client->request('GET', '/admin/configuration');
        $token = $crawler->filterXPath('//form')->form()->get('configuration[_token]')->getValue();

        $client->request('POST', '/admin/configuration', ['configuration' => [
            '_token' => $token,
            'name' => 'test/test',
            'homepage' => 'http://test.com',
            'packageSelection' => [
                'require' => [
                    ['package' => 'acme/one', 'constraint' => '^1.0'],
                    ['package' => 'acme/two', 'constraint' => '^2.0'],
                ],
                'minimumStabilityPerPackage' => [
                    ['package' => 'acme/one', 'stability' => 'alpha'],
                    ['package' => 'acme/two', 'stability' => 'beta'],
                ],
                'abandoned' => [
                    ['package' => 'acme/old', 'replacement' => 'acme/new'],
                    ['package' => 'acme/older', 'replacement' => ''],
                ],
            ],
        ]]);
        $this->assertEquals(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        $this->assertSelectorExists('.alert.theme-success');

        $saved = json_decode(file_get_contents('vfs://root/satis.json'), true);
        self::assertSame(['acme/one' => '^1.0', 'acme/two' => '^2.0'], $saved['require']);
        self::assertSame(['acme/one' => 'alpha', 'acme/two' => 'beta'], $saved['minimum-stability-per-package']);
        self::assertSame(['acme/old' => 'acme/new', 'acme/older' => true], $saved['abandoned']);
        self::assertSame('var/repository', $saved['output-dir']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getMinimalValues(): array
    {
        $values = json_decode(file_get_contents(__DIR__ . '/../fixtures/satis-minimal.json'), true);

        return [
            'configuration' => $values,
        ];
    }
}
