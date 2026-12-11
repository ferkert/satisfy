<?php

declare(strict_types=1);

namespace Playbloom\Event;

use Playbloom\Model\RepositoryInterface;
use Symfony\Contracts\EventDispatcher\Event;

class BuildEvent extends Event
{
    public const EVENT_NAME = 'satis_build';

    private ?int $status = null;

    public function __construct(private readonly ?RepositoryInterface $repository = null)
    {
    }

    public function getRepository(): ?RepositoryInterface
    {
        return $this->repository;
    }

    public function getStatus(): ?int
    {
        return $this->status;
    }

    public function setStatus(int $status): void
    {
        $this->status = $status;
    }
}
