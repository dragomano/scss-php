<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\Services\DiagnosticService;
use Bugo\SCSS\Services\DiagnosticType;
use Psr\Log\AbstractLogger;
use Tests\Support\ArrayLogger;

describe('DiagnosticService', function () {
    beforeEach(function () {
        $this->logger = new ArrayLogger();
    });

    it('logs warnings when verbose logging is disabled', function () {
        $service = new DiagnosticService(
            static fn(): string => 'theme.scss',
            false,
            $this->logger,
        );
        $service->warning('something went wrong');

        expect($this->logger->records)->toHaveCount(1)
            ->and($this->logger->records[0]['level'])->toBe('warning');
    });

    it('logs compact messages with a file prefix', function () {
        $service = new DiagnosticService(
            static fn(): string => 'theme.scss',
            false,
            $this->logger,
        );
        $service->warning('deprecated mixin');

        expect($this->logger->records[0]['message'])->toBe('theme.scss >>> deprecated mixin')
            ->and($this->logger->records[0]['context'])->toBe([]);
    });

    it('includes a provided line number in compact messages', function () {
        $service = new DiagnosticService(
            static fn(): string => 'theme.scss',
            false,
            $this->logger,
        );
        $service->warning('deprecated mixin', 42);

        expect($this->logger->records[0]['message'])->toBe(
            'theme.scss:42 >>> deprecated mixin',
        );
    });

    it('omits the line number when none is provided', function () {
        $service = new DiagnosticService(
            static fn(): string => 'theme.scss',
            false,
            $this->logger,
        );
        $service->warning('deprecated mixin');

        expect($this->logger->records[0]['message'])->not->toContain(':');
    });

    it('logs the full diagnostic context in verbose mode', function () {
        $service = new DiagnosticService(
            static fn(): string => 'theme.scss',
            true,
            $this->logger,
        );
        $service->warning('some warning', 10);

        expect($this->logger->records[0]['message'])->toBe('some warning')
            ->and($this->logger->records[0]['context'])->toBe([
                'directive'  => 'warn',
                'file'       => 'theme.scss',
                'sourceFile' => 'theme.scss',
                'line'       => 10,
                'column'     => null,
            ]);
    });

    it('passes a null line in verbose mode when none is provided', function () {
        $service = new DiagnosticService(
            static fn(): string => 'theme.scss',
            true,
            $this->logger,
        );
        $service->warning('some warning');

        expect($this->logger->records[0]['context']['line'])->toBeNull();
    });

    it('omits the prefix when the source file and line are absent', function () {
        $service = new DiagnosticService(
            static fn(): string => '',
            false,
            $this->logger,
        );
        $service->warning('some warning');

        expect($this->logger->records[0]['message'])->toBe('some warning');
    });

    it('reads the current source for each diagnostic', function () {
        $sourceFile = 'first.scss';

        $service = new DiagnosticService(
            function () use (&$sourceFile): string {
                return $sourceFile;
            },
            true,
            $this->logger,
        );

        $service->log(
            DiagnosticType::DEBUG,
            'first',
            3,
            2,
        );

        $sourceFile = 'second.scss';

        $service->warning('second');

        expect($this->logger->records[0]['level'])->toBe('debug')
            ->and($this->logger->records[0]['context']['sourceFile'])->toBe('first.scss')
            ->and($this->logger->records[0]['context']['column'])->toBe(2)
            ->and($this->logger->records[1]['context']['sourceFile'])->toBe('second.scss');
    });

    it(
        'keeps the same error source in the log and exception when logging changes it',
        function () {
            $logger = new class extends AbstractLogger {
                public string $sourceFile = 'outer.scss';

                public string $loggedSourceFile = '';

                public function log(
                    $level,
                    string|Stringable $message,
                    array $context = [],
                ): void {
                    $this->loggedSourceFile = $context['sourceFile'];
                    $this->sourceFile = 'next.scss';
                }
            };

            $reads = 0;

            $service = new DiagnosticService(
                static function () use ($logger, &$reads): string {
                    $reads++;

                    return $logger->sourceFile;
                },
                true,
                $logger,
            );

            try {
                $service->error(
                    'stop',
                    7,
                    4,
                );
            } catch (SassErrorException $exception) {
                expect($exception->getMessage())->toBe('@error: stop')
                    ->and($exception->sourceFile)->toBe('outer.scss')
                    ->and($exception->sourceLine)->toBe(7)
                    ->and($exception->sourceColumn)->toBe(4);
            }

            expect($logger->loggedSourceFile)->toBe('outer.scss')
                ->and($logger->sourceFile)->toBe('next.scss')
                ->and($reads)->toBe(1);
        },
    );
});
