<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\Exceptions\ModuleResolutionException;

final readonly class ImportedVariable
{
    public function __construct(
        public Scope $scope,
        public string $name,
        public bool $isStarUse,
        public bool $isAmbiguous = false,
    ) {}

    public function withStarUse(Scope $scope, string $name): self
    {
        if (! $this->isStarUse || $this->isAmbiguous) {
            return $this;
        }

        $origin = $this->scope->findModuleVariableOrigin($this->name)
            ?? ['scope' => $this->scope, 'name' => $this->name];

        $incoming = $scope->findModuleVariableOrigin($name)
            ?? ['scope' => $scope, 'name' => $name];

        return $origin === $incoming ? $this : new self($this->scope, $this->name, true, true);
    }

    public function resolve(string $name): self
    {
        if ($this->isAmbiguous) {
            throw ModuleResolutionException::ambiguousMember($name, ModuleMemberKind::Variable);
        }

        return $this;
    }
}
