<?php

namespace Ferkert\Tests\Controller;

use Composer\MetadataMinifier\MetadataMinifier;
use Composer\Package\Loader\ArrayLoader;
use Composer\Package\RootPackage;
use Composer\Satis\Builder\PackagesBuilder;
use Composer\Satis\Builder\WebBuilder;
use Composer\Semver\VersionParser;
use Ferkert\Model\Configuration;
use Ferkert\Tests\Traits\UserTrait;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PackageControllerTest extends WebTestCase
{
    use UserTrait;

    /** A vendor of its own, so the packages of a test never meet those of a real build. */
    private string $vendor;

    /** @var list<string> What the test created in the real output directory, removed after the test */
    private array $cleanup = [];

    protected function setUp(): void
    {
        parent::setUp();
        vfsStream::setup();
        $this->vendor = 'test-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove(array_reverse($this->cleanup));

        parent::tearDown();
    }

    public function testAnonymousUserIsRedirectedToLogin(): void
    {
        $client = self::createClient();
        $name = $this->writePackage('library', ['1.0.0' => []]);

        $client->request('GET', '/packages/' . $name);

        $this->assertResponseStatusCodeSame(Response::HTTP_FOUND);
        $this->assertStringEndsWith('/login', (string) $client->getResponse()->headers->get('Location'));

        // packages.json stays with the stateless Composer firewall
        $client->request('GET', '/packages.json');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testDetailPageShowsPackageInstallCommandVersionsAndDefaultVersion(): void
    {
        $client = $this->createUserClient();
        $name = $this->writePackage('library', [
            '1.0.0' => ['description' => 'The first release'],
            '1.1.0' => [
                'description' => 'A library for the tests',
                'type' => 'symfony-bundle',
                'license' => ['MIT'],
                'homepage' => 'https://example.org/library',
                'time' => '2024-05-01T10:00:00+00:00',
                'source' => [
                    'type' => 'git',
                    'url' => 'https://secret-token@git.example.org/acme/library.git',
                    'reference' => str_repeat('a', 40),
                ],
                'dist' => [
                    'type' => 'zip',
                    'url' => 'https://repo.example.org/dist/library-1.1.0.zip',
                    'reference' => str_repeat('a', 40),
                ],
                'authors' => [
                    ['name' => 'Ada Author', 'homepage' => 'https://example.org/ada'],
                    ['name' => 'Bob Builder'],
                ],
                'keywords' => ['testing', 'acme'],
                'support' => [
                    'issues' => 'https://git.example.org/acme/library/issues',
                    'docs' => 'javascript:alert(1)',
                ],
            ],
            'dev-main' => ['default-branch' => true],
        ]);

        $crawler = $client->request('GET', '/packages/' . $name);

        $this->assertResponseIsSuccessful();
        $this->assertSame($name, $crawler->filter('h1')->text());
        $this->assertSame('A library for the tests', $crawler->filter('.page-lead')->text());
        $this->assertSame(['symfony-bundle', 'MIT'], $this->getTexts($crawler->filter('.page-heading .badge')));
        $this->assertSame('composer require ' . $name, $crawler->filter('#package-require')->text());
        $this->assertCount(1, $crawler->filter('button[data-copy="#package-require"]'));
        $this->assertSame('1.1.0', $crawler->filter('#version-title')->text());
        $this->assertSame(['dev-main', '1.1.0', '1.0.0'], $this->getVersionList($crawler));
        $this->assertSame('1.1.0', $this->getCurrentVersion($crawler));

        $facts = $crawler->filter('.package-facts');
        $this->assertSame(
            'https://example.org/library',
            $facts->filter('a[href="https://example.org/library"]')->text()
        );
        $this->assertSame(
            'https://git.example.org/acme/library.git',
            $facts->filter('a[href="https://git.example.org/acme/library.git"]')->text()
        );
        $this->assertStringNotContainsString('secret-token', (string) $client->getResponse()->getContent());
        $this->assertSame('Issues', $facts->filter('a[href="https://git.example.org/acme/library/issues"]')->text());
        $this->assertStringContainsString('Documentation', $facts->text());
        $this->assertCount(0, $crawler->filter('a[href^="javascript:"]'));
        $this->assertSame(
            '1.1.0 (zip)',
            $facts->filter('a[href="https://repo.example.org/dist/library-1.1.0.zip"]')->text()
        );
        $this->assertStringContainsString('Ada Author, Bob Builder', $facts->text());
        $this->assertStringContainsString('acme, testing', $facts->text());
    }

    /**
     * @param list<string> $versions
     */
    #[DataProvider('defaultVersions')]
    public function testDefaultVersion(array $versions, string $expected): void
    {
        $client = $this->createUserClient();
        $data = array_fill_keys($versions, []);
        if (isset($data['dev-main'])) {
            $data['dev-main'] = ['default-branch' => true];
        }
        $name = $this->writePackage('library', $data);

        $crawler = $client->request('GET', '/packages/' . $name);

        $this->assertResponseIsSuccessful();
        $this->assertSame($expected, $crawler->filter('#version-title')->text());
        $this->assertSame($expected, $this->getCurrentVersion($crawler));
    }

    /**
     * @return array<string, array{string[], string}>
     */
    public static function defaultVersions(): array
    {
        return [
            'highest stable release' => [['dev-main', '1.0.0', '1.2.0', '1.10.0', '2.0.0-beta1'], '1.10.0'],
            'highest pre-release without a stable release' => [['dev-main', '1.0.0-beta1', '1.0.0-RC1'], '1.0.0-RC1'],
            'default branch without a release' => [['dev-feature', 'dev-main'], 'dev-main'],
        ];
    }

    public function testVersionListHasBranchesFirstThenTagsFromTheHighest(): void
    {
        $client = $this->createUserClient();
        // minified like Satis writes it with "minify"
        $name = $this->writePackage('library', [
            '1.0.0' => [],
            'dev-feature' => [],
            '10.0.0' => [],
            '2.x-dev' => [],
            '2.0.0' => [],
            'dev-main' => ['default-branch' => true],
            '2.0.0-RC1' => [],
        ], true);

        $crawler = $client->request('GET', '/packages/' . $name);

        $this->assertResponseIsSuccessful();
        $this->assertSame(
            ['dev-main', '2.x-dev', 'dev-feature', '10.0.0', '2.0.0', '2.0.0-RC1', '1.0.0'],
            $this->getVersionList($crawler)
        );
    }

    public function testSelectedVersion(): void
    {
        $client = $this->createUserClient();
        $name = $this->writePackage('library', [
            '1.0.0' => ['description' => 'The first release'],
            '1.2.0' => ['description' => 'The latest release'],
        ]);

        $crawler = $client->request('GET', '/packages/' . $name . '?version=1.0.0');

        $this->assertResponseIsSuccessful();
        $this->assertSame('1.0.0', $crawler->filter('#version-title')->text());
        $this->assertSame('The first release', $crawler->filter('.page-lead')->text());
        $this->assertSame('1.0.0', $this->getCurrentVersion($crawler));
        $this->assertSame(
            '/packages/' . $name . '?version=1.2.0',
            $crawler->filter('.package-version-list a')->eq(0)->attr('href')
        );
    }

    public function testUnknownVersionIsNotFound(): void
    {
        $client = $this->createUserClient();
        $name = $this->writePackage('library', ['1.0.0' => []]);
        // rethrown instead of rendered, so the expected 404 is not logged as an error
        $client->catchExceptions(false);

        $this->expectException(NotFoundHttpException::class);
        $client->request('GET', '/packages/' . $name . '?version=9.9.9');
    }

    public function testUnknownPackageIsNotFound(): void
    {
        $client = $this->createUserClient();
        $this->writePackage('library', ['1.0.0' => []]);
        $client->catchExceptions(false);

        $this->expectException(NotFoundHttpException::class);
        $client->request('GET', '/packages/' . $this->vendor . '/unknown');
    }

    /**
     * These paths never reach PackageController; the catch-all route of RepositoryFileController
     * answers them with a plain 404, as no such file exists in the output directory.
     */
    #[DataProvider('invalidPaths')]
    public function testInvalidNameIsNotFound(string $path): void
    {
        $client = $this->createUserClient();
        $this->writePackage('library', ['1.0.0' => []]);
        // metadata under the upper-case name, which the route must not reach
        $this->writePackage('library', ['1.0.0' => []], false, strtoupper($this->vendor) . '/LIBRARY');

        $client->request(
            'GET',
            str_replace(['%vendor%', '%VENDOR%'], [$this->vendor, strtoupper($this->vendor)], $path)
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertSame('Not Found', $client->getResponse()->getContent());
    }

    /**
     * The router matches no route for paths with "." or ".." segments, so they reach no controller at all.
     */
    #[DataProvider('dotSegmentPaths')]
    public function testDotSegmentIsNotRouted(string $path): void
    {
        $client = $this->createUserClient();
        $this->writePackage('library', ['1.0.0' => []]);
        $client->catchExceptions(false);

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('No route found');
        $client->request('GET', str_replace('%vendor%', $this->vendor, $path));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function dotSegmentPaths(): array
    {
        return [
            'parent directory' => ['/packages/../%vendor%/library'],
            'parent directory as package' => ['/packages/%vendor%/..'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidPaths(): array
    {
        return [
            'upper case' => ['/packages/%VENDOR%/LIBRARY'],
            'special characters' => ['/packages/%vendor%/library$'],
            'encoded space' => ['/packages/%vendor%/lib%20rary'],
            'three segments' => ['/packages/%vendor%/library/1.0.0'],
            'long name that fails at the end' => ['/packages/%vendor%/library' . str_repeat('a1', 20) . '$'],
        ];
    }

    public function testDependenciesOfTheVersion(): void
    {
        $client = $this->createUserClient();
        $other = $this->writePackage('other', ['1.0.0' => []]);
        $name = $this->writePackage('library', [
            '1.0.0' => ['require-dev' => ['phpunit/phpunit' => '^11.0']],
            '2.0.0' => [
                'require' => ['php' => '>=8.2', $other => '^1.0', 'psr/log' => '^3.0'],
                'require-dev' => ['phpunit/phpunit' => '^12.0'],
                'suggest' => [$other => 'For the other features'],
                'provide' => ['psr/log-implementation' => '3.0.0'],
                'conflict' => [$this->vendor . '/legacy' => '<2.0'],
                'replace' => [$this->vendor . '/library-core' => 'self.version'],
            ],
            '3.0.0' => [],
        ]);

        $crawler = $client->request('GET', '/packages/' . $name . '?version=2.0.0');

        $this->assertResponseIsSuccessful();
        $sections = $crawler->filter('.package-links');
        $this->assertSame(
            ['Requires', 'Requires (dev)', 'Suggests', 'Provides', 'Conflicts', 'Replaces'],
            $this->getTexts($sections->filter('.package-links-title'))
        );
        $requires = $sections->eq(0);
        $this->assertSame(['php', $other, 'psr/log'], $this->getTexts($requires->filter('li > :first-child')));
        $this->assertSame(['>=8.2', '^1.0', '^3.0'], $this->getTexts($requires->filter('.package-link-constraint')));
        // only packages of this repository link to their page
        $this->assertSame(
            ['/packages/' . $other],
            $requires->filter('a')->each(static fn (Crawler $node): ?string => $node->attr('href'))
        );
        $this->assertSame('/packages/' . $other, $sections->eq(2)->filter('a')->attr('href'));
        $this->assertSame('For the other features', $sections->eq(2)->filter('.package-link-reason')->text());
        $this->assertSame('<2.0', $sections->eq(4)->filter('.package-link-constraint')->text());
        $this->assertCount(0, $sections->eq(4)->filter('a'));

        // kinds without entries have no section
        $crawler = $client->request('GET', '/packages/' . $name . '?version=1.0.0');
        $this->assertSame(['Requires (dev)'], $this->getTexts($crawler->filter('.package-links-title')));

        $crawler = $client->request('GET', '/packages/' . $name . '?version=3.0.0');
        $this->assertCount(0, $crawler->filter('.package-links'));
        $this->assertSelectorTextContains('.package-link-groups', 'This version has no dependencies.');
    }

    public function testAbandonedPackage(): void
    {
        $client = $this->createUserClient();
        $other = $this->writePackage('other', ['1.0.0' => []]);
        $name = $this->writePackage('library', [
            '1.0.0' => [],
            '2.0.0' => ['abandoned' => true],
            '3.0.0' => ['abandoned' => $other],
        ]);

        $crawler = $client->request('GET', '/packages/' . $name . '?version=1.0.0');
        $this->assertCount(0, $crawler->filter('.package-abandoned'));

        $crawler = $client->request('GET', '/packages/' . $name . '?version=2.0.0');
        $this->assertSame('Abandoned. No replacement was suggested.', $crawler->filter('.package-abandoned')->text());

        $crawler = $client->request('GET', '/packages/' . $name);
        $this->assertSame('Abandoned. Use ' . $other . ' instead.', $crawler->filter('.package-abandoned')->text());
        $this->assertSame('/packages/' . $other, $crawler->filter('.package-abandoned a')->attr('href'));
    }

    /**
     * The package page is rendered by Satis during the build, so this renders it like Satis does.
     */
    public function testPackagePageLinksToTheDetailPages(): void
    {
        $outputDir = vfsStream::setup('output')->url();
        $loader = new ArrayLoader();
        $packages = [
            $loader->load([
                'name' => 'acme/library',
                'version' => '1.0.0',
                'description' => 'A library',
                'homepage' => 'https://example.org',
                'authors' => [['name' => 'Ada Author']],
                'support' => ['issues' => 'https://example.org/issues'],
                'dist' => ['type' => 'zip', 'url' => 'https://example.org/library.zip'],
            ]),
            $loader->load(['name' => 'acme/other', 'version' => '2.0.0', 'require' => ['acme/library' => '^1.0']]),
        ];
        $rootPackage = new RootPackage('acme/repository', '1.0.0.0', '1.0.0');
        $rootPackage->setHomepage('https://satis.example.org');

        $builder = new WebBuilder(new NullOutput(), $outputDir, [
            'twig-template' => \dirname(__DIR__, 2) . '/' . Configuration::DEFAULT_TWIG_TEMPLATE,
        ], false);
        $builder->setRootPackage($rootPackage);
        $builder->dump($packages);

        $crawler = new Crawler((string) file_get_contents($outputDir . '/index.html'));
        $this->assertSame(
            ['packages/acme/library', 'packages/acme/other'],
            $crawler->filter('.package-name a')->each(static fn (Crawler $node): ?string => $node->attr('href'))
        );
        $this->assertSame('acme/library', $crawler->filter('.package-name a')->eq(0)->text());
        $this->assertSame('A library', $crawler->filter('.package-description')->eq(0)->text());
        $this->assertCount(2, $crawler->filter('.package-version'));
        $this->assertCount(0, $crawler->filter('.package-details'));
        $this->assertStringNotContainsString('<summary>Details</summary>', $crawler->html());
    }

    private function createUserClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser(self::createUser('reader'));

        return $client;
    }

    /**
     * @return list<string>
     */
    private function getVersionList(Crawler $crawler): array
    {
        return $this->getTexts($crawler->filter('.package-version-list a > .font-monospace'));
    }

    private function getCurrentVersion(Crawler $crawler): string
    {
        return $crawler->filter('.package-version-list [aria-current]')->filter('.font-monospace')->text();
    }

    /**
     * @return list<string>
     */
    private function getTexts(Crawler $nodes): array
    {
        return $nodes->each(static fn (Crawler $node): string => $node->text());
    }

    /**
     * Writes the metadata of a package like Satis's PackagesBuilder: the tags to p2/{name}.json,
     * the branches to p2/{name}~dev.json.
     *
     * @param array<string, array<string, mixed>> $versions The package data by version
     *
     * @return string The package name
     */
    private function writePackage(
        string $package,
        array $versions,
        bool $minify = false,
        ?string $name = null,
    ): string {
        $name ??= $this->vendor . '/' . $package;
        $files = ['' => [], '~dev' => []];
        foreach ($versions as $version => $data) {
            $version = (string) $version;
            $file = 'dev' === VersionParser::parseStability($version) ? '~dev' : '';
            $files[$file][] = ['name' => $name, 'version' => $version] + $data;
        }

        $dir = $this->getOutputDir();
        $this->cleanup[] = $dir . '/p2/' . explode('/', $name)[0];
        $filesystem = new Filesystem();
        foreach ($files as $suffix => $data) {
            $json = ['packages' => [$name => $minify ? MetadataMinifier::minify($data) : $data]];
            if ($minify) {
                $json['minified'] = PackagesBuilder::MINIFY_ALGORITHM_V2;
            }
            $filesystem->dumpFile($dir . '/p2/' . $name . $suffix . '.json', json_encode($json, JSON_THROW_ON_ERROR));
        }

        return $name;
    }

    /**
     * The real output directory of the project, which the controller reads. Notes the output
     * directory or p2/ if the test is about to create them, to remove them afterwards.
     */
    private function getOutputDir(): string
    {
        $dir = self::getContainer()->getParameter('kernel.project_dir') . '/' . Configuration::OUTPUT_DIR;
        foreach ([$dir, $dir . '/p2'] as $path) {
            if (!is_dir($path) && !in_array($path, $this->cleanup, true)) {
                $this->cleanup[] = $path;
            }
        }

        return $dir;
    }
}
