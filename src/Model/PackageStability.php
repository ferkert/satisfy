<?php

declare(strict_types=1);

namespace Playbloom\Model;

class PackageStability
{
    public function __construct(private string $package, private string $stability)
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

    public function getStability(): string
    {
        return $this->stability;
    }

    public function setStability(string $stability): void
    {
        $this->stability = $stability;
    }
}
