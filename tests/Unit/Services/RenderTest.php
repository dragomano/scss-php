<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerContext;
use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\CommentNode;
use Bugo\SCSS\Nodes\FunctionNode;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Nodes\SourcePosition;
use Bugo\SCSS\Output\DeferredChunk;
use Bugo\SCSS\SourceMap\SourceMapBuilder;
use Bugo\SCSS\SourceMap\SourceMapMapping;
use Bugo\SCSS\SourceMap\SourceMapOrigin;
use Bugo\SCSS\SourceMap\SourceMapPosition;
use Tests\Support\RuntimeFactory;

it('collects source coordinates from syntax values without a visitor protocol', function () {
    $context = new CompilerContext();
    $render  = RuntimeFactory::createRuntime(context: $context)->render();
    $output  = '';

    $context->session()->sourceMapState->collectMappings = true;

    $render->appendChunk(
        $output,
        '  red',
        new ColorNode(
            'red',
            7,
            4,
        ),
    );
    $render->appendChunk(
        $output,
        'empty',
        new RootNode(),
    );
    $render->appendChunk(
        $output,
        'custom()',
        new FunctionNode('custom', line: 9),
    );

    expect($output)->toBe('  redemptycustom()')
        ->and($context->session()->sourceMapState->mappings)->toHaveCount(1)
        ->and($context->session()->sourceMapState->mappings[0]->original->line)->toBe(7)
        ->and($context->session()->sourceMapState->mappings[0]->original->column)->toBe(3)
        ->and($context->session()->sourceMapState->mappings[0]->generated->column)->toBe(2);
});

it(
    'captures and restores the saved source-map owner after the active session changes',
    function () {
        $context = new CompilerContext();
        $render = RuntimeFactory::createRuntime(context: $context)->render();
        $idle = $context->enterCompilation('outer.scss');
        $outerSession = $context->session();
        $outer = $outerSession->sourceMapState;
        $outer->collectMappings = true;
        $output = '';
        $render->appendChunk(
            $output,
            'base',
            new CommentNode(
                'base',
                false,
                1,
                1,
            ),
        );
        $saved = $render->savePosition();
        $render->appendChunk(
            $output,
            'mapped',
            new CommentNode(
                'mapped',
                false,
                2,
                1,
            ),
        );
        $mapping = $outer->mappings[1];

        $context->enterCompilation('inner.scss');
        $inner = $context->session()->sourceMapState;
        $inner->collectMappings = true;
        $innerOutput = '';
        $render->appendChunk(
            $innerOutput,
            'inner',
            new CommentNode(
                'inner',
                false,
                3,
                1,
            ),
        );
        $innerSaved = $render->savePosition();

        try {
            $chunk = $render->createDeferredChunk('mapped', $saved);
            $render->restorePosition($saved);

            expect($chunk->mappings)->toBe([$mapping])
                ->and($outer->generatedColumn)->toBe(4)
                ->and($outer->mappings)->toHaveCount(1)
                ->and($render->savePosition())->toBe($innerSaved)
                ->and($inner->mappings)->toHaveCount(1);

            $context->leaveCompilation($outerSession);

            expect($render->savePosition())->toBe($saved);
        } finally {
            $context->leaveCompilation($idle);
        }
    },
);

it('renders indentation and trims trailing newlines', function () {
    $runtime = RuntimeFactory::createRuntime();
    $render  = $runtime->render();

    expect($render->indentPrefix(2))->toBe('    ')
        ->and($render->trimTrailingNewlines("a\n\n"))->toBe('a')
        ->and($render->indentLines("a\n\nb", '  '))->toBe("  a\n\n  b");
});

