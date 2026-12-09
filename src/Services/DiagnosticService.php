<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\MapNode;
use Bugo\SCSS\States\SourceMapState;
use Closure;
use Psr\Log\LoggerInterface;

use function strspn;

final readonly class DiagnosticService
{
    /**
     * @param Closure(): string $sourceFile
     * @param bool $verboseLogging
     * @param LoggerInterface $logger
     * @param (Closure(): SourceMapState)|null $sourceMaps
     */
    public function __construct(
        private Closure $sourceFile,
        private bool $verboseLogging,
        private LoggerInterface $logger,
        private ?Closure $sourceMaps = null,
    ) {}

    public function log(
        DiagnosticType $type,
        string $message,
        ?int $line = null,
        ?int $column = null,
        ?AstNode $origin = null,
    ): void {
        $fragment = $origin === null || $this->sourceMaps === null
            ? null
            : ($this->sourceMaps)()->span($origin);

        if ($fragment !== null && $fragment->reparsed) {
            $position = $fragment->position(strspn($fragment->text, "( \t\n"));

            $this->emit(
                $type,
                $message,
                $fragment->file,
                $column === null ? $position->line : $line,
                $column ?? $position->column,
            );

            return;
        }

        $this->emit($type, $message, ($this->sourceFile)(), $line, $column);
    }

    public function warning(string $message, ?int $line = null, ?AstNode $origin = null): void
    {
        $this->log(DiagnosticType::WARNING, $message, $line, origin: $origin);
    }

    public function warningAt(string $message, AstNode $node, AstNode $callSite): void
    {
        $sourceMaps = $this->sourceMaps === null ? null : ($this->sourceMaps)();
        $span       = $sourceMaps?->span($node) ?? $sourceMaps?->span($callSite);
        $located    = $node instanceof MapNode ? ($node->pairs[0]->key ?? $node) : $node;
        $position   = $span?->position() ?? $located->sourcePosition() ?? $callSite->sourcePosition();

        $this->emit(
            DiagnosticType::WARNING,
            $message,
            $span->file ?? ($this->sourceFile)(),
            $position->line ?? ($callSite instanceof FunctionNode ? $callSite->line : null),
            $position->column ?? null,
        );
    }

    public function error(string $message, ?int $line = null, ?int $column = null): never
    {
        $sourceFile = ($this->sourceFile)();

        $this->emit(DiagnosticType::ERROR, $message, $sourceFile, $line, $column);

        throw new SassErrorException($message, $sourceFile, $line, $column);
    }

    private function emit(
        DiagnosticType $type,
        string $message,
        string $sourceFile,
        ?int $line,
        ?int $column,
    ): void {
        $directive  = $type->directive();

        if ($this->verboseLogging) {
            $logMessage = $message;

            $context = [
                'directive'  => $directive,
                'file'       => $sourceFile,
                'sourceFile' => $sourceFile,
                'line'       => $line,
                'column'     => $column,
            ];
        } else {
            $location   = $sourceFile . ($line !== null ? ':' . $line : '');
            $logMessage = $location ? "$location >>> $message" : $message;
            $context    = [];
        }

        match ($type) {
            DiagnosticType::DEBUG   => $this->logger->debug($logMessage, $context),
            DiagnosticType::WARNING => $this->logger->warning($logMessage, $context),
            DiagnosticType::ERROR   => $this->logger->error($logMessage, $context),
        };
    }
}
