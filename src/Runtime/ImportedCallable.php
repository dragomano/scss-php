<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\Exceptions\ModuleResolutionException;

/** @template-covariant T of CallableDefinition|BuiltinFunctionBinding|BuiltinMixinBinding */
final readonly class ImportedCallable
{
    /** @param T $callable */
    public function __construct(
        public CallableDefinition|BuiltinFunctionBinding|BuiltinMixinBinding $callable,
        public bool $isStarUse,
        public bool $isAmbiguous = false,
    ) {}

    /** @return self<T> */
    public function withStarUse(
        CallableDefinition|BuiltinFunctionBinding|BuiltinMixinBinding $callable,
    ): self {
        return ! $this->isStarUse || $this->callable === $callable || $this->isAmbiguous
            ? $this
            : new self($this->callable, true, true);
    }

    /** @return T */
    public function resolve(
        string $name,
        ModuleMemberKind $kind,
    ): CallableDefinition|BuiltinFunctionBinding|BuiltinMixinBinding {
        if ($this->isAmbiguous) {
            throw ModuleResolutionException::ambiguousMember($name, $kind);
        }

        return $this->callable;
    }
}
