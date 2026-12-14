<?php

declare(strict_types=1);

namespace Bugo\SCSS\Services;

use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Output\ValueSerializerInterface;
use Bugo\SCSS\Runtime\Environment;
use Bugo\SCSS\Style;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Override;

use function get_object_vars;
use function is_int;

final readonly class DiagnosticDirectiveHandler implements DiagnosticDirectiveHandlerInterface
{
    public function __construct(
        private Style $style,
        private DiagnosticMessageEvaluator $messageEvaluator,
        private ValueSerializerInterface $serializer,
        private DiagnosticService $diagnostics,
    ) {}

    #[Override]
    public function handle(
        DiagnosticType $type,
        AstNode $message,
        Environment $env,
        ?AstNode $statement = null,
    ): void {
        if ($type === DiagnosticType::ERROR) {
            $this->handleError($message, $env, $statement);
        }

        [$text, $line, $column] = $this->buildPayload($type, $message, $env, $statement);

        $this->diagnostics->log($type, $text, $line, $column);
    }

    public function handleError(
        AstNode $message,
        Environment $env,
        ?AstNode $statement = null,
    ): never {
        [$text, $line, $column] = $this->buildPayload(
            DiagnosticType::ERROR,
            $message,
            $env,
            $statement,
        );

        $this->diagnostics->error($text, $line, $column);
    }

    /**
     * @return array{0: string, 1: int|null, 2: int|null}
     */
    private function buildPayload(
        DiagnosticType $type,
        AstNode $message,
        Environment $env,
        ?AstNode $statement,
    ): array {
        $compressColors = $type === DiagnosticType::DEBUG && $this->style === Style::COMPRESSED;
        $evaluated      = $this->messageEvaluator->evaluate($message, $env, $compressColors);
        $text           = $this->extractMessage($type, $evaluated);

        [$line, $column] = $this->extractLocation($statement);

        return [$text, $line, $column];
    }

    private function extractMessage(DiagnosticType $type, SassValue $evaluated): string
    {
        if ($evaluated instanceof SassNull) {
            return $type === DiagnosticType::WARNING ? '' : 'null';
        }

        return $evaluated instanceof SassString
            ? $evaluated->value
            : $this->serializer->serialize($evaluated, $this->style);
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    private function extractLocation(?AstNode $statement): array
    {
        if ($statement === null) {
            return [null, null];
        }

        $data = get_object_vars($statement);

        return [
            isset($data['line']) && is_int($data['line']) ? $data['line'] : null,
            isset($data['column']) && is_int($data['column']) ? $data['column'] : null,
        ];
    }
}
