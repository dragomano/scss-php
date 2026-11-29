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

describe('Rule execution state isolation', function () {
    it('runs selector metadata contracts without AST or Composer', function () {
        $process = new Process([
            PHP_BINARY,
            '-d', 'auto_prepend_file=',
            '-d', 'auto_append_file=',
            'tests/Support/RuleExecutionStateSmoke.php',
        ], dirname(__DIR__, 2));

        $process->mustRun();

        expect(json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR))->toBe([
            'checks' => 27,
            'files'  => ['Runtime/AtRuleContextEntry.php', 'Runtime/RuleExecutionState.php'],
        ]);
    });
});
