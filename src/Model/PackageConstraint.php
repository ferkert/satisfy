<?php

declare(strict_types=1);

namespace Playbloom\Model;

class PackageConstraint
{
    public function __construct(private string $package, private string $constraint)
    {
    }

    public function getPackage(): string
    {
        return $this->package;
    }

    /**
     * @return $this
     */
    public function setPackage(string $package): static
    {
        $this->package = $package;

        return $this;
    }

    public function getConstraint(): string
    {
        return $this->constraint;
    }

    /**
     * @return $this
     */
    public function setConstraint(string $constraint): static
    {
        $this->constraint = $constraint;

        return $this;
    }
}
