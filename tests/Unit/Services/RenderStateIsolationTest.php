<?php

declare(strict_types=1);

use Bugo\SCSS\CompilerOptions;
use Bugo\SCSS\Nodes\CommentNode;
use Bugo\SCSS\Nodes\SourcePosition;
use Bugo\SCSS\Output\CustomOutputProfile;
use Bugo\SCSS\Output\OutputOptimizer;
use Bugo\SCSS\Output\OutputProfiles;
use Bugo\SCSS\Output\OutputRenderer;
use Bugo\SCSS\Services\Render;
use Bugo\SCSS\SourceMap\SourceMapEmitter;
use Bugo\SCSS\SourceMap\SourceMapGenerator;
use Bugo\SCSS\SourceMap\SourceMapOrigin;
use Bugo\SCSS\States\OutputState;
use Bugo\SCSS\States\SourceMapState;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;

describe('Render state isolation', function () {
    beforeEach(function () {
        $this->output     = new OutputState();
        $this->mappings   = new SourceMapState();
        $this->sourceFile = 'outer.scss';
        $this->renderer   = new OutputRenderer(
            indentCache: [0 => '', 1 => '--'],
            separator: '',
        );

        $this->render = new Render(
            new CompilerOptions(
                style: Style::COMPRESSED,
                profiles: new OutputProfiles(compressed: new CustomOutputProfile()),
                outputFile: 'render.css',
                includeSources: true,
            ),
            $this->renderer,
            new OutputOptimizer(),
            fn(): OutputState => $this->output,
            fn(): SourceMapState => $this->mappings,
        );

        $this->sourceMaps = new SourceMapEmitter(
            new SourceMapGenerator(),
            true,
            'render.css',
        );
    });

    it('renders through explicit collaborators without a compiler context', function () {
        expect($this->render->formatValue(new SassNumber(4, 'px')))->toBe('4px')
            ->and($this->render->indentPrefix(1))->toBe('--')
            ->and($this->render->indentPrefix(2))->toBe('    ')
            ->and($this->renderer->indentCache[2])->toBe('    ')
            ->and($this->render->outputSeparator())->toBe('')
            ->and($this->render->optimizeBody(".a {\n  width: 4px;\n}"))->toBe('.a{width:4px}')
            ->and($this->render->prependCharset('.a{content:"панда"}'))->toBe(
                "@charset \"UTF-8\";\n.a{content:\"панда\"}",
            );
    });

    it('formats Sass null as empty text for values and loop boundaries', function () {
        $null = SassNull::instance();

        expect($this->render->formatValue($null))->toBe('')
            ->and($this->render->formatLoopBoundary($null))->toBe('');
    });

    it('writes imports to the active output state and restores the outer state', function () {
        $outer = $this->output;

        $this->render->outputState()->cssImports[] = '@import "outer.css";';
        $this->output = new OutputState();

        $inner = $this->output;

        $this->render->outputState()->cssImports[] = '@import "inner.css";';

        expect($inner->cssImports)->toBe(['@import "inner.css";'])
            ->and($outer->cssImports)->toBe(['@import "outer.css";']);

        $this->output = $outer;
        $this->render->outputState()->nestedPropertyName = 'font';

        expect($this->render->outputState())->toBe($outer)
            ->and($outer->nestedPropertyName)->toBe('font')
            ->and($inner->nestedPropertyName)->toBeNull();
    });

    it(
        'keeps pending and deferred mappings in their active run and restores its source',
        function () {
            $this->mappings->startCollection();

            $outer = $this->mappings;
            $owner = new CommentNode(
                '/* outer */',
                line: 7,
                column: 2,
            );

            $this->render->addPendingValueMapping(
                3,
                new SourceMapOrigin(new SourcePosition(8, 5)),
                $owner,
            );

            $outerPosition = $this->render->savePosition();

            $this->mappings = new SourceMapState();

            $inner = $this->mappings;

            $this->sourceFile = 'inner.scss';

            expect($this->render->collectSourceMappings())->toBeFalse();

            $inner->startCollection();

            $output = '';

            $this->render->appendChunk(
                $output,
                'inner',
                new CommentNode(
                    'inner',
                    line: 2,
                    column: 3,
                ),
            );

            $innerMap = json_decode(
                $this->sourceMaps->emit(
                    $output,
                    'inner source',
                    $inner->mappings,
                    $this->sourceFile,
                ),
                true,
                flags: JSON_THROW_ON_ERROR,
            );

            expect($innerMap['sources'])->toBe(['inner.scss'])
                ->and($innerMap['sourcesContent'])->toBe(['inner source'])
                ->and($innerMap['file'])->toBe('render.css')
                ->and($inner->mappings)->toHaveCount(1)
                ->and($inner->pendingValueMappings)->toBe([])
                ->and($outer->mappings)->toBe([])
                ->and($outer->pendingValueMappings)->toHaveCount(1)
                ->and($outer->generatedColumn)->toBe(0);

            $this->mappings   = $outer;
            $this->sourceFile = 'outer.scss';

            $output = '';

            $this->render->appendChunk(
                $output,
                '  outer',
                $owner,
            );

            $deferred = $this->render->createDeferredChunk($output, $outerPosition);

            $this->render->restorePosition($outerPosition);

            $output = '';

            $this->render->appendChunk($output, "prefix\n");
            $this->render->appendDeferredChunk($output, $deferred);

            $map = json_decode(
                $this->sourceMaps->emit(
                    $output,
                    'outer source',
                    $outer->mappings,
                    $this->sourceFile,
                ),
                true,
                flags: JSON_THROW_ON_ERROR,
            );

            expect($map['sources'])->toBe(['outer.scss'])
                ->and($map['sourcesContent'])->toBe(['outer source'])
                ->and($outer->pendingValueMappings)->toBe([])
                ->and($outer->mappings)->toHaveCount(2)
                ->and($outer->mappings[0]->generated->line)->toBe(2)
                ->and($outer->mappings[0]->generated->column)->toBe(2)
                ->and($outer->mappings[1]->original->line)->toBe(8)
                ->and($outer->mappings[1]->original->column)->toBe(4)
                ->and($outer->generatedColumn)->toBe(7)
                ->and($inner->generatedColumn)->toBe(5)
                ->and($inner->mappings)->toHaveCount(1);
        },
    );
});