it('collects source mappings before a trailing newline', function () {
    $compilerContext = new CompilerContext();

    $runtime = RuntimeFactory::createRuntime(
        options: new CompilerOptions(sourceMapFile: 'output.css.map', includeSources: true),
        context: $compilerContext,
    );

    $render = $runtime->render();
    $output = '';

    $compilerContext->session()->sourceMapState->collectMappings = true;

    $render->appendChunk(
        $output,
        '.a',
        new CommentNode(
            'x',
            false,
            2,
            3,
        ),
    );

    $mapping = $compilerContext->session()->sourceMapState->mappings[0];

    $render->appendChunk($output, "\n");

    expect($output)->toBe(".a\n")
        ->and($compilerContext->session()->sourceMapState->mappings)->toBe([$mapping])
        ->and($mapping->original->line)->toBe(2)
        ->and($mapping->original->column)->toBe(2)
        ->and($compilerContext->session()->sourceMapState->generatedLine)->toBe(2)
        ->and($compilerContext->session()->sourceMapState->generatedColumn)->toBe(0);
});

it('prepends a charset and shifts mappings only for non-ascii output', function () {
    $compilerContext = new CompilerContext();

    $runtime = RuntimeFactory::createRuntime(
        options: new CompilerOptions(sourceMapFile: 'output.css.map'),
        context: $compilerContext,
    );

    $render = $runtime->render();

    $compilerContext->session()->sourceMapState->mappings = [
        new SourceMapMapping(new SourceMapPosition(1, 0), new SourceMapPosition(1, 0)),
    ];

    // ASCII output keeps the CSS and mappings untouched.
    expect($render->prependCharset('.a{color:red}'))->toBe('.a{color:red}')
        ->and($compilerContext->session()->sourceMapState->mappings[0]->generated->line)->toBe(
            1,
        );

    // Non-ASCII output gets the charset prefix and every mapping shifts down one line.
    $result = $render->prependCharset('.a{content:"→"}');

    expect($result)->toBe("@charset \"UTF-8\";\n" . '.a{content:"→"}')
        ->and($compilerContext->session()->sourceMapState->mappings[0]->generated->line)->toBe(
            2,
        );
});

it('handles render edge cases for chunks source maps and remapping helpers', function () {
    $compilerContext = new CompilerContext();

    $runtime = RuntimeFactory::createRuntime(
        options: new CompilerOptions(sourceMapFile: 'output.css.map'),
        context: $compilerContext,
    );

    $render = $runtime->render();
    $builder = new SourceMapBuilder();
    $output = 'seed';

    $render->appendChunk($output, '');

    expect($output)->toBe('seed');

    $compilerContext->session()->sourceMapState->collectMappings = true;
    $compilerContext->session()->sourceMapState->generatedLine   = 3;
    $compilerContext->session()->sourceMapState->generatedColumn = 7;

    expect($render->trimAndAdjustState("abc\n"))->toBe('abc')
        ->and($compilerContext->session()->sourceMapState->generatedLine)->toBe(2)
        ->and($compilerContext->session()->sourceMapState->generatedColumn)->toBe(3);

    $compilerContext->session()->sourceMapState->collectMappings = false;

    $owner = new stdClass();

    $render->addPendingValueMapping(
        2,
        new SourceMapOrigin(new SourcePosition(4, 5)),
        $owner,
    );

    expect($compilerContext->session()->sourceMapState->pendingValueMappings)->toBe([])
        ->and($builder->shouldRemapMappingsAfterOptimization(
            'output.css.map',
            20001,
            str_repeat('a', 150000),
            str_repeat('b', 150000),
        ))
        ->toBeTrue()
        ->and($builder->shouldRemapMappingsAfterOptimization(
            'output.css.map',
            75001,
            str_repeat('a', 150001),
            str_repeat('b', 156002),
        ))
        ->toBeFalse()
        ->and($builder->shouldRemapMappingsAfterOptimization(
            'output.css.map',
            30000,
            str_repeat('a', 150001),
            str_repeat('b', 150002),
        ))
        ->toBeTrue();

    $mappings = [];

    $builder->appendMapping(
        $mappings,
        2,
        3,
        null,
    );

    expect($mappings)->toBe([])
        ->and($builder->remapMappingsAfterOptimization([], 'before', 'after'))->toBe([]);

    $map = $builder->buildOldToNewOffsetMap('ab', 'aXb');

    expect($map[1])->toBe(2)
        ->and($builder->offsetToLineColumnUsingLineStarts([], 5))->toBe([1, 5]);
});

