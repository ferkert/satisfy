<?php

namespace Ferkert\Model;

use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Configuration class
 *
 * Represent a satis configuration file. The options that select the packages and the options
 * for the output are in their own objects; satis.json has them at the top level, see
 * ConfigurationNormalizer.
 *
 * @author Ludovic Fleury <ludo.fleury@gmail.com>
 */
class Configuration
{
    /**
     * Where Satis writes the repository, relative to the project root (where Satis runs). It is
     * outside the document root: Satisfy serves the files only to signed-in users.
     */
    public const OUTPUT_DIR = 'var/repository';

    /** Satisfy's template for the package page, relative to the project root (where Satis runs). */
    public const DEFAULT_TWIG_TEMPLATE = 'templates/package_page.html.twig';

    private string $name = 'ferkert/satisfy';

    private ?string $description = '';

    private string $homepage = 'http://localhost';

    /**
     * @var \ArrayIterator<string, RepositoryInterface>
     */
    private \ArrayIterator $repositories;

    #[Ignore]
    private PackageSelection $packageSelection;

    #[Ignore]
    private OutputOptions $outputOptions;

    private ?Archive $archive = null;

    /**
     * @var mixed[]|null
     */
    private $config;

    #[SerializedName('_comment')]
    private ?string $comment = null;

    /**
     * Configuration constructor.
     */
    public function __construct()
    {
        $this->repositories = new \ArrayIterator();
        $this->packageSelection = new PackageSelection();
        $this->outputOptions = new OutputOptions();
    }

    /**
     * Get name
     *
     * @return string $name
     */
    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description = null): void
    {
        $this->description = $description;
    }

    public function getHomepage(): string
    {
        return $this->homepage;
    }

    public function setHomepage(string $homepage): void
    {
        $this->homepage = $homepage;
    }

    /**
     * Always Configuration::OUTPUT_DIR: an "output-dir" from satis.json is ignored when loading
     * and replaced when saving.
     */
    #[SerializedName('output-dir')]
    public function getOutputDir(): string
    {
        return self::OUTPUT_DIR;
    }

    /**
     * @return \ArrayIterator<string, RepositoryInterface>
     */
    public function getRepositories(): \ArrayIterator
    {
        return $this->repositories;
    }

    /**
     * @param \ArrayIterator<string, RepositoryInterface>|array<string, RepositoryInterface> $repositories
     *
     * @return $this
     */
    public function setRepositories($repositories): self
    {
        if (is_array($repositories)) {
            $repositories = new \ArrayIterator($repositories);
        }
        $this->repositories = $repositories;

        return $this;
    }

    public function getPackageSelection(): PackageSelection
    {
        return $this->packageSelection;
    }

    public function setPackageSelection(PackageSelection $packageSelection): void
    {
        $this->packageSelection = $packageSelection;
    }

    public function getOutputOptions(): OutputOptions
    {
        return $this->outputOptions;
    }

    public function setOutputOptions(OutputOptions $outputOptions): void
    {
        $this->outputOptions = $outputOptions;
    }

    public function setArchive(?Archive $archive = null): void
    {
        $this->archive = $archive;
    }

    public function getArchive(): ?Archive
    {
        return $this->archive;
    }

    /**
     * @return mixed[]|null
     */
    public function getConfig(): ?array
    {
        return $this->config;
    }

    /**
     * @param mixed[]|string|null $config The options, or the options as JSON
     */
    public function setConfig($config): void
    {
        if (empty($config)) {
            $this->config = null;

            return;
        }

        $this->config = is_string($config) ? json_decode($config, true) : $config;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function setComment(?string $comment): void
    {
        $this->comment = $comment;
    }
}
