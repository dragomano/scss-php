<?php

declare(strict_types=1);

use Bugo\SCSS\Exceptions\ModuleResolutionException;
use Bugo\SCSS\LoadedFile;
use Bugo\SCSS\LoaderInterface;
use Bugo\SCSS\Nodes\RootNode;
use Bugo\SCSS\Services\ModulePathResolver;
use Bugo\SCSS\States\ModuleState;
use Tests\Support\MemoryLoader;

describe('Module path resolution', function () {
    it('loads the file and resolves its canonical path through the loader', function () {
        $loader = mock(LoaderInterface::class);
        $file   = new LoadedFile('/_theme.scss', '$tone: red;');

        $loader->shouldReceive('load')->twice()->with('theme', false)->andReturn($file);

        $paths = new ModulePathResolver($loader, static fn(string $path): ?LoadedFile => null);

        expect($paths->load('theme'))->toBe($file)
            ->and($paths->resolve('theme'))->toBe('/_theme.scss');
    });

    it('reads prefetch by parent and URL from the active state on every call', function () {
        $loader = mock(LoaderInterface::class);
        $loader->shouldNotReceive('load');

        $outer = new ModuleState();
        $inner = new ModuleState();

        $outer->prefetchModule(
            'a',
            'theme',
            '/a/_theme.scss',
            'outer a',
            new RootNode(),
        );
        $outer->prefetchModule(
            'b',
            'theme',
            '/b/_theme.scss',
            'outer b',
            new RootNode(),
        );
        $inner->prefetchModule(
            'a',
            'theme',
            '/inner/_theme.scss',
            'inner a',
            new RootNode(),
        );

        $outer->currentModuleId = 'a';
        $inner->currentModuleId = 'a';

        $active = $outer;
        $paths  = new ModulePathResolver($loader, static function (string $path) use (
            &$active
        ): ?LoadedFile {
            return $active->prefetchedFile($path);
        });

        expect($paths->resolve('theme'))->toBe('/a/_theme.scss');
        $outer->currentModuleId = 'b';
        expect($paths->load('theme')->content)->toBe('outer b');
        $active = $inner;
        expect($paths->load('theme')->content)->toBe('inner a');
        $active = $outer;
        expect($paths->resolve('theme'))->toBe('/b/_theme.scss');
    });

    it('returns null for a missing path while required loading reports the error', function () {
        $paths = new ModulePathResolver(new MemoryLoader(
            [
            ],
        ), static fn(string $path): ?LoadedFile => null);

        expect($paths->resolve('missing'))->toBeNull()
            ->and(fn() => $paths->load('missing'))->toThrow(ModuleResolutionException::class);
    });

    it(
        'preserves optional lookup fallback without swallowing required loading failures',
        function (bool $fromPrefetch) {
            $loader = mock(LoaderInterface::class);
            $error  = new LogicException('Resolution failed.');

            if ($fromPrefetch) {
                $loader->shouldNotReceive('load');

                $prefetch = static function (string $path) use ($error): ?LoadedFile {
                    throw $error;
                };
            } else {
                $loader->shouldReceive('load')->twice()->with('theme', false)->andThrow($error);

                $prefetch = static fn(string $path): ?LoadedFile => null;
            }

            $paths = new ModulePathResolver($loader, $prefetch);

            expect($paths->resolve('theme'))->toBeNull()
                ->and(fn() => $paths->load('theme'))->toThrow($error);
        },
    )->with([false, true]);
});
