<?php

declare(strict_types=1);

namespace Playbloom\Model;

class Abandoned
{
    public function __construct(private string $package, private ?string $replacement)
    {
    }

    public function getPackage(): string
    {
        return $this->package;
    }

    public function setPackage(string $package): void
    {
        $this->package = $package;
    }

    public function getReplacement(): ?string
    {
        return $this->replacement;
    }

    public function setReplacement(?string $replacement): void
    {
        $this->replacement = $replacement;
    }
}
