<?php

namespace Ferkert\Service;

use Ferkert\Exception\MissingConfigException;
use Ferkert\Model\Configuration;
use Ferkert\Model\RepositoryInterface;
use Ferkert\Persister\JsonPersister;
use Ferkert\Persister\PersisterInterface;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\LockInterface;

/**
 * Satis configuration definition manager
 *
 * @author Ludovic Fleury <ludo.fleury@gmail.com>
 */
class Manager
{
    private readonly LockInterface $lock;

    private ?Configuration $configuration = null;

    /**
     * Constructor
     */
    public function __construct(LockFactory $satisLockFactory, private readonly JsonPersister $persister)
    {
        $this->lock = $satisLockFactory->createLock('satis');
    }

    /**
     * Find repositories
     *
     * @return \ArrayIterator<string, RepositoryInterface>
     */
    public function getRepositories(): \ArrayIterator
    {
        return $this->getConfig()->getRepositories();
    }

    /**
     * Find one repository
     *
     * @return RepositoryInterface|null
     */
    public function findOneRepository(string $id)
    {
        return $this->getRepositories()[$id] ?? null;
    }

    /**
     * @return RepositoryInterface|null
     */
    public function findByUrl(string $pattern)
    {
        foreach ($this->getRepositories() as $repository) {
            if (preg_match($pattern, $repository->getUrl())) {
                return $repository;
            }
        }

        return null;
    }

    /**
     * Add a new repository
     */
    public function add(RepositoryInterface $repository): void
    {
        $lock = $this->acquireLock();
        try {
            $this
                ->doAdd($repository)
                ->flush();
        } finally {
            $lock->release();
        }
    }

    /**
     * Adds a array of repositories.
     *
     * @param RepositoryInterface[] $repositories
     */
    public function addAll(array $repositories): void
    {
        $lock = $this->acquireLock();
        try {
            foreach ($repositories as $repository) {
                $this->doAdd($repository);
            }
            $this->flush();
        } finally {
            $lock->release();
        }
    }

    /**
     * Update an existing repository
     *
     * @throws \RuntimeException
     */
    public function update(RepositoryInterface $repository, RepositoryInterface $updated): void
    {
        $repos = $this->getRepositories();
        if (!$repos->offsetExists($repository->getId())) {
            throw new \RuntimeException('Unknown repository');
        }

        $lock = $this->acquireLock();
        try {
            $repos->offsetUnset($repository->getId());
            $repos->offsetSet($updated->getId(), $updated);
            $this->flush();
        } finally {
            $lock->release();
        }
    }

    /**
     * Delete a repository
     */
    public function delete(RepositoryInterface $repository): void
    {
        $lock = $this->acquireLock();
        try {
            $this
                ->getConfig()
                ->getRepositories()
                ->offsetUnset($repository->getId());
            $this->flush();
        } finally {
            $lock->release();
        }
    }

    /**
     * Persist current configuration
     */
    public function flush(): void
    {
        $this->persister->flush($this->getConfig());
    }

    /**
     * Adds a single Repository without flush
     *
     * @return $this
     */
    private function doAdd(RepositoryInterface $repository): self
    {
        $this
            ->getConfig()
            ->getRepositories()
            ->offsetSet($repository->getId(), $repository);

        return $this;
    }

    public function getConfig(): Configuration
    {
        if ($this->configuration instanceof Configuration) {
            return $this->configuration;
        }

        try {
            $this->configuration = $this->persister->load();
        } catch (MissingConfigException) {
            // use default config if file is missing or empty
            $this->configuration = new Configuration();
            // Only new configurations get Satisfy's package page: an existing satis.json without
            // "twig-template" keeps the Satis default, and clearing the field must stay possible.
            $this->configuration->getOutputOptions()->setTwigTemplate(Configuration::DEFAULT_TWIG_TEMPLATE);
        }

        return $this->configuration;
    }

    public function acquireLock(): LockInterface
    {
        if (!$this->lock->acquire()) {
            throw new IOException('Cannot acquire lock for satis configuration file');
        }

        return $this->lock;
    }
}