it('tracks generated positions for multiline chunks', function () {
    $compilerContext = new CompilerContext();

    $runtime = RuntimeFactory::createRuntime(
        options: new CompilerOptions(sourceMapFile: 'output.css.map'),
        context: $compilerContext,
    );

    $render = $runtime->render();
    $output = '';

    $compilerContext->session()->sourceMapState->collectMappings = true;
    $compilerContext->session()->sourceMapState->generatedLine   = 1;
    $compilerContext->session()->sourceMapState->generatedColumn = 0;

    $render->appendChunk($output, "a\nbc");

    expect($output)->toBe("a\nbc")
        ->and($compilerContext->session()->sourceMapState->generatedLine)->toBe(2)
        ->and($compilerContext->session()->sourceMapState->generatedColumn)->toBe(2);
});

it(
    'remaps multiline deferred chunk mappings using the original column on later lines',
    function () {
        $compilerContext = new CompilerContext();

        $runtime = RuntimeFactory::createRuntime(
            options: new CompilerOptions(sourceMapFile: 'output.css.map'),
            context: $compilerContext,
        );

        $render = $runtime->render();
        $output = '';

        $compilerContext->session()->sourceMapState->collectMappings = true;
        $compilerContext->session()->sourceMapState->generatedLine   = 10;
        $compilerContext->session()->sourceMapState->generatedColumn = 4;

        $deferred = new DeferredChunk(
            "x\ny",
            1,
            2,
            [
                new SourceMapMapping(new SourceMapPosition(1, 3), new SourceMapPosition(2, 3)),
                new SourceMapMapping(new SourceMapPosition(2, 5), new SourceMapPosition(4, 6)),
            ],
        );

        $render->appendDeferredChunk($output, $deferred);

        expect($output)->toBe("x\ny")
            ->and($compilerContext->session()->sourceMapState->mappings)->toHaveCount(2)
            ->and(
                $compilerContext->session()->sourceMapState->mappings[0]->generated->line,
            )->toBe(
                10,
            )
            ->and(
                $compilerContext->session()->sourceMapState->mappings[0]->generated->column,
            )->toBe(
                5,
            )
            ->and(
                $compilerContext->session()->sourceMapState->mappings[1]->generated->line,
            )->toBe(
                11,
            )
            ->and(
                $compilerContext->session()->sourceMapState->mappings[1]->generated->column,
            )->toBe(
                5,
            );
    },
);

it('covers edge branches of the source map remapping helper', function () {
    $builder = new SourceMapBuilder();

    expect($builder->shouldRemapMappingsAfterOptimization(null, 0, 'a', 'b'))->toBeFalse()
        ->and($builder->shouldRemapMappingsAfterOptimization(
            'output.css.map',
            10,
            'a',
            'b',
        ), )->toBeTrue();

    $mappings = [];
    $builder->appendMapping(
        $mappings,
        1,
        0,
        null,
    );

    $invalidMappings = [];
    $builder->appendMapping(
        $invalidMappings,
        1,
        0,
        new SourcePosition(0, 2),
    );

    // Deletes a character from the middle of the text.
    $deletionMap = $builder->buildOldToNewOffsetMap('abc', 'ac');

    // Falls back to advancing both cursors on a full mismatch.
    $fallbackMap = $builder->buildOldToNewOffsetMap('ax', 'bx');

    $result = $builder->remapMappingsAfterOptimization(
        [
            new SourceMapMapping(new SourceMapPosition(1, 0), new SourceMapPosition(1, 0)),
            new SourceMapMapping(new SourceMapPosition(2, 1), new SourceMapPosition(1, 0)),
        ],
        "abc\nx\ny",
        "abc\nx!\ny",
    );

    expect($mappings)->toBe([])
        ->and($invalidMappings)->toBe([])
        ->and($deletionMap[1])->toBe(1)
        ->and($deletionMap[2])->toBe(1)
        ->and($fallbackMap[0])->toBe(0)
        ->and($result[0]->generated->line)->toBe(1)
        ->and($result[0]->generated->column)->toBe(0)
        ->and($result[1]->generated->line)->toBe(2)
        ->and($result[1]->generated->column)->toBe(2);

    $runtime = RuntimeFactory::createRuntime();
    $render  = $runtime->render();

    expect($render->indentLines('', '  '))->toBe('')
        ->and($render->indentLines('a', ''))->toBe('a')
        ->and($render->outputSeparator())->toBe("\n");
});

