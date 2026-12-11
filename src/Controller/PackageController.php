<?php

namespace Playbloom\Controller;

use Composer\Package\CompletePackage;
use Playbloom\Service\PackageMetadata;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The detail page of a package, linked from the package page. Rendered on every request
 * from the metadata of the last build, so a new build shows at once.
 */
class PackageController extends AbstractController
{
    public function __construct(
        private readonly PackageMetadata $metadata,
    ) {
    }

    /**
     * Names that break Composer's naming rule never match the route, so they never reach the file system.
     */
    #[Route(
        '/packages/{vendor}/{package}',
        name: 'package',
        requirements: ['vendor' => PackageMetadata::VENDOR_PATTERN, 'package' => PackageMetadata::PACKAGE_PATTERN],
        methods: ['GET'],
    )]
    public function packageAction(Request $request, string $vendor, string $package): Response
    {
        $name = $vendor . '/' . $package;
        $versions = $this->metadata->getVersions($name);
        $requested = $request->query->getString('version');
        $version = '' === $requested
            ? PackageMetadata::getDefaultVersion($versions)
            : array_find(
                $versions,
                static fn (CompletePackage $version): bool => $version->getPrettyVersion() === $requested,
            );

        if (null === $version) {
            throw $this->createNotFoundException([] === $versions
                ? sprintf('No package "%s" in the repository.', $name)
                : sprintf('No version "%s" of "%s".', $requested, $name));
        }

        return $this->render('views/package.html.twig', [
            'name' => $name,
            'vendor' => $vendor,
            'package' => $package,
            'versions' => $versions,
            'version' => $version,
            'source_url' => $this->withoutCredentials($version->getSupport()['source'] ?? $version->getSourceUrl()),
            'in_repository' => $this->getPackagesInRepository($version),
        ]);
    }

    /**
     * The packages this version refers to that the repository has, to link them to their pages.
     *
     * @return list<string>
     */
    private function getPackagesInRepository(CompletePackage $version): array
    {
        $names = [
            ...array_keys($version->getRequires()),
            ...array_keys($version->getDevRequires()),
            ...array_keys($version->getSuggests()),
            ...array_keys($version->getProvides()),
            ...array_keys($version->getConflicts()),
            ...array_keys($version->getReplaces()),
            (string) $version->getReplacementPackage(),
        ];
        $names = array_unique(array_map(static fn (int|string $name): string => strtolower((string) $name), $names));

        return array_values(array_filter($names, $this->metadata->has(...)));
    }

    /**
     * Repository URLs may carry an access token (https://token@host/…), which the page must not show.
     */
    private function withoutCredentials(?string $url): ?string
    {
        return null === $url ? null : preg_replace('#^(https?://)[^/@]*@#i', '$1', $url);
    }
}
