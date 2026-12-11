<?php

namespace Ferkert\Persister;

use Ferkert\Model\Configuration;
use Ferkert\Model\OutputOptions;
use Ferkert\Model\PackageSelection;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Keeps the options of PackageSelection and OutputOptions at the top level of satis.json,
 * where Satis expects them. The object normalizer handles each of the three objects, with the
 * callbacks of ConfigurationNormalizer for the lists of that object.
 */
class ConfigurationSectionNormalizer implements
    NormalizerInterface,
    DenormalizerInterface,
    NormalizerAwareInterface,
    DenormalizerAwareInterface
{
    use DenormalizerAwareTrait;
    use NormalizerAwareTrait;

    /**
     * Marks the context in which the object normalizer handles the configuration itself.
     */
    private const string SECTIONS_HANDLED = 'ferkert_configuration_sections_handled';

    #[\Override]
    public function getSupportedTypes(?string $format): array
    {
        // the context decides, so the result must not be cached
        return [Configuration::class => false];
    }

    #[\Override]
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Configuration && !isset($context[self::SECTIONS_HANDLED]);
    }

    /**
     * @param Configuration $data
     *
     * @return array<string, mixed>
     */
    #[\Override]
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        $context[self::SECTIONS_HANDLED] = true;

        // a callback applies to every attribute of that name, also in nested objects: Archive
        // has a blacklist of package names, so the package lists get callbacks only here
        $sections = [
            [$data, [
                'repositories' => ConfigurationNormalizer::normalizeRepositories(...),
            ]],
            [$data->getPackageSelection(), [
                'require' => ConfigurationNormalizer::normalizeRequire(...),
                'blacklist' => ConfigurationNormalizer::normalizeRequire(...),
                'abandoned' => ConfigurationNormalizer::normalizeAbandoned(...),
                'minimumStabilityPerPackage' => ConfigurationNormalizer::normalizePackageStability(...),
            ]],
            [$data->getOutputOptions(), []],
        ];

        $normalized = [];
        foreach ($sections as [$object, $callbacks]) {
            $sectionContext = [AbstractObjectNormalizer::CALLBACKS => $callbacks] + $context;
            $section = $this->normalizer->normalize($object, $format, $sectionContext);
            if (is_array($section)) {
                $normalized = array_merge($normalized, $section);
            }
        }

        return $normalized;
    }

    #[\Override]
    public function supportsDenormalization(
        mixed $data,
        string $type,
        ?string $format = null,
        array $context = [],
    ): bool {
        return Configuration::class === $type && is_array($data) && !isset($context[self::SECTIONS_HANDLED]);
    }

    /**
     * Each object takes its options from the top level and ignores the others.
     *
     * @param array<string, mixed> $data
     */
    #[\Override]
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): Configuration
    {
        $context[self::SECTIONS_HANDLED] = true;

        $configuration = $this->denormalizer->denormalize($data, Configuration::class, $format, $context);
        $configuration->setPackageSelection(
            $this->denormalizer->denormalize($data, PackageSelection::class, $format, $context)
        );
        $configuration->setOutputOptions(
            $this->denormalizer->denormalize($data, OutputOptions::class, $format, $context)
        );

        return $configuration;
    }
}