it('shifts generated positions by a prefix and skips empty inputs', function () {
    $builder = new SourceMapBuilder();

    $mapping = new SourceMapMapping(new SourceMapPosition(1, 4), new SourceMapPosition(2, 0));

    // Empty mappings and empty prefix are both no-ops.
    expect($builder->shiftMappingsByPrefix([], 'prefix'))->toBe([])
        ->and($builder->shiftMappingsByPrefix([$mapping], ''))->toBe([$mapping]);

    // A single-line prefix shifts the column of first-line mappings.
    $inlineShift = $builder->shiftMappingsByPrefix([$mapping], '@import "a.css";');

    expect($inlineShift[0]->generated->line)->toBe(1)
        ->and($inlineShift[0]->generated->column)->toBe(20);

    // A prefix with a newline shifts the line and leaves later-line columns untouched.
    $laterLine = new SourceMapMapping(new SourceMapPosition(2, 3), new SourceMapPosition(3, 0));

    $lineShift = $builder->shiftMappingsByPrefix(
        [$mapping, $laterLine],
        '@charset "UTF-8";' . "\n",
    );

    expect($lineShift[0]->generated->line)->toBe(2)
        ->and($lineShift[0]->generated->column)->toBe(4)
        ->and($lineShift[1]->generated->line)->toBe(3)
        ->and($lineShift[1]->generated->column)->toBe(3);
});

it('clamps raw mapping source positions to their minimum bounds', function () {
    $builder   = new SourceMapBuilder();
    $mappings = [];

    // sourceLine below 1 and sourceColumn 0 clamp to (1, 0); the -1 offset applies otherwise.
    $builder->appendRawMapping(
        $mappings,
        3,
        7,
        new SourcePosition(0, 0),
    );
    $builder->appendRawMapping(
        $mappings,
        4,
        8,
        new SourcePosition(5, 6),
    );

    expect($mappings[0]->generated->line)->toBe(3)
        ->and($mappings[0]->generated->column)->toBe(7)
        ->and($mappings[0]->original->line)->toBe(1)
        ->and($mappings[0]->original->column)->toBe(0)
        ->and($mappings[1]->original->line)->toBe(5)
        ->and($mappings[1]->original->column)->toBe(5);
});

it('maps trailing deletions when the optimized text is shorter', function () {
    $builder = new SourceMapBuilder();

    // "bc" is deleted from the end, exercising the tail-fill loop.
    $map = $builder->buildOldToNewOffsetMap('abc', 'a');

    expect($map[0])->toBe(0)
        ->and($map[1])->toBe(1)
        ->and($map[2])->toBe(1)
        ->and($map[3])->toBe(1);
});

it('skips remapping when the optimization gate declines large inputs', function () {
    $compilerContext = new CompilerContext();

    $runtime = RuntimeFactory::createRuntime(
        options: new CompilerOptions(sourceMapFile: 'output.css.map'),
        context: $compilerContext,
    );

    $render  = $runtime->render();
    $mapping = new SourceMapMapping(new SourceMapPosition(1, 0), new SourceMapPosition(1, 0));

    // Over 20000 mappings with a large length delta trips the performance gate to false.
    $compilerContext->session()->sourceMapState->mappings = array_fill(
        0,
        20001,
        $mapping,
    );

    $render->remapMappingsAfterOptimization(str_repeat('a', 150001), str_repeat('b', 140001));

    expect($compilerContext->session()->sourceMapState->mappings)->toHaveCount(20001)
        ->and($compilerContext->session()->sourceMapState->mappings[0])->toBe($mapping);
});
