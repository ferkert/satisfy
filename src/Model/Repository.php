<?php

declare(strict_types=1);

namespace Playbloom\Model;

use Symfony\Component\Serializer\Attribute\SerializedName;

class Repository implements RepositoryInterface, \Stringable
{
    #[SerializedName('installation-source')]
    private string $installationSource = 'dist';

    public function __construct(private string $url = '', private string $type = 'git')
    {
    }

    /**
     * Get the string representation
     */
    public function __toString(): string
    {
        return $this->url;
    }

    /**
     * Get identifier
     */
    public function getId(): string
    {
        return md5($this->getUrl());
    }

    /**
     * {@inheritdoc}
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * {@inheritdoc}
     */
    public function setType(string $type): RepositoryInterface
    {
        $this->type = $type;

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function getUrl(): string
    {
        return $this->url;
    }

    /**
     * {@inheritdoc}
     */
    public function setUrl(string $url): RepositoryInterface
    {
        $this->url = $url;

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function getInstallationSource(): string
    {
        return $this->installationSource;
    }

    /**
     * {@inheritdoc}
     */
    public function setInstallationSource(string $installationSource): RepositoryInterface
    {
        $this->installationSource = $installationSource;

        return $this;
    }
}
