<?php

namespace Ferkert\Persister;

use Ferkert\Model\Abandoned;
use Ferkert\Model\PackageConstraint;
use Ferkert\Model\PackageStability;
use Ferkert\Model\Repository;
use Ferkert\Model\RepositoryInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\SerializerAwareInterface;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * Converts the lists of satis.json: repositories, and packages as objects by package name. The
 * static normalize methods are callbacks for the object normalizer, see
 * ConfigurationSectionNormalizer.
 */
class ConfigurationNormalizer implements NormalizerInterface, DenormalizerInterface, SerializerAwareInterface
{
    private ?SerializerInterface $serializer = null;

    #[\Override]
    public function normalize(
        mixed $data,
        ?string $format = null,
        array $context = [],
    ): array|string|int|float|bool|\ArrayObject|null {
        return $data;
    }

    #[\Override]
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return false;
    }

    #[\Override]
    public function getSupportedTypes(?string $format): array
    {
        return [
            PackageConstraint::class . '[]' => true,
            RepositoryInterface::class . '[]' => true,
            PackageStability::class . '[]' => true,
            Abandoned::class . '[]' => true,
            \ArrayIterator::class => false,
        ];
    }

    #[\Override]
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        if ($type === PackageConstraint::class . '[]') {
            return $this->denormalizeRequire($data);
        }

        if ($type === RepositoryInterface::class . '[]') {
            return $this->denormalizeRepositories($data);
        }

        if (\ArrayIterator::class === $type) {
            return new \ArrayIterator($this->denormalizeRepositories($data));
        }

        if ($type === PackageStability::class . '[]') {
            return $this->denormalizePackageStability($data);
        }

        if ($type === Abandoned::class . '[]') {
            return $this->denormalizeAbandoned($data);
        }

        if ($this->serializer instanceof DenormalizerInterface) {
            return $this->serializer->denormalize($data, $type, $format, $context);
        }

        return $data;
    }

    #[\Override]
    public function supportsDenormalization(
        mixed $data,
        string $type,
        ?string $format = null,
        array $context = [],
    ): bool {
        // Configuration::$repositories is typed as "\ArrayIterator|RepositoryInterface[]". Since Symfony 7
        // the serializer tries the \ArrayIterator member first and would build an empty iterator, so handle
        // it here.
        if (\ArrayIterator::class === $type) {
            return 'repositories' === ($context['deserialization_path'] ?? null);
        }

        switch ($type) {
            case PackageConstraint::class . '[]':
            case RepositoryInterface::class . '[]':
            case PackageStability::class . '[]':
            case Abandoned::class . '[]':
                return true;
            default:
        }

        return false;
    }

    #[\Override]
    public function setSerializer(SerializerInterface $serializer): void
    {
        $this->serializer = $serializer;
    }

    /**
     * @param array<string, string> $data Version constraints by package name
     *
     * @return PackageConstraint[]
     */
    private function denormalizeRequire($data): array
    {
        $require = [];
        foreach ($data as $package => $constraint) {
            $require[] = new PackageConstraint($package, $constraint);
        }

        return $require;
    }

    /**
     * @param array<array<string, string>> $data
     *
     * @return array<string, Repository>
     */
    private function denormalizeRepositories($data): array
    {
        $list = [];
        foreach ($data as $item) {
            $repository = new Repository($item['url'], $item['type']);
            if (!empty($item['installation-source'])) {
                $repository->setInstallationSource($item['installation-source']);
            }
            $list[$repository->getId()] = $repository;
        }

        return $list;
    }

    /**
     * @param array<string, string> $data Stabilities by package name
     *
     * @return PackageStability[]
     */
    private function denormalizePackageStability($data): array
    {
        $list = [];
        foreach ($data as $package => $stability) {
            $list[] = new PackageStability($package, $stability);
        }

        return $list;
    }

    /**
     * @param array<string, bool|string> $data Replacement packages, or true, by package name
     *
     * @return Abandoned[]
     */
    private function denormalizeAbandoned($data): array
    {
        $list = [];
        foreach ($data as $package => $replacement) {
            if (!is_string($replacement)) {
                $replacement = null;
            }
            $list[] = new Abandoned($package, $replacement);
        }

        return $list;
    }

    /**
     * @param \ArrayIterator<string, RepositoryInterface>|null $repositories
     *
     * @return RepositoryInterface[]
     */
    public static function normalizeRepositories($repositories): array
    {
        if ($repositories instanceof \ArrayIterator) {
            return array_values($repositories->getArrayCopy());
        }

        return [];
    }

    /**
     * @param PackageConstraint[]|null $constraints
     *
     * @return string[]|null
     */
    public static function normalizeRequire($constraints): ?array
    {
        if (empty($constraints)) {
            return null;
        }
        $require = [];
        foreach ($constraints as $constraint) {
            $require[$constraint->getPackage()] = $constraint->getConstraint();
        }

        return $require;
    }

    /**
     * @param Abandoned[]|null $abandoned
     *
     * @return array<string, bool|string>|null
     */
    public static function normalizeAbandoned($abandoned): ?array
    {
        if (empty($abandoned)) {
            return null;
        }
        $list = [];
        foreach ($abandoned as $package) {
            $replacement = $package->getReplacement();
            if (empty($replacement)) {
                $replacement = true;
            }
            $list[$package->getPackage()] = $replacement;
        }

        return $list;
    }

    /**
     * @param PackageStability[] $list
     *
     * @return array<string, string>|null
     */
    public static function normalizePackageStability(array $list): ?array
    {
        if ([] === $list) {
            return null;
        }

        $data = [];
        foreach ($list as $item) {
            $data[$item->getPackage()] = $item->getStability();
        }

        return $data;
    }
}
