<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Exceptions\SassErrorException;
use Closure;
use Psr\Log\LoggerInterface;

final readonly class DiagnosticService
{
    /** @param Closure(): string $sourceFile */
    public function __construct(
        private Closure $sourceFile,
        private bool $verboseLogging,
        private LoggerInterface $logger,
    ) {}

    public function log(DiagnosticType $type, string $message, ?int $line = null, ?int $column = null): void
    {
        $this->emit($type, $message, ($this->sourceFile)(), $line, $column);
    }

    public function warning(string $message, ?int $line = null): void
    {
        $this->log(DiagnosticType::WARNING, $message, $line);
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
