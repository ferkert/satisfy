<?php

namespace Ferkert\Model;

use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * The options of satis.json for the files that Satis writes. They are at the top level of
 * satis.json, see ConfigurationNormalizer.
 */
class OutputOptions
{
    #[SerializedName('output-html')]
    private bool $outputHtml = true;

    #[SerializedName('pretty-print')]
    private bool $prettyPrint = true;

    private bool $providers = false;

    #[SerializedName('providers-history-size')]
    private ?int $providersHistorySize = null;

    #[SerializedName('include-filename')]
    private ?string $includeFilename = null;

    #[SerializedName('twig-template')]
    private ?string $twigTemplate = null;

    #[SerializedName('notify-batch')]
    private ?string $notifyBatch = null;

    /**
     * @var string[]|null
     */
    #[SerializedName('strip-hosts')]
    private ?array $stripHosts = null;

    public function isOutputHtml(): bool
    {
        return $this->outputHtml;
    }

    public function setOutputHtml(bool $outputHtml): void
    {
        $this->outputHtml = $outputHtml;
    }

    public function isPrettyPrint(): bool
    {
        return $this->prettyPrint;
    }

    public function setPrettyPrint(bool $prettyPrint): self
    {
        $this->prettyPrint = $prettyPrint;

        return $this;
    }

    public function isProviders(): bool
    {
        return $this->providers;
    }

    public function setProviders(bool $providers): self
    {
        $this->providers = $providers;

        return $this;
    }

    public function getProvidersHistorySize(): ?int
    {
        return $this->providersHistorySize;
    }

    public function setProvidersHistorySize(?int $providersHistorySize): void
    {
        $this->providersHistorySize = $providersHistorySize;
    }

    public function getIncludeFilename(): ?string
    {
        return $this->includeFilename;
    }

    public function setIncludeFilename(?string $includeFilename = null): self
    {
        if (empty($includeFilename)) {
            $includeFilename = null;
        }
        $this->includeFilename = $includeFilename;

        return $this;
    }

    public function getTwigTemplate(): ?string
    {
        return $this->twigTemplate;
    }

    public function setTwigTemplate(?string $twigTemplate = null): void
    {
        $this->twigTemplate = $twigTemplate;
    }

    public function getNotifyBatch(): ?string
    {
        return $this->notifyBatch;
    }

    public function setNotifyBatch(?string $notifyBatch = null): void
    {
        $this->notifyBatch = $notifyBatch;
    }

    /**
     * @return string[]|null
     */
    public function getStripHosts(): ?array
    {
        return $this->stripHosts;
    }

    /**
     * @param string[] $stripHosts
     */
    public function setStripHosts(?array $stripHosts): void
    {
        $this->stripHosts = $stripHosts;
    }
}
