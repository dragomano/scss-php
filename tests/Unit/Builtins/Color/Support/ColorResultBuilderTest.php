<?php

declare(strict_types=1);

use Bugo\Iris\Converters\ModelConverter;
use Bugo\Iris\Converters\SpaceConverter;
use Bugo\Iris\LiteralParser;
use Bugo\Iris\Serializers\LiteralSerializer;
use Bugo\SCSS\Builtins\Color\ColorAstParser;
use Bugo\SCSS\Builtins\Color\Conversion\ColorNodeConverter;
use Bugo\SCSS\Builtins\Color\Conversion\CssColorFunctionConverter;
use Bugo\SCSS\Builtins\Color\Support\ColorArgumentParser;
use Bugo\SCSS\Builtins\Color\Support\ColorFunctionArgumentList;
use Bugo\SCSS\Builtins\Color\Support\ColorModuleContext;
use Bugo\SCSS\Builtins\Color\Support\ColorResultBuilder;
use Bugo\SCSS\Runtime\ColorFunctionValue;
use Bugo\SCSS\Values\SassColor;
use Bugo\SCSS\Values\ValueFactory;

use const NAN as FLOAT_NAN;

describe('ColorResultBuilder', function () {
    beforeEach(function () {
        $context = new ColorModuleContext(
            errorCtx: static fn(string $name): string => $name,
            isGlobalBuiltinCall: static fn(): bool => false,
            warn: static function (): void {},
        );

        $spaceConverter = new SpaceConverter();
        $arguments      = new ColorFunctionArgumentList();
        $argumentParser = new ColorArgumentParser($spaceConverter, $context);
        $converter      = new ColorNodeConverter(
            argumentParser: $argumentParser,
            arguments: $arguments,
            colorAstParser: new ColorAstParser(),
            context: $context,
            cssColorFunctionConverter: new CssColorFunctionConverter($spaceConverter, arguments: $arguments),
            literalParser: new LiteralParser(),
            literalSerializer: new LiteralSerializer(),
            modelConverter: new ModelConverter(),
            spaceConverter: $spaceConverter,
        );

        $this->builder = new ColorResultBuilder($spaceConverter, $converter);
    });

    it('keeps native result fields before output rounding or collapsing', function (string $space, array $channels, ?float $alpha) {
        $result = $this->builder->build($space, $channels, $alpha);
        $value  = (new ValueFactory())->fromAst($result);

        expect($result)->toBeInstanceOf(ColorFunctionValue::class)
            ->and($result->originColorSpace)->toBe($space)
            ->and($result->originChannels)->toBe($channels)
            ->and($result->originAlpha)->toBe($alpha)
            ->and($value)->toBeInstanceOf(SassColor::class);
        /** @var SassColor $value */
        expect($value->space)->toBe($space)
            ->and($value->channels)->toBe($channels)
            ->and($value->alpha)->toBe($alpha);
    })->with([
        ['rgb', [1e-13, 2.1234567890123, 3.0], 0.9999995],
        ['rgb', [255.0, 0.0, 0.0], 0.9999995],
        ['rgb', [300.5, -20.25, 30.75], null],
        ['hsl', [1e-13, 50.0, 40.0], 0.9999995],
        ['hsl', [null, 50.0, 40.0], null],
        ['hwb', [210.0, 20.0, 40.0], 0.9999995],
        ['hwb', [210.0, -20.0, 40.0], 1.0],
        ['hwb', [null, null, 40.0], null],
        ['hwb', [0.0, 20.0, 20.0], 1.0],
        ['lab', [null, 10.0, 20.0], null],
        ['lch', [200.0, 10.0, 20.0], null],
        ['oklab', [2.0, 0.1, 0.2], null],
        ['oklch', [null, null, 20.0], null],
        ['display-p3', [0.1234567890123, null, 1.2], 0.9999995],
    ]);

    it('preserves legacy rgb NaN channels in the modified value', function () {
        $result = $this->builder->build('rgb', [10.5, FLOAT_NAN, 30.75], 0.7);
        $value  = (new ValueFactory())->fromAst($result);

        expect($result->originChannels[1])->toBeNan()
            ->and($value)->toBeInstanceOf(SassColor::class);
        /** @var SassColor $value */
        expect($value->channels[1])->toBeNan()
            ->and($value->channels[0])->toBe(10.5)
            ->and($value->channels[2])->toBe(30.75);
    });

    it('normalizes modified hue saturation and hwb proportions before storing result fields', function (string $space, array $input, array $expected) {
        $result = $this->builder->build($space, $input, 0.7);

        expect($result->originChannels)->toBe($expected)
            ->and($result->originAlpha)->toBe(0.7);
    })->with([
        ['hsl', [730.0, -20.0, 40.0], [190.0, 20.0, 40.0]],
        ['hsl', [null, -20.0, 40.0], [null, 20.0, 40.0]],
        ['hwb', [-150.0, 150.0, 50.0], [210.0, 75.0, 25.0]],
        ['hwb', [210.0, 150.0, null], [210.0, 100.0, null]],
        ['lch', [40.0, 10.0, 730.0], [40.0, 10.0, 10.0]],
        ['oklch', [0.4, 0.1, null], [0.4, 0.1, null]],
    ]);

    it('carries precise sRGB provenance when only result alpha changes', function () {
        $srgb   = [0.2, 0.4, 0.6];
        $result = $this->builder->build('hsl', [210.0, 50.0, 40.0], 0.0, $srgb);

        expect($result->originSrgbChannels)->toBe($srgb)
            ->and($result->originChannels)->toBe([210.0, 50.0, 40.0])
            ->and($result->originAlpha)->toBe(0.0);
    });

    it('keeps existing opaque presentation separate from legacy mix alpha output', function () {
        $modified = $this->builder->buildLegacyRgb([255.0, 0.0, 0.0], 0.9999995);
        $mixed    = $this->builder->buildLegacyRgb([255.0, 0.0, 0.0], 0.9999995, legacyMix: true);

        expect($modified->originAlpha)->toBe(0.9999995)
            ->and($mixed->originAlpha)->toBe(0.9999995)
            ->and($modified->name)->toBe('rgb')
            ->and($mixed->name)->toBe('rgba');
    });
});
