<?php

declare(strict_types=1);

namespace Ferkert\Persister;

interface PersisterInterface
{
    public function load();

    public function flush($content): void;
}
