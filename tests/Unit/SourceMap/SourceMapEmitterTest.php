<?php

declare(strict_types=1);

use Bugo\SCSS\SourceMap\SourceMapEmitter;
use Bugo\SCSS\SourceMap\SourceMapGenerator;
use Bugo\SCSS\SourceMap\SourceMapMapping;
use Bugo\SCSS\SourceMap\SourceMapPosition;

describe('SourceMapEmitter', function () {
    it('emits ready coordinates with the supplied paths and source content', function () {
        $emitter  = new SourceMapEmitter(
            new SourceMapGenerator(),
            true,
            'dist/output.css',
        );
        $mappings = [
            new SourceMapMapping(new SourceMapPosition(1, 0), new SourceMapPosition(2, 2)),
        ];

        $map = $emitter->emit(
            '.a',
            '.a {}',
            $mappings,
            'source/input.scss',
        );

        $withTrailingNewline = $emitter->emit(
            ".a\n",
            '.a {}',
            $mappings,
            'source/input.scss',
        );

        expect(json_decode($map, true, flags: JSON_THROW_ON_ERROR))->toBe([
            'version'        => 3,
            'sourceRoot'     => '',
            'sources'        => ['source/input.scss'],
            'names'          => [],
            'mappings'       => 'AACE',
            'file'           => 'dist/output.css',
            'sourcesContent' => ['.a {}'],
        ])->and($withTrailingNewline)->toBe($map);
    });

    it(
        'preserves output line encoding for :description',
        function (string $compiled, string $encoded) {
            $emitter = new SourceMapEmitter(
                new SourceMapGenerator(),
                false,
                'output.css',
            );
            $map     = json_decode(
                $emitter->emit(
                    $compiled,
                    'omitted',
                    [],
                    'input.scss',
                ),
                true,
                flags: JSON_THROW_ON_ERROR,
            );

            expect($map['mappings'])->toBe($encoded)
                ->and($map)->not->toHaveKey('sourcesContent');
        },
    )->with([
        'empty output'                => ['', ''],
        'one line'                    => ['a', ''],
        'one line with terminator'    => ["a\n", ''],
        'two lines'                   => ["a\nb", ''],
        'two lines with terminator'   => ["a\nb\n", ''],
        'three lines'                 => ["a\nb\nc", ';'],
        'three lines with terminator' => ["a\nb\nc\n", ';'],
        'blank trailing lines'        => ["a\n\n\n", ';'],
    ]);

    it('uses each calls mappings and source without changing the callers array', function () {
        $emitter  = new SourceMapEmitter(
            new SourceMapGenerator(),
            true,
            'output.css',
        );
        $later    = new SourceMapMapping(new SourceMapPosition(2, 0), new SourceMapPosition(
            2,
            0,
        ));
        $earlier  = new SourceMapMapping(new SourceMapPosition(1, 0), new SourceMapPosition(
            1,
            0,
        ));
        $mappings = [$later, $earlier];

        $outer = $emitter->emit(
            "a\nb",
            'outer source',
            $mappings,
            'outer.scss',
        );
        $inner = json_decode(
            $emitter->emit(
                '',
                'inner source',
                [],
                'inner.scss',
            ),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        expect($inner['sources'])->toBe(['inner.scss'])
            ->and($inner['sourcesContent'])->toBe(['inner source'])
            ->and($inner['mappings'])->toBe('')
            ->and($mappings)->toBe([$later, $earlier])
            ->and($emitter->emit("a\nb", 'outer source', $mappings, 'outer.scss'))->toBe(
                $outer,
            );
    });

    it(
        'keeps the generators encoding failure behavior and can emit the next source',
        function () {
            $emitter = new SourceMapEmitter(
                new SourceMapGenerator(),
                true,
                'output.css',
            );

            expect($emitter->emit('', "\xFF", [], 'broken.scss'))->toBe('');

            $map = json_decode(
                $emitter->emit(
                    '',
                    'valid source',
                    [],
                    'valid.scss',
                ),
                true,
                flags: JSON_THROW_ON_ERROR,
            );

            expect($map['sources'])->toBe(['valid.scss'])
                ->and($map['sourcesContent'])->toBe(['valid source']);
        },
    );
});
