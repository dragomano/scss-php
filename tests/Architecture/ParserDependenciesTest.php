<?php

declare(strict_types=1);

namespace Tests\Architecture;

use Bugo\SCSS\Nodes\ColorNode;
use Bugo\SCSS\Nodes\StringNode;
use Bugo\SCSS\Parser\Exceptions\DirectiveOrderException;
use Bugo\SCSS\Parser\Exceptions\UnexpectedTokenException;
use Symfony\Component\Process\Process;

use function describe;
use function dirname;
use function expect;
use function it;

use const PHP_BINARY;
use const PHP_EOL;

describe('Parser dependencies', function () {
    it('loads every syntax type and inspects all conditional branches without compiler services', function () {
        $code = <<<'PHP'
        spl_autoload_register(static function (string $class): void {
            if (
                !str_starts_with($class, 'Bugo\\SCSS\\Nodes\\')
                && !str_starts_with($class, 'Bugo\\SCSS\\Lexer\\')
                && !str_starts_with($class, 'Bugo\\SCSS\\Parser\\')
                && !in_array($class, [
                    'Bugo\\SCSS\\Parser',
                    'Bugo\\SCSS\\StylesheetParserInterface',
                    'Bugo\\SCSS\\ExpressionParserInterface',
                ], true)
            ) {
                throw new LogicException('Syntax must not load compiler types: ' . $class);
            }

            require 'src/' . str_replace('\\', '/', substr($class, strlen('Bugo\\SCSS\\'))) . '.php';
        });

        foreach (glob('src/Nodes/*.php') as $file) {
            foreach (token_get_all(file_get_contents($file)) as $token) {
                if (
                    is_array($token)
                    && in_array($token[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)
                ) {
                    $name = ltrim($token[1], '\\');

                    if (str_starts_with($name, 'Bugo\\SCSS\\') && !str_starts_with($name, 'Bugo\\SCSS\\Nodes')) {
                        throw new LogicException('Syntax dependency outside Nodes: ' . $name);
                    }
                }
            }

            $class = 'Bugo\\SCSS\\Nodes\\' . basename($file, '.php');

            if (!class_exists($class) && !interface_exists($class) && !trait_exists($class)) {
                throw new LogicException('Unable to load syntax type: ' . $class);
            }

            if (method_exists($class, 'accept')) {
                throw new LogicException('Compilation protocol remains in syntax: ' . $class);
            }
        }

        $ast = (new Bugo\SCSS\Parser())->parse(<<<'SCSS'
        @function choose($value: calc(1px + 2px)) {
          @if $value > 1px { @return (color: rgb(1, 2, 3)); }
          @else if $value == 1px { @return ($value, 2); }
          @else { @return null; }
        }
        @error "stop";
        SCSS);

        $function = $ast->children[0];
        $branch   = $function->body[0];
        $map      = $branch->body[0]->value;

        echo $function->arguments[0]->defaultValue::class . PHP_EOL;
        echo $map::class . ':' . $map->pairs[0]->value::class . PHP_EOL;
        echo $branch->elseIfBranches[0]->body[0]->value::class . PHP_EOL;
        echo $branch->elseBody[0]->value::class . PHP_EOL;
        echo $ast->children[1]::class . PHP_EOL;
        PHP;

        $process = new Process([PHP_BINARY, '-r', $code], dirname(__DIR__, 2));
        $process->mustRun();

        expect($process->getOutput())->toBe(
            'Bugo\\SCSS\\Nodes\\FunctionNode' . PHP_EOL
            . 'Bugo\\SCSS\\Nodes\\MapNode:Bugo\\SCSS\\Nodes\\FunctionNode' . PHP_EOL
            . 'Bugo\\SCSS\\Nodes\\ListNode' . PHP_EOL
            . 'Bugo\\SCSS\\Nodes\\NullNode' . PHP_EOL
            . 'Bugo\\SCSS\\Nodes\\ErrorNode' . PHP_EOL,
        );
    });

    it('parses syntax and reports errors without loading compiler implementations', function () {
        $code = <<<'PHP'
        spl_autoload_register(static function (string $class): void {
            if (
                str_starts_with($class, 'Bugo\\SCSS\\Builtins\\')
                || str_starts_with($class, 'Bugo\\SCSS\\Exceptions\\')
                || str_starts_with($class, 'Bugo\\SCSS\\Utils\\')
                || str_starts_with($class, 'Bugo\\SCSS\\Runtime\\')
            ) {
                throw new LogicException('Parser must not load compiler implementations: ' . $class);
            }

            $prefix = 'Bugo\\SCSS\\';

            if (str_starts_with($class, $prefix)) {
                require 'src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            }
        });

        $ast = (new Bugo\SCSS\Parser())->parse('.test { color: ReD; alpha: transparent; custom: currentColor; }');

        foreach ($ast->children[0]->children as $declaration) {
            echo $declaration->value::class . ':' . $declaration->value->value . PHP_EOL;
        }

        $ast = (new Bugo\SCSS\Parser())->parse('@media screen and (min-width: 1px) { .test { content: "\41 café"; width: custom(1px); } }');

        echo $ast->children[0]->prelude . PHP_EOL;
        echo $ast->children[0]->body[0]->children[0]->value->value . PHP_EOL;
        echo $ast->children[0]->body[0]->children[1]->value->name . PHP_EOL;

        $parser = new Bugo\SCSS\Parser();
        $source = ".a { width: 1px; }\n.b { width: 2px; }";
        $parser->parse($source, new Bugo\SCSS\Parser\ParseOptions(plainCss: true, trackSourceLocations: false));

        echo $parser->parse($source)->children[1]->line . PHP_EOL;

        $value = $parser->parseInlineExpression('173px');
        $value->value = 999;

        echo (new Bugo\SCSS\Parser())->parseInlineExpression('173px')->value . PHP_EOL;

        $call = $parser->parseInlineExpression('meta.call($fn, 2)');

        echo implode(',', array_keys(get_object_vars($call))) . PHP_EOL;

        $stream = new Bugo\SCSS\Lexer\TokenStream([
            new Bugo\SCSS\Lexer\Token(Bugo\SCSS\Lexer\TokenType::SEMICOLON, ';', 2, 8),
            new Bugo\SCSS\Lexer\Token(Bugo\SCSS\Lexer\TokenType::EOF, '', 2, 9),
        ]);

        try {
            $stream->expect(Bugo\SCSS\Lexer\TokenType::STRING);
        } catch (Bugo\SCSS\Parser\Exceptions\SyntaxException $error) {
            echo $error::class . ':' . $error->sourceLine . ':' . $error->sourceColumn . ':' . $error->getMessage() . PHP_EOL;
        }

        foreach ([
            ".rule { color: red; }\n  @use \"sass:math\";",
            ".rule { color: red; }\n  @forward \"other\";",
        ] as $source) {
            try {
                (new Bugo\SCSS\Parser())->parse($source);
            } catch (Bugo\SCSS\Parser\Exceptions\SyntaxException $error) {
                echo $error::class . ':' . $error->sourceLine . ':' . $error->sourceColumn . ':' . $error->getMessage() . PHP_EOL;
            }
        }
        PHP;

        $process = new Process([PHP_BINARY, '-r', $code], dirname(__DIR__, 2));
        $process->mustRun();

        expect($process->getOutput())->toBe(
            ColorNode::class . ':ReD' . PHP_EOL
            . ColorNode::class . ':transparent' . PHP_EOL
            . StringNode::class . ':currentColor' . PHP_EOL
            . 'screen and (min-width: 1px)' . PHP_EOL
            . 'Acafé' . PHP_EOL
            . 'custom' . PHP_EOL
            . '2' . PHP_EOL
            . '173' . PHP_EOL
            . 'name,arguments,line,modernSyntax,parenthesized,dynamicName' . PHP_EOL
            . UnexpectedTokenException::class . ':2:8:Expected STRING, got SEMICOLON at line 2' . PHP_EOL
            . DirectiveOrderException::class . ':2:3:@use rules must be written before any other rules.' . PHP_EOL
            . DirectiveOrderException::class . ':2:3:@forward rules must be written before any other rules.' . PHP_EOL,
        );
    });
});
