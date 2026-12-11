<?php

declare(strict_types=1);

namespace Ferkert\Persister;

/**
 * @template T The type of the content that the persister loads and flushes
 */
interface PersisterInterface
{
    /**
     * @return T
     */
    public function load(): mixed;

    /**
     * @param T $content
     */
    public function flush(mixed $content): void;
}
