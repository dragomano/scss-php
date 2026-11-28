<?php

declare(strict_types=1);

namespace Tests\Architecture;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Process\Process;

use function describe;
use function dirname;
use function expect;
use function is_file;
use function it;
use function json_decode;
use function realpath;
use function str_replace;
use function strlen;
use function substr;

use const DIRECTORY_SEPARATOR;
use const JSON_THROW_ON_ERROR;
use const PHP_BINARY;

describe('Parser package integration', function () {
    it('loads every parser type from the installed Composer package', function () {
        $root   = dirname(__DIR__, 2);
        $loader = require $root . '/vendor/autoload.php';
        $package = $root . '/vendor/bugo/scss-parser';

        expect(realpath($package))->toBe(
            realpath(
                $root . '/vendor',
            ) . DIRECTORY_SEPARATOR . 'bugo' . DIRECTORY_SEPARATOR . 'scss-parser',
        );

        $source = $package . '/src/';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
            $source,
            FilesystemIterator::SKIP_DOTS,
        ));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $relative = substr($file->getPathname(), strlen($source));
            $class = 'Bugo\\SCSS\\' . str_replace(['/', '\\'], '\\', substr($relative, 0, -4));
            $resolved = $loader->findFile($class);

            expect(realpath($resolved ?: ''))->toBe(realpath($file->getPathname()))
                ->and(is_file($root . '/src/' . $relative))->toBeFalse();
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
