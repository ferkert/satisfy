<?php

namespace Ferkert\Model;

use Symfony\Component\Serializer\Attribute\SerializedName;
use Webmozart\Assert\Assert;

/**
 * The options of satis.json that select the packages of the repository and their versions.
 * They are at the top level of satis.json, see ConfigurationNormalizer.
 */
class PackageSelection
{
    /**
     * @var PackageConstraint[]
     */
    #[SerializedName('require')]
    private ?array $require = null;

    #[SerializedName('require-all')]
    private bool $requireAll = false;

    #[SerializedName('require-dependencies')]
    private bool $requireDependencies = false;

    #[SerializedName('require-dev-dependencies')]
    private bool $requireDevDependencies = false;

    #[SerializedName('require-dependency-filter')]
    private bool $requireDependencyFilter = true;

    /**
     * @var PackageConstraint[]
     */
    private array $blacklist = [];

    /**
     * @var Abandoned[]
     */
    private array $abandoned = [];

    #[SerializedName('minimum-stability')]
    private ?string $minimumStability = 'dev';

    /**
     * @var PackageStability[]
     */
    #[SerializedName('minimum-stability-per-package')]
    private array $minimumStabilityPerPackage = [];

    /**
     * @return PackageConstraint[]|null
     */
    public function getRequire(): ?array
    {
        return $this->require;
    }

    /**
     * @param PackageConstraint[] $require
     *
     * @return $this
     */
    public function setRequire(array $require): self
    {
        Assert::allIsInstanceOf($require, PackageConstraint::class);
        $this->require = $require;

        return $this;
    }

    public function isRequireAll(): bool
    {
        return $this->requireAll;
    }

    public function setRequireAll(bool $requireAll): void
    {
        $this->requireAll = $requireAll;
    }

    public function isRequireDependencies(): bool
    {
        return $this->requireDependencies;
    }

    public function setRequireDependencies(bool $requireDependencies): void
    {
        $this->requireDependencies = $requireDependencies;
    }

    public function isRequireDevDependencies(): bool
    {
        return $this->requireDevDependencies;
    }

    public function setRequireDevDependencies(bool $requireDevDependencies): void
    {
        $this->requireDevDependencies = $requireDevDependencies;
    }

    public function isRequireDependencyFilter(): bool
    {
        return $this->requireDependencyFilter;
    }

    public function setRequireDependencyFilter(bool $requireDependencyFilter): self
    {
        $this->requireDependencyFilter = $requireDependencyFilter;

        return $this;
    }

    /**
     * @return PackageConstraint[]|null
     */
    public function getBlacklist(): ?array
    {
        return $this->blacklist;
    }

    /**
     * @param PackageConstraint[]|null $blacklist
     */
    public function setBlacklist(?array $blacklist): void
    {
        $this->blacklist = $blacklist;
    }

    /**
     * @return Abandoned[]|null
     */
    public function getAbandoned(): ?array
    {
        return $this->abandoned;
    }

    /**
     * @param Abandoned[]|null $abandoned
     */
    public function setAbandoned(?array $abandoned): void
    {
        $this->abandoned = $abandoned;
    }

    public function getMinimumStability(): ?string
    {
        return $this->minimumStability;
    }

    public function setMinimumStability(?string $minimumStability): void
    {
        $this->minimumStability = $minimumStability;
    }

    /**
     * @return PackageStability[]
     */
    public function getMinimumStabilityPerPackage(): array
    {
        return $this->minimumStabilityPerPackage;
    }

    /**
     * @param PackageStability[] $minimumStabilityPerPackage
     */
    public function setMinimumStabilityPerPackage(array $minimumStabilityPerPackage): void
    {
        $this->minimumStabilityPerPackage = $minimumStabilityPerPackage;
    }

    public function addMinimumStabilityPerPackage(string $package, string $stability): void
    {
        $this->minimumStabilityPerPackage[] = new PackageStability($package, $stability);
    }
}
