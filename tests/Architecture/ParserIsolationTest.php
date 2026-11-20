<?php

declare(strict_types=1);

namespace Tests\Architecture;

use Symfony\Component\Process\Process;

use function describe;
use function dirname;
use function expect;
use function it;
use function json_decode;

use const JSON_THROW_ON_ERROR;
use const PHP_BINARY;

describe('Parser package isolation', function () {
    it('loads the pinned manifest without Composer and runs all syntax contracts', function () {
        $process = new Process([
            PHP_BINARY,
            '-d', 'auto_prepend_file=',
            '-d', 'auto_append_file=',
            'tests/Support/ParserCoreSmoke.php',
        ], dirname(__DIR__, 2));
        $process->mustRun();

        expect(json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR))->toBe([
            'types'            => 82,
            'scss'             => true,
            'sass'             => true,
            'sassErrors'       => true,
            'normalizedSource' => true,
            'plainCss'         => true,
            'expressions'      => true,
            'optionsIsolation' => true,
            'astIsolation'     => true,
            'structure'        => true,
            'syntaxErrors'     => true,
            'vendorFiles'      => 0,
        ]);
    });

    it('lets a Composer consumer substitute both contracts without the concrete parser', function () {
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
    });
});
