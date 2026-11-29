<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Exceptions\SassErrorException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\BooleanNode;
use Bugo\SCSS\Nodes\DebugNode;
use Bugo\SCSS\Nodes\NullNode;
use Bugo\SCSS\Nodes\NumberNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Services\DiagnosticDirectiveHandler;
use Bugo\SCSS\Services\DiagnosticMessageEvaluator;
use Bugo\SCSS\Services\DiagnosticService;
use Bugo\SCSS\Services\DiagnosticType;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\ValueFactory;
use Tests\Support\ArrayLogger;

describe('DiagnosticDirectiveHandler', function () {
    beforeEach(function () {
        $this->logger          = new ArrayLogger();
        $compilerOptions       = new CompilerOptions(
            style: Style::COMPRESSED,
            verboseLogging: true,
        );
        $this->diagnostics     = new DiagnosticService(
            static fn(): string => 'input.scss',
            $compilerOptions->verboseLogging,
            $this->logger,
        );
        $this->evaluationCalls = [];

        $this->serializer = new ValueSerializer();

        $this->messageEvaluator = mock(DiagnosticMessageEvaluator::class);

        $this->messageEvaluator->shouldReceive('evaluate')->andReturnUsing(
            function (AstNode $message, Environment $env, bool $compressColors): SassValue {
                $this->evaluationCalls[] = [$message, $env, $compressColors];

                return (new ValueFactory())->fromAst($message);
            },
        );

        $this->handler = new DiagnosticDirectiveHandler(
            $compilerOptions->style,
            $this->messageEvaluator,
            $this->serializer,
            $this->diagnostics,
        );

        $this->env = new Environment();
    });

    it('requests compressed debug values and preserves statement coordinates', function () {
        $message   = new StringNode('hello', true);
        $statement = new DebugNode(
            $message,
            3,
            2,
        );

        $this->handler->handle(
            DiagnosticType::DEBUG,
            $message,
            $this->env,
            $statement,
        );

        expect($this->evaluationCalls)->toBe([[$message, $this->env, true]])
            ->and($this->logger->records[0]['message'])->toBe('hello')
            ->and($this->logger->records[0]['context']['line'])->toBe(3)
            ->and($this->logger->records[0]['context']['column'])->toBe(2);
    });

    it(
        'preserves the distinct diagnostic representations of Sass values',
        function (DiagnosticType $type, AstNode $value, string $expected) {
            $this->handler->handle(
                $type,
                $value,
                $this->env,
            );

            expect($this->logger->records[0]['message'])->toBe($expected)
                ->and($this->logger->records[0]['level'])->toBe($type->value)
                ->and($this->logger->records[0]['context']['line'])->toBeNull()
                ->and($this->logger->records[0]['context']['column'])->toBeNull();
        },
    )->with([
        'debug null'   => [DiagnosticType::DEBUG, new NullNode(), 'null'],
        'warn null'    => [DiagnosticType::WARNING, new NullNode(), ''],
        'debug true'   => [DiagnosticType::DEBUG, new BooleanNode(true), 'true'],
        'warn false'   => [DiagnosticType::WARNING, new BooleanNode(false), 'false'],
        'debug number' => [DiagnosticType::DEBUG, new NumberNode(3), '3'],
    ]);

    it('disables color compression for warnings and expanded debug output', function () {
        $message = new StringNode('red');

        $expanded = new DiagnosticDirectiveHandler(
            Style::EXPANDED,
            $this->messageEvaluator,
            $this->serializer,
            $this->diagnostics,
        );

        $this->handler->handle(
            DiagnosticType::WARNING,
            $message,
            $this->env,
        );

        $expanded->handle(
            DiagnosticType::DEBUG,
            $message,
            $this->env,
        );

        expect($this->evaluationCalls)->toBe([
            [$message, $this->env, false],
            [$message, $this->env, false],
        ]);
    });

    it('allows an origin without coordinates', function () {
        $this->handler->handle(
            DiagnosticType::DEBUG,
            new StringNode('manual'),
            $this->env,
            new RootNode(),
        );

        expect($this->logger->records[0]['context']['line'])->toBeNull()
            ->and($this->logger->records[0]['context']['column'])->toBeNull();
    });

    it('logs an error once and preserves its location before throwing', function () {
        $message = new StringNode('boom');
        $origin  = new DebugNode(
            $message,
            5,
            6,
        );
        $caught  = null;

        try {
            $this->handler->handle(
                DiagnosticType::ERROR,
                $message,
                $this->env,
                $origin,
            );
        } catch (SassErrorException $exception) {
            $caught = $exception;
        }

        expect($caught)->toBeInstanceOf(SassErrorException::class);
        /** @var SassErrorException $caught */
        expect($caught->sourceFile)->toBe('input.scss')
            ->and($caught->sourceLine)->toBe(5)
            ->and($caught->sourceColumn)->toBe(6)
            ->and($this->evaluationCalls)->toBe([[$message, $this->env, false]])
            ->and($this->logger->records)->toHaveCount(1)
            ->and($this->logger->records[0]['level'])->toBe('error');

        expect(fn() => $this->handler->handleError($message, $this->env))
            ->toThrow(SassErrorException::class, 'boom');
    });
});
