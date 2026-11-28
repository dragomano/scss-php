<?php

declare(strict_types=1);

namespace Tests\Architecture;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Support\ParserBoundaryInspector;
use Tests\Support\ParserManifest;

use function describe;
use function dirname;
use function expect;
use function file_get_contents;
use function in_array;
use function it;

describe('Compiler service dependencies', function () {
    it(
        'keeps execution services independent of the composition root and broad context',
        function () {
            $forbidden = [
                'Bugo\\SCSS\\CompilerContext',
                'Bugo\\SCSS\\CompilerRuntime',
                'Bugo\\SCSS\\CompilerRuntimeFactory',
            ];
            $violations = [];

            foreach ([
                'Services',
                'Handlers',
                'Builtins',
                'Selector',
                'SourceMap',
            ] as $directory) {
                $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
                    dirname(__DIR__, 2) . '/src/' . $directory,
                    FilesystemIterator::SKIP_DOTS,
                ));

                foreach ($files as $file) {
                    if ($file->getExtension() !== 'php') {
                        continue;
                    }

                    foreach (ParserBoundaryInspector::dependencies(
                        file_get_contents($file->getPathname()),
                        ParserManifest::classMap(),
                    ) as $dependency) {
                        if (in_array(
                            $dependency,
                            $forbidden,
                            true,
                        )) {
                            $violations[] = $file->getPathname() . ': ' . $dependency;
                        }
                    }
                }
            }

            expect($violations)->toBe([]);
        },
    );

    it('resolves composition roots behind namespace and docblock aliases', function () {
        $source = <<<'PHP'
        <?php
        namespace Bugo\SCSS\Services;
        use Bugo\SCSS as Compilation;
        /** @return Compilation\CompilerRuntime */
        class Fixture {
            public function context(Compilation\CompilerContext $context): void {
                Compilation\CompilerRuntimeFactory::unused();
            }
        }
        PHP;

        expect(
            ParserBoundaryInspector::dependencies($source, ParserManifest::classMap()),
        )->toContain(
            'Bugo\\SCSS\\CompilerRuntime',
            'Bugo\\SCSS\\CompilerContext',
            'Bugo\\SCSS\\CompilerRuntimeFactory',
        );
    });
});
