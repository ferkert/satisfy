<?php

namespace Playbloom\Service;

use Composer\MetadataMinifier\MetadataMinifier;
use Composer\Package\CompleteAliasPackage;
use Composer\Package\CompletePackage;
use Composer\Package\Loader\ArrayLoader;
use Composer\Satis\Builder\PackagesBuilder;
use Composer\Semver\Comparator;
use Playbloom\Model\Configuration;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reads the packages of the last Satis build from its Composer 2 metadata in the output
 * directory: Satis writes the tags of a package to p2/{name}.json and its branches to
 * p2/{name}~dev.json (see Composer\Satis\Builder\PackagesBuilder). Nothing is cached, so
 * callers always see the last build.
 */
class PackageMetadata
{
    /**
     * Composer's rule for package names (the "name" pattern of its composer.json schema), split
     * at the slash. Only names that match it become file paths. Written without the optional
     * separator of the schema's pattern, which matches the same names but backtracks
     * exponentially on a name that fails late, until PCRE gives up on the whole route regex.
     */
    public const VENDOR_PATTERN = '[a-z0-9]+(?:[_.-][a-z0-9]+)*';
    public const PACKAGE_PATTERN = '[a-z0-9]+(?:(?:[_.]|-{1,2})[a-z0-9]+)*';

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /**
     * @return list<CompletePackage> The branches, then the tags, each from the highest version down;
     *                               empty if the repository has no package of this name
     */
    public function getVersions(string $name): array
    {
        if (!$this->isValidName($name)) {
            return [];
        }

        return [
            ...$this->sortDescending($this->load($name, '~dev')),
            ...$this->sortDescending($this->load($name, '')),
        ];
    }

    /**
     * Whether the repository has a package of this name, for example to link a dependency to it.
     */
    public function has(string $name): bool
    {
        return $this->isValidName($name)
            && (is_file($this->getFile($name, '')) || is_file($this->getFile($name, '~dev')));
    }

    /**
     * The version to show when none is asked for: the highest stable release; without one, the
     * highest pre-release; without any release, the first branch.
     *
     * @param list<CompletePackage> $versions In the order getVersions() returns them
     */
    public static function getDefaultVersion(array $versions): ?CompletePackage
    {
        $releases = array_values(array_filter(
            $versions,
            static fn (CompletePackage $version): bool => 'dev' !== $version->getStability(),
        ));

        return array_find(
            $releases,
            static fn (CompletePackage $version): bool => 'stable' === $version->getStability(),
        )
            ?? $releases[0]
            ?? $versions[0]
            ?? null;
    }

    private function isValidName(string $name): bool
    {
        return 1 === preg_match('#^' . self::VENDOR_PATTERN . '/' . self::PACKAGE_PATTERN . '$#D', $name);
    }

    private function getFile(string $name, string $suffix): string
    {
        return $this->projectDir . '/' . Configuration::OUTPUT_DIR . '/p2/' . $name . $suffix . '.json';
    }

    /**
     * @return list<CompletePackage>
     */
    private function load(string $name, string $suffix): array
    {
        $file = $this->getFile($name, $suffix);
        if (!is_file($file)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $versions = $data['packages'][$name] ?? [];
        if (PackagesBuilder::MINIFY_ALGORITHM_V2 === ($data['minified'] ?? null)) {
            $versions = MetadataMinifier::expand($versions);
        }

        $packages = [];
        foreach (new ArrayLoader()->loadPackages($versions) as $package) {
            // a branch alias, also the one Composer gives the default branch, wraps the branch itself
            $packages[] = $package instanceof CompleteAliasPackage ? $package->getAliasOf() : $package;
        }

        return $packages;
    }

    /**
     * Sorts like Composer\Semver\Semver::rsort(), with the default branch first and branches that
     * Composer cannot order (dev-*) by name.
     *
     * @param list<CompletePackage> $packages
     *
     * @return list<CompletePackage>
     */
    private function sortDescending(array $packages): array
    {
        usort($packages, static function (CompletePackage $left, CompletePackage $right): int {
            if ($left->isDefaultBranch() !== $right->isDefaultBranch()) {
                return $left->isDefaultBranch() ? -1 : 1;
            }
            if (Comparator::greaterThan($left->getVersion(), $right->getVersion())) {
                return -1;
            }
            if (Comparator::lessThan($left->getVersion(), $right->getVersion())) {
                return 1;
            }

            return strnatcasecmp($left->getPrettyVersion(), $right->getPrettyVersion());
        });

        return $packages;
    }
}
