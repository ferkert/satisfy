<?php

declare(strict_types=1);

namespace Playbloom\Persister;

interface PersisterInterface
{
    public function load();

    public function flush($content): void;
}
