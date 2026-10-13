<?php

declare(strict_types=1);

namespace Tests\Architecture;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

use function describe;
use function dirname;
use function expect;
use function file_get_contents;
use function in_array;
use function is_array;
use function it;
use function ltrim;
use function str_contains;
use function token_get_all;

use const T_DOC_COMMENT;
use const T_NAME_FULLY_QUALIFIED;
use const T_NAME_QUALIFIED;

describe('Compiler service dependencies', function () {
    it('keeps execution services independent of the composition root and broad context', function () {
        $forbidden = [
            'Bugo\\SCSS\\CompilerContext',
            'Bugo\\SCSS\\CompilerRuntime',
            'Bugo\\SCSS\\CompilerRuntimeFactory',
        ];
        $violations = [];

        foreach (['Services', 'Handlers', 'Builtins', 'Selector', 'SourceMap'] as $directory) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
                dirname(__DIR__, 2) . '/src/' . $directory,
                FilesystemIterator::SKIP_DOTS,
            ));

            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                foreach (token_get_all(file_get_contents($file->getPathname())) as $token) {
                    if (! is_array($token)) {
                        continue;
                    }

                    foreach ($forbidden as $dependency) {
                        if (
                            (in_array($token[0], [T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED], true)
                                && ltrim($token[1], '\\') === $dependency)
                            || ($token[0] === T_DOC_COMMENT && str_contains($token[1], $dependency))
                        ) {
                            $violations[] = $file->getPathname() . ':' . $token[2] . ' ' . $dependency;
                        }
                    }
                }
            }
        }

        expect($violations)->toBe([]);
    });
});
