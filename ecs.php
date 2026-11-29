<?php

declare(strict_types=1);

use PhpCsFixer\Fixer\Basic\NoTrailingCommaInSinglelineFixer;
use PhpCsFixer\Fixer\Import\GlobalNamespaceImportFixer;
use PhpCsFixer\Fixer\Import\NoUnusedImportsFixer;
use PhpCsFixer\Fixer\Import\OrderedImportsFixer;
use PhpCsFixer\Fixer\Operator\NotOperatorWithSuccessorSpaceFixer;
use PhpCsFixer\Fixer\Strict\DeclareStrictTypesFixer;
use PhpCsFixer\Fixer\Strict\StrictParamFixer;
use PhpCsFixer\Fixer\StringNotation\SingleQuoteFixer;
use PhpCsFixer\Fixer\Whitespace\BlankLineBeforeStatementFixer;
use PhpCsFixer\Fixer\Whitespace\HeredocIndentationFixer;
use PhpCsFixer\Fixer\Whitespace\MethodChainingIndentationFixer;
use SlevomatCodingStandard\Sniffs\ControlStructures\RequireMultiLineConditionSniff;
use SlevomatCodingStandard\Sniffs\Functions\RequireMultiLineCallSniff;
use SlevomatCodingStandard\Sniffs\Functions\RequireSingleLineCallSniff;
use Symplify\CodingStandard\Fixer\LineLength\LineLengthFixer;
use Symplify\EasyCodingStandard\Config\ECSConfig;

return ECSConfig::configure()
    ->withPaths([
        __DIR__ . '/benchmark.php',
        __DIR__ . '/ecs.php',
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])
    ->withSkip([
        LineLengthFixer::class => [
            __DIR__ . '/src/CompilerVisitor.php',
            __DIR__ . '/src/Values/CalculationSimplifier.php',
        ],
        RequireMultiLineCallSniff::class => [
            __DIR__ . '/src/CompilerVisitor.php',
            __DIR__ . '/src/Values/CalculationSimplifier.php',
        ],
    ])
    ->withSpacing(lineEnding: "\n")
    ->withPreparedSets(perCs: true)
    ->withRules([
        BlankLineBeforeStatementFixer::class,
        DeclareStrictTypesFixer::class,
        HeredocIndentationFixer::class,
        MethodChainingIndentationFixer::class,
        NoUnusedImportsFixer::class,
        NotOperatorWithSuccessorSpaceFixer::class,
        SingleQuoteFixer::class,
        StrictParamFixer::class,
    ])
    ->withConfiguredRule(NoTrailingCommaInSinglelineFixer::class, [
        'elements' => ['array', 'arguments'],
    ])
    ->withConfiguredRule(GlobalNamespaceImportFixer::class, [
        'import_classes'   => true,
        'import_constants' => true,
        'import_functions' => true,
    ])
    ->withConfiguredRule(OrderedImportsFixer::class, [
        'sort_algorithm' => 'alpha',
        'imports_order'  => ['class', 'function', 'const'],
    ])
    ->withConfiguredRule(HeredocIndentationFixer::class, [
        'indentation' => 'same_as_start',
    ])
    ->withConfiguredRule(RequireMultiLineConditionSniff::class, [
        'minLineLength'                 => 96,
        'alwaysSplitAllConditionParts'  => true,
        'booleanOperatorOnPreviousLine' => false,
    ])
    ->withConfiguredRule(RequireMultiLineCallSniff::class, [
        'minLineLength' => 97,
    ])
    ->withConfiguredRule(RequireSingleLineCallSniff::class, [
        'maxLineLength' => 96,
    ])
    ->withConfiguredRule(LineLengthFixer::class, [
        'line_length'        => 96,
        'inline_short_lines' => false,
    ]);
