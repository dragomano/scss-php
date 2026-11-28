<?php

declare(strict_types=1);

namespace Tests\Architecture;

use Symfony\Component\Process\Process;
use Tests\Support\ParserManifest;

use function describe;
use function dirname;
use function expect;
use function is_file;
use function it;
use function json_decode;
use function realpath;

use const JSON_THROW_ON_ERROR;
use const PHP_BINARY;

describe('Parser package integration', function () {
    it('loads every parser type from the local package through Composer', function () {
        $root   = dirname(__DIR__, 2);
        $loader = require $root . '/vendor/autoload.php';

        foreach (ParserManifest::classMap() as $class => $file) {
            $resolved = $loader->findFile($class);
            $expected = realpath($root . '/packages/bugo/scss-parser/src/' . $file);

            expect($expected)->toBeString()
                ->and(realpath($resolved ?: ''))->toBe($expected)
                ->and(is_file($root . '/src/' . $file))->toBeFalse();
        }
    });

    it(
        'lets a Composer consumer substitute both contracts without the concrete parser',
        function () {
            $process = new Process([
                PHP_BINARY,
                '-d', 'auto_prepend_file=',
                '-d', 'auto_append_file=',
                'tests/Support/ParserContractConsumer.php',
            ], dirname(__DIR__, 2));
            $process->mustRun();

            expect(json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR))->toBe([
                'sharedAst'            => true,
                'expressionContract'   => true,
                'plainCss'             => true,
                'sassContract'         => true,
                'syntaxBridge'         => true,
                'recovery'             => true,
                'concreteParserLoaded' => false,
            ]);
        },
    );

    it(
        'keeps removed compiler protocols and former runtime reference locations absent',
        function () {
            $root = dirname(__DIR__, 2) . '/src/';

            foreach ([
                'Syntax.php', 'Services/ParsedStylesheet.php',
                'Normalizers/SourceNormalizer.php', 'Normalizers/NoOpNormalizer.php',
                'Normalizers/NormalizerPipeline.php', 'Normalizers/SassNormalizer.php',
                'ParserInterface.php', 'Visitor.php', 'Nodes/Visitable.php',
                'Nodes/FunctionReference.php', 'Nodes/MixinReference.php', 'Nodes/ModuleReference.php', 'Nodes/FunctionInvocation.php',
                'Utils/NameHelper.php', 'Utils/StringHelper.php', 'Utils/StringEscapeDecoder.php',
                'Exceptions/UnexpectedTokenException.php', 'Exceptions/DirectiveOrderException.php',
            ] as $file) {
                expect(is_file($root . $file))->toBeFalse();
            }
        },
    );
});
