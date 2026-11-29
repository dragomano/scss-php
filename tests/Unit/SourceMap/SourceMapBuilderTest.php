<?php

declare(strict_types=1);

use Bugo\SCSS\Nodes\SourcePosition;
use Bugo\SCSS\SourceMap\SourceMapBuilder;

describe('SourceMapBuilder positions', function () {
    it(
        'records explicit source coordinates and converts columns to zero based positions',
        function () {
            $mappings = [];

            $builder = new SourceMapBuilder();
            $builder->appendMapping(
                $mappings,
                4,
                5,
                new SourcePosition(7, 3),
            );
            $builder->appendMapping(
                $mappings,
                6,
                2,
                new SourcePosition(8, 0),
            );

            expect($mappings)->toHaveCount(2)
                ->and($mappings[0]->generated->line)->toBe(4)
                ->and($mappings[0]->generated->column)->toBe(5)
                ->and($mappings[0]->original->line)->toBe(7)
                ->and($mappings[0]->original->column)->toBe(2)
                ->and($mappings[1]->original->column)->toBe(0);
        },
    );

    it('skips missing or disabled source coordinates', function (?SourcePosition $source) {
        $mappings = [];

        (new SourceMapBuilder())->appendMapping(
            $mappings,
            1,
            0,
            $source,
        );

        expect($mappings)->toBe([]);
    })->with([
        'missing position' => [null],
        'tracking off'     => [fn() => new SourcePosition(0, 0)],
        'invalid line'     => [fn() => new SourcePosition(-1, 2)],
    ]);
});
