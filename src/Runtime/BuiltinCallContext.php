<?php

declare(strict_types=1);

namespace Bugo\SCSS\Runtime;

use Bugo\SCSS\Builtins\FunctionRegistry;
use Bugo\SCSS\Exceptions\DeprecatedBuiltinFunctionException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\NamedArgumentNode;
use Closure;

use function str_contains;
use function strtolower;

final readonly class BuiltinCallContext
{
    /**
     * @param Closure(string): void|null $logWarning
     * @param array<int, AstNode|NamedArgumentNode>|null $rawArguments
     */
    public function __construct(
        public ?Environment $environment = null,
        public ?FunctionRegistry $registry = null,
        public ?Closure $logWarning = null,
        public ?string $builtinDisplayName = null,
        public ?array $rawArguments = null,
        public ?int $callLine = null,
        public ?FunctionInvokerInterface $functionInvoker = null,
        public bool $dartSassCompatibility = false,
    ) {}

    public function isGlobalBuiltinCall(): bool
    {
        return ! str_contains($this->builtinDisplayName ?? '', '.');
    }

    /** @return list<AstNode>|null */
    public function rawPositionalArguments(): ?array
    {
        if ($this->rawArguments === null) {
            return null;
        }

        $positional = [];

        foreach ($this->rawArguments as $argument) {
            if ($argument instanceof NamedArgumentNode) {
                continue;
            }

            $positional[] = $argument;
        }

        return $positional;
    }

    public function warn(string $message): void
    {
        if ($this->logWarning !== null) {
            ($this->logWarning)($message);
        }
    }

    public function warnAboutDeprecatedBuiltinFunction(
        string $displayName,
        string $suggestions,
        bool $multipleSuggestions = false,
    ): void {
        if ($this->logWarning === null) {
            return;
        }

        $this->warn((new DeprecatedBuiltinFunctionException(
            strtolower($displayName) . '()',
            $suggestions,
            $multipleSuggestions,
        ))->getMessage());
    }

    public function withBuiltinDisplayName(string $builtinDisplayName): self
    {
        return new self(
            $this->environment,
            $this->registry,
            $this->logWarning,
            $builtinDisplayName,
            $this->rawArguments,
            $this->callLine,
            $this->functionInvoker,
            $this->dartSassCompatibility,
        );
    }
}
