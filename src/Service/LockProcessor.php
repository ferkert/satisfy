<?php

namespace Ferkert\Service;

use Ferkert\Model\Repository;

/**
 * Processor for uploaded composer.lock files.
 *
 * @author Julius Beckmann <php@h4cc.de>
 */
class LockProcessor
{
    /**
     * Constructor
     */
    public function __construct(private readonly Manager $manager)
    {
    }

    /**
     * Adds repositories from composer.lock JSON file.
     */
    public function processFile(\SplFileObject $file): void
    {
        $content = $this->getComposerLockData($file);
        $this->addReposFromContent($content);
    }

    /**
     * Reads and decodes json from given file.
     */
    private function getComposerLockData(\SplFileObject $file): mixed
    {
        $json = file_get_contents($file->getRealPath());

        return json_decode($json);
    }

    /**
     * Adds all repos from composer.lock data, even require-dev ones.
     */
    private function addReposFromContent(\stdClass $content): void
    {
        $repositories = [];
        if (!empty($content->packages)) {
            $repositories = $this->getRepositories($content->packages);
        }

        if (!empty($content->{'packages-dev'})) {
            $repositories = array_merge($repositories, $this->getRepositories($content->{'packages-dev'}));
        }

        $this->manager->addAll($repositories);
    }

    /**
     * @param \stdClass[] $packages The packages of a composer.lock file
     *
     * @return Repository[]
     */
    protected function getRepositories(array $packages): array
    {
        $repos = [];

        foreach ($packages as $package) {
            if (empty($package->source)) {
                continue;
            }
            $source = $package->source;
            if (!empty($source->url) && !empty($source->type)) {
                $repo = new Repository();
                $repo
                    ->setUrl($source->url)
                    ->setType($source->type);
                $repos[] = $repo;
            }
        }

        return $repos;
    }
}
