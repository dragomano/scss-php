<?php

declare(strict_types=1);

namespace Tests\Architecture;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Support\ParserBoundaryInspector;
use Tests\Support\ParserManifest;

use function describe;
use function dirname;
use function expect;
use function file_get_contents;
use function is_file;
use function it;
use function sort;
use function str_replace;
use function strlen;

describe('Parser manifest', function () {
    it('pins every syntax file and remains transitively closed', function () {
        $root   = dirname(__DIR__, 2) . '/src/';
        $actual = ['Parser.php', 'StylesheetParserInterface.php', 'ExpressionParserInterface.php'];

        foreach (['Nodes', 'Lexer', 'Parser'] as $directory) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . $directory)) as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $actual[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root)));
                }
            }
        }

        sort($actual);
        $expected = ParserManifest::FILES;
        sort($expected);
        expect($actual)->toBe($expected);

        $violations = [];

        foreach (ParserManifest::classMap() as $class => $file) {
            foreach (ParserBoundaryInspector::violations(file_get_contents($root . $file), ParserManifest::classMap()) as $dependency) {
                $violations[] = $class . ' -> ' . $dependency;
            }
        }

        expect($violations)->toBe([]);
    });

    it('rejects hidden runtime dependencies', function (string $source) {
        expect(ParserBoundaryInspector::violations($source, ParserManifest::classMap()))->toContain('Bugo\\SCSS\\Runtime\\Scope');
    })->with([
        'aliased import and inheritance' => ['<?php namespace Bugo\\SCSS\\Nodes; use Bugo\\SCSS\\Runtime\\Scope as RuntimeScope; class Fixture extends RuntimeScope {}'],
        'namespace alias signature'      => ['<?php namespace Bugo\\SCSS\\Nodes; use Bugo\\SCSS\\Runtime as Execution; class Fixture { public function take(Execution\\Scope $scope): void {} }'],
        'group import'                   => ['<?php namespace Bugo\\SCSS\\Nodes; use Bugo\\SCSS\\Runtime\\{Scope as RuntimeScope}; class Fixture { public RuntimeScope $scope; }'],
        'fully qualified property'       => ['<?php namespace Bugo\\SCSS\\Nodes; class Fixture { public \\Bugo\\SCSS\\Runtime\\Scope $scope; }'],
        'fully qualified return'         => ['<?php namespace Bugo\\SCSS\\Nodes; class Fixture { public function take(): \\Bugo\\SCSS\\Runtime\\Scope {} }'],
        'dead branch construction'       => ['<?php namespace Bugo\\SCSS\\Nodes; class Fixture { public function take(): void { if (false) { new \\Bugo\\SCSS\\Runtime\\Scope(); } } }'],
        'static call'                    => ['<?php namespace Bugo\\SCSS\\Nodes; class Fixture { public function take(): void { \\Bugo\\SCSS\\Runtime\\Scope::unused(); } }'],
        'docblock alias'                 => ['<?php namespace Bugo\\SCSS\\Nodes; use Bugo\\SCSS\\Runtime as Execution; /** @return array<string, Execution\\Scope> */ class Fixture {}'],
        'docblock fully qualified type'  => ['<?php namespace Bugo\\SCSS\\Nodes; /** @param list<\\Bugo\\SCSS\\Runtime\\Scope> $scope */ class Fixture {}'],
        'dynamic class literal'          => ['<?php namespace Bugo\\SCSS\\Nodes; class Fixture { public function take(): void { $class = "Bugo\\\\SCSS\\\\Runtime\\\\Scope"; new $class(); } }'],
        'spaced docblock union'          => ['<?php namespace Bugo\\SCSS\\Nodes; /** @return RootNode | \\Bugo\\SCSS\\Runtime\\Scope */ class Fixture {}'],
    ]);

    it('rejects namespaced function calls and namespaces used as classes', function () {
        expect(ParserBoundaryInspector::violations('<?php namespace Bugo\\SCSS\\Nodes; class Fixture { public function run(): void { \\Bugo\\SCSS\\Services\\loader(); } }', ParserManifest::classMap()))
            ->toContain('Bugo\\SCSS\\Services\\loader');
        expect(ParserBoundaryInspector::violations('<?php namespace Bugo\\SCSS\\Nodes; use Bugo\\SCSS as Core; class Fixture { public function run(): void { new Core(); } }', ParserManifest::classMap()))
            ->toContain('Bugo\\SCSS');
    });

    it('resolves allowed aliases and docblock type definitions', function () {
        $source = <<<'PHP'
        <?php
        namespace Bugo\SCSS\Parser;
        use Bugo\SCSS\Nodes\{AstNode as Node, RootNode};
        /** @phpstan-type Items array<int, Node> */
        class Fixture {
            /** @return Items */
            public function nodes(): array { return []; }
            public function root(Node $node): RootNode { return new RootNode([$node]); }
        }
        PHP;

        expect(ParserBoundaryInspector::violations($source, ParserManifest::classMap()))->toBe([]);
    });

    it('keeps removed compiler protocols and former runtime reference locations absent', function () {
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
    });
});
