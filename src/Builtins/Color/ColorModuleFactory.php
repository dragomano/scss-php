<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins\Color;

use Bugo\SCSS\Builtins\Color\Conversion\AstColorReader;
use Bugo\SCSS\Builtins\Color\Conversion\ColorNodeConverter;
use Bugo\SCSS\Builtins\Color\Conversion\ColorSpaceConverter;
use Bugo\SCSS\Builtins\Color\Conversion\CssColorFunctionConverter;
use Bugo\SCSS\Builtins\Color\Conversion\DartColorMath;
use Bugo\SCSS\Builtins\Color\Operations\ColorChannelInspector;
use Bugo\SCSS\Builtins\Color\Operations\ColorConstructorEvaluator;
use Bugo\SCSS\Builtins\Color\Operations\ColorFunctionEvaluator;
use Bugo\SCSS\Builtins\Color\Support\ColorArgumentParser;
use Bugo\SCSS\Builtins\Color\Support\ColorChannelSchema;
use Bugo\SCSS\Builtins\Color\Support\ColorFunctionArgumentList;
use Bugo\SCSS\Builtins\Color\Support\ColorModuleContext;
use Bugo\SCSS\Builtins\Color\Support\ColorResultBuilder;
use Bugo\SCSS\Builtins\Color\Support\ColorValueFormatter;
use Bugo\SCSS\Values\ColorGamutMapper;
use Bugo\SCSS\Values\ColorInverter;
use Bugo\SCSS\Values\ColorMixer;
use Bugo\SCSS\Values\ColorModifier;
use Bugo\SCSS\Values\LegacyColorModifier;

final class ColorModuleFactory
{
    public function create(
        ColorModuleContext $context,
        ?ColorModuleComponents $components = null,
    ): ColorModuleServices {
        $components ??= ColorModuleComponents::defaults();

        $arguments      = new ColorFunctionArgumentList();
        $channelSchema  = new ColorChannelSchema();
        $argumentParser = new ColorArgumentParser($components->spaceConverter, $context);
        $formatter      = new ColorValueFormatter($components->spaceConverter);
        $dartMath       = new DartColorMath();

        $cssConverter = new CssColorFunctionConverter(
            $components->spaceConverter,
            $components->spaceRouter,
            $arguments,
        );

        $converter = new ColorNodeConverter(
            argumentParser: $argumentParser,
            arguments: $arguments,
            colorAstParser: new ColorAstParser(),
            context: $context,
            cssColorFunctionConverter: $cssConverter,
            literalParser: $components->literalParser,
            literalSerializer: $components->literalSerializer,
            modelConverter: $components->modelConverter,
            spaceConverter: $components->spaceConverter,
            dartMath: $dartMath,
        );

        $reader = new AstColorReader(
            $converter,
            $argumentParser,
            $arguments,
            $context,
        );

        $resultBuilder = new ColorResultBuilder(
            $components->spaceConverter,
            $converter,
            $dartMath,
        );

        $spaceConverter = new ColorSpaceConverter(
            $argumentParser,
            $arguments,
            $channelSchema,
            $context,
            $components->spaceConverter,
            $components->literalSerializer,
            $converter,
            $reader,
            $resultBuilder,
            new ColorGamutMapper($dartMath),
            dartMath: $dartMath,
        );

        $channelInspector = new ColorChannelInspector(
            $argumentParser,
            $context,
            $formatter,
            $converter,
        );

        $functions = new ColorFunctionEvaluator(
            $argumentParser,
            $context,
            $formatter,
            $converter,
            $reader,
            new LegacyColorModifier($dartMath),
            $resultBuilder,
            new ColorInverter($dartMath),
            new ColorMixer($dartMath),
            new ColorModifier($dartMath),
        );

        return new ColorModuleServices(
            spaceConverter: $spaceConverter,
            channelInspector: $channelInspector,
            functions: $functions,
            constructors: new ColorConstructorEvaluator(
                $argumentParser,
                $converter,
                $context,
            ),
        );
    }
}
