<?php

declare(strict_types=1);

namespace Bugo\SCSS\Parser;

use Bugo\SCSS\Lexer\Token;
use Bugo\SCSS\Lexer\TokenType;
use Bugo\SCSS\Nodes\SourcePosition;

use function count;
use function intdiv;
use function max;
use function min;
use function strlen;

final class SassSourcePositions
{
    /** @var list<array{offset: int, position: SourcePosition, length: int}> */
    private array $parts = [];

    /** @var list<array{offset: int, position: SourcePosition, length: int}> */
    private array $locations = [];

    private int $offset = 0;

    public function __construct(private SourcePosition $end = new SourcePosition(1, 1)) {}

    public function setEnd(int $line, int $column): void
    {
        $this->end = new SourcePosition($line, $column);
    }

    public function startLine(int $line, int $column, int $length): void
    {
        $this->parts = [[
            'offset'   => 0,
            'position' => new SourcePosition($line, $column),
            'length'   => $length,
        ]];
    }

    public function append(int $offset, int $line, int $column, int $length): void
    {
        $this->parts[] = [
            'offset'   => $offset,
            'position' => new SourcePosition($line, $column),
            'length'   => $length,
        ];
    }

    public function emit(string $text, int $prefixLength = 0, int $removedPrefix = 0): void
    {
        $outputLength = strlen($text);
        $first        = $this->parts[0];

        $this->locations[] = [
            'offset'   => $this->offset,
            'position' => $first['position'],
            'length'   => 0,
        ];

        foreach ($this->parts as $part) {
            $start       = max($part['offset'], $removedPrefix);
            $outputStart = $prefixLength + $start - $removedPrefix;

            $length = min(
                $outputLength - $outputStart,
                $part['offset'] + $part['length'] - $start,
            );

            if ($length <= 0) {
                continue;
            }

            $this->locations[] = [
                'offset'   => $this->offset + $outputStart,
                'position' => new SourcePosition(
                    $part['position']->line,
                    $part['position']->column + $start - $part['offset'],
                ),
                'length'   => $length,
            ];
        }

        // The tokenizer treats every separator between emitted lines as one LF.
        $this->offset += $outputLength + 1;
    }

    public function emitInsertedLine(string $text, int $line, int $column): void
    {
        $this->startLine($line, $column, 0);
        $this->emit($text);
    }

    public function emitClosingBrace(string $text): void
    {
        $this->emitInsertedLine($text, $this->end->line, $this->end->column);
    }

    public function positionAt(int $offset): SourcePosition
    {
        $low  = 0;
        $high = count($this->locations);

        while ($low + 1 < $high) {
            $middle = intdiv($low + $high, 2);

            if ($this->locations[$middle]['offset'] <= $offset) {
                $low = $middle;
            } else {
                $high = $middle;
            }
        }

        return $this->positionInPart($offset, $low);
    }

    /** @param array<int, Token> $tokens */
    public function remap(array &$tokens): void
    {
        $index = 0;

        foreach ($tokens as $key => $token) {
            if ($token->type === TokenType::EOF) {
                $tokens[$key] = $token->withSourcePosition($this->end);

                continue;
            }

            while (
                isset($this->locations[$index + 1])
                && $this->locations[$index + 1]['offset'] <= $token->start
            ) {
                $index++;
            }

            $tokens[$key] = $token->withSourcePosition(
                $this->positionInPart($token->start, $index),
            );
        }
    }

    private function positionInPart(int $offset, int $index): SourcePosition
    {
        $part     = $this->locations[$index];
        $position = $part['position'];

        return new SourcePosition(
            $position->line,
            $position->column + min($offset - $part['offset'], $part['length']),
        );
    }
}
