<?php

declare(strict_types=1);

namespace Bugo\SCSS\Builtins;

use Bugo\SCSS\Exceptions\BuiltinArgumentException;
use Bugo\SCSS\Exceptions\DeferToCssFunctionException;
use Bugo\SCSS\Exceptions\IncompatibleUnitsException;
use Bugo\SCSS\Exceptions\InvalidArgumentTypeException;
use Bugo\SCSS\Exceptions\MissingFunctionArgumentsException;
use Bugo\SCSS\Exceptions\SassThrowable;
use Bugo\SCSS\Exceptions\UnknownSassFunctionException;
use Bugo\SCSS\Nodes\AstNode;
use Bugo\SCSS\Nodes\SpreadArgumentNode;
use Bugo\SCSS\Nodes\VariableReferenceNode;
use Bugo\SCSS\Output\ValueSerializer;
use Bugo\SCSS\Runtime\BuiltinCallContext;
use Bugo\SCSS\Utils\UnitConverter;
use Bugo\SCSS\Values\CalculationNumberOperations;
use Bugo\SCSS\Values\NumberArithmetic;
use Bugo\SCSS\Values\SassBoolean;
use Bugo\SCSS\Values\SassNull;
use Bugo\SCSS\Values\SassNumber;
use Bugo\SCSS\Values\SassString;
use Bugo\SCSS\Values\SassValue;
use Bugo\SCSS\Values\SassValueType;
use Stringable;

use function abs;
use function array_map;
use function ceil;
use function count;
use function fdiv;
use function floor;
use function implode;
use function in_array;
use function is_nan;
use function mt_getrandmax;
use function mt_rand;
use function round;
use function sqrt;
use function str_contains;
use function strtolower;
use function trim;

use const M_E;
use const M_PI;
use const PHP_FLOAT_EPSILON;
use const PHP_FLOAT_MAX;

final class SassMathModule extends AbstractModule
{
    private const MAX_SAFE_INTEGER = 9007199254740991;

    private const FUNCTIONS = [
        'abs',
        'acos',
        'asin',
        'atan',
        'atan2',
        'ceil',
        'clamp',
        'compatible',
        'cos',
        'div',
        'floor',
        'hypot',
        'is-unitless',
        'log',
        'max',
        'min',
        'percentage',
        'pow',
        'random',
        'round',
        'sin',
        'sqrt',
        'tan',
        'unit',
    ];

    private const GLOBAL_FUNCTIONS = [
        'abs',
        'acos',
        'asin',
        'atan',
        'atan2',
        'ceil',
        'clamp',
        'cos',
        'floor',
        'log',
        'max',
        'min',
        'percentage',
        'pow',
        'random',
        'round',
        'sin',
        'sqrt',
        'tan',
        'unit',
    ];

    private const GLOBAL_ALIASES = [
        'comparable' => 'compatible',
        'unitless'   => 'is-unitless',
    ];

    /**
     * @var array<string, array<string, bool>>
     */
    private const PARAMETERS = [
        'abs'         => ['number' => true],
        'acos'        => ['number' => true],
        'asin'        => ['number' => true],
        'atan'        => ['number' => true],
        'atan2'       => ['y' => true, 'x' => true],
        'ceil'        => ['number' => true],
        'clamp'       => ['min' => true, 'number' => true, 'max' => true],
        'compatible'  => ['number1' => true, 'number2' => true],
        'cos'         => ['number' => true],
        'div'         => ['number1' => true, 'number2' => true],
        'floor'       => ['number' => true],
        'hypot'       => [],
        'is-unitless' => ['number' => true],
        'log'         => ['number' => true, 'base' => false],
        'max'         => [],
        'min'         => [],
        'percentage'  => ['number' => true],
        'pow'         => ['base' => true, 'exponent' => true],
        'random'      => ['limit' => false],
        'round'       => ['number' => true],
        'sin'         => ['number' => true],
        'sqrt'        => ['number' => true],
        'tan'         => ['number' => true],
        'unit'        => ['number' => true],
    ];

    public function getName(): string
    {
        return 'math';
    }

    public function getFunctions(): array
    {
        return self::FUNCTIONS;
    }

    public function getGlobalAliases(): array
    {
        return $this->globalAliases(self::GLOBAL_FUNCTIONS, self::GLOBAL_ALIASES);
    }

    public function getVariables(): array
    {
        return [
            'e'                => new SassNumber(M_E),
            'epsilon'          => new SassNumber(PHP_FLOAT_EPSILON),
            'max-number'       => new SassNumber(PHP_FLOAT_MAX),
            'max-safe-integer' => new SassNumber(self::MAX_SAFE_INTEGER),
            'min-number'       => new SassNumber(5e-324),
            'min-safe-integer' => new SassNumber(-self::MAX_SAFE_INTEGER),
            'pi'               => new SassNumber(M_PI),
        ];
    }

    /**
     * @param array<int, SassValue> $positional
     * @param array<array-key, SassValue> $named
     * @throws SassThrowable
     */
    public function call(
        string $name,
        array $positional,
        array $named,
        ?BuiltinCallContext $context = null,
    ): SassValue {
        $previousContext = $this->beginBuiltinCall($name, $context);

        try {
            if (
                $name === 'clamp'
                && $named === []
                && count($positional) < 3
                && ($this->activeBuiltinContext?->isGlobalBuiltinCall() ?? true)
            ) {
                foreach ($positional as $operand) {
                    try {
                        $this->ensureNumber($operand, 'math.clamp');
                    } catch (InvalidArgumentTypeException $exception) {
                        throw new DeferToCssFunctionException(
                            $exception->getMessage(),
                            0,
                            $exception,
                        );
                    }
                }
            }

            $isVariadic = in_array(
                $name,
                ['hypot', 'max', 'min'],
                true,
            );

            if ($isVariadic && $positional === []) {
                throw new BuiltinArgumentException('At least one argument must be passed.');
            }

            $parameters = self::PARAMETERS[$name] ?? null;
            $positional = BuiltinArgumentBinder::bind(
                $positional,
                $named,
                $parameters,
                variadic: $isVariadic,
            )->validatedPositional();

            return match ($name) {
                'abs'         => $this->abs($positional, $context),
                'acos'        => $this->inverseTrigonometric('acos', $positional),
                'asin'        => $this->inverseTrigonometric('asin', $positional),
                'atan'        => $this->inverseTrigonometric('atan', $positional),
                'atan2'       => $this->atan2($positional),
                'ceil'        => $this->ceil($positional, $context),
                'clamp'       => $this->clamp($positional),
                'compatible'  => $this->compatible($positional, $context),
                'cos'         => $this->trigonometric('cos', $positional),
                'div'         => $this->div($positional, $context),
                'floor'       => $this->floor($positional, $context),
                'hypot'       => $this->hypot($positional),
                'is-unitless' => $this->isUnitless($positional, $context),
                'log'         => $this->log($positional),
                'max'         => $this->max($positional, $context),
                'min'         => $this->min($positional, $context),
                'percentage'  => $this->percentage($positional, $context),
                'pow'         => $this->pow($positional),
                'random'      => $this->random($positional, $context),
                'round'       => $this->round($positional, $context),
                'sin'         => $this->trigonometric('sin', $positional),
                'sqrt'        => $this->sqrt($positional),
                'tan'         => $this->trigonometric('tan', $positional),
                'unit'        => $this->unit($positional, $context),
                default       => throw new UnknownSassFunctionException('math', $name),
            };
        } finally {
            $this->endBuiltinCall($previousContext);
        }
    }

    /**
     * @param array<int, SassValue> $positional
     * @throws SassThrowable
     */
    private function abs(array $positional, ?BuiltinCallContext $context): SassValue
    {
        try {
            $number = $this->ensureNumber($positional[0], 'math.abs');
        } catch (InvalidArgumentTypeException $invalidArgumentTypeException) {
            throw new DeferToCssFunctionException(
                $invalidArgumentTypeException->getMessage(),
                0,
                $invalidArgumentTypeException,
            );
        }

        $this->warnAboutDeprecatedMathFunction($context, 'abs', $positional);

        return new SassNumber(abs($number->value), $number->unit);
    }

    /**
     * @param 'sin'|'cos'|'tan' $name
     * @param array<int, SassValue> $positional
     * @throws SassThrowable
     */
    private function trigonometric(string $name, array $positional): SassValue
    {
        try {
            $number = $this->ensureNumber($positional[0], 'math.' . $name);
        } catch (InvalidArgumentTypeException $invalidArgumentTypeException) {
            throw new DeferToCssFunctionException(
                $invalidArgumentTypeException->getMessage(),
                0,
                $invalidArgumentTypeException,
            );
        }

        $result = CalculationNumberOperations::trigonometric(
            $name,
            $number->value,
            $number->unit,
        );

        if ($result === null) {
            throw BuiltinArgumentException::unsupportedUnit(
                $this->builtinCallReference('math'),
                $number->unit ?? '',
                'unitless, deg, rad, grad, or turn',
            );
        }

        return new SassNumber(...$result);
    }

    /**
     * @param 'asin'|'acos'|'atan' $name
     * @param array<int, SassValue> $positional
     * @throws SassThrowable
     */
    private function inverseTrigonometric(string $name, array $positional): SassValue
    {
        try {
            $number = $this->ensureUnitlessNumber($positional[0], 'math.' . $name);
        } catch (InvalidArgumentTypeException $invalidArgumentTypeException) {
            throw new DeferToCssFunctionException(
                $invalidArgumentTypeException->getMessage(),
                0,
                $invalidArgumentTypeException,
            );
        }

        return new SassNumber(...CalculationNumberOperations::inverseTrigonometric(
            $name,
            $number,
        ), );
    }

    /**
     * @param array<int, SassValue> $positional
     * @throws SassThrowable
     */
    private function atan2(array $positional): SassValue
    {
        try {
            $a = $this->ensureNumber($positional[0], 'math.atan2');
            $b = $this->ensureNumber($positional[1], 'math.atan2');
        } catch (InvalidArgumentTypeException $invalidArgumentTypeException) {
            throw new DeferToCssFunctionException(
                $invalidArgumentTypeException->getMessage(),
                0,
                $invalidArgumentTypeException,
            );
        }

        $aUnit  = $a->unit === '' ? null : $a->unit;
        $bUnit  = $b->unit === '' ? null : $b->unit;
        $result = CalculationNumberOperations::atan2([$a->value, $aUnit], [$b->value, $bUnit]);

        if (
            ($this->activeBuiltinContext?->isGlobalBuiltinCall() ?? true)
            && (
                $aUnit === '%'
                || $bUnit === '%'
                || $result === null
            )
            && ($aUnit === null) === ($bUnit === null)
            && UnitConverter::possiblyCompatibleInCalculation($aUnit, $bUnit)
        ) {
            throw new DeferToCssFunctionException(
                $this->builtinCallReference('math.atan2')
                    . ' should be emitted as a CSS function.',
            );
        }

        if ($result === null) {
            throw IncompatibleUnitsException::functionArguments(
                $this->builtinCallReference('math.atan2'),
            );
        }

        return new SassNumber(...$result);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function ceil(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $number = $this->ensureNumber($positional[0], 'math.ceil');

        $this->warnAboutDeprecatedMathFunction($context, 'ceil', $positional);

        $value = (float) $number->value;

        return new SassNumber(is_nan($value) ? $value : (int) ceil($value), $number->unit);
    }

    /**
     * @param array<int, SassValue> $positional
     * @throws SassThrowable
     */
    private function clamp(array $positional): SassValue
    {
        try {
            $minValue = $this->ensureNumber($positional[0], 'math.clamp');
            $number   = $this->ensureNumber($positional[1], 'math.clamp');
            $maxValue = $this->ensureNumber($positional[2], 'math.clamp');

            $operands = [
                [$minValue->value, $minValue->unit],
                [$number->value, $number->unit],
                [$maxValue->value, $maxValue->unit],
            ];

            $result = ($this->activeBuiltinContext?->isGlobalBuiltinCall() ?? true)
                ? CalculationNumberOperations::clamp(...$operands)
                : CalculationNumberOperations::clampMath(...$operands);

            if ($result === null) {
                throw new MissingFunctionArgumentsException(
                    $this->builtinErrorContext('math.clamp'),
                    'compatible units',
                );
            }

            return new SassNumber(...$result);
        } catch (SassThrowable $sassThrowable) {
            if (($this->activeBuiltinContext?->isGlobalBuiltinCall() ?? true) && $this->shouldDeferToCss(
                $sassThrowable,
            )) {
                throw new DeferToCssFunctionException(
                    $sassThrowable->getMessage(),
                    0,
                    $sassThrowable,
                );
            }

            throw $sassThrowable;
        }
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function compatible(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $a = $this->ensureNumber($positional[0], 'math.compatible');
        $b = $this->ensureNumber($positional[1], 'math.compatible');

        $this->warnAboutDeprecatedMathFunction($context, 'compatible', $positional);

        return SassBoolean::fromBool($this->unitsCompatible($a->unit, $b->unit));
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function div(array $positional, ?BuiltinCallContext $context): SassValue
    {
        try {
            $a = $this->ensureNumber($positional[0], 'math.div');
            $b = $this->ensureNumber($positional[1], 'math.div');
        } catch (InvalidArgumentTypeException $invalidArgumentTypeException) {
            $first  = $positional[0] ?? null;
            $second = $positional[1] ?? null;

            if ($first instanceof SassNumber || $first instanceof SassString) {
                if ($second instanceof SassNumber || $second instanceof SassString) {
                    $context?->warn(
                        'math.div() will only support number arguments in a future release. '
                        . 'Use list.slash() instead for a slash separator.',
                    );

                    return new SassString($this->describeValue(
                        $first,
                    ) . '/' . $this->describeValue(
                        $second,
                    ));
                }
            }

            throw $invalidArgumentTypeException;
        }

        return NumberArithmetic::applyOperator($a, '/', $b, insideCalc: true);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function floor(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $number = $this->ensureNumber($positional[0], 'math.floor');

        $this->warnAboutDeprecatedMathFunction($context, 'floor', $positional);

        $value = (float) $number->value;

        return new SassNumber(is_nan($value) ? $value : (int) floor($value), $number->unit);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function hypot(array $positional): SassValue
    {
        $numbers = array_map(fn(SassValue $value): SassNumber
            => $this->ensureNumber($value, 'math.hypot'), $positional);

        $unit = $numbers[0]->unit;

        foreach ($numbers as $number) {
            if (! $this->unitsCompatible($unit, $number->unit)) {
                throw IncompatibleUnitsException::functionArguments(
                    $this->builtinCallReference('math.hypot'),
                );
            }
        }

        $sum = 0.0;

        foreach ($numbers as $number) {
            $value = $this->convertNumberValue($number, $unit);
            $sum  += $value * $value;
        }

        return new SassNumber(sqrt($sum), $unit);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function isUnitless(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $number = $this->ensureNumber($positional[0], 'math.is-unitless');

        $this->warnAboutDeprecatedMathFunction($context, 'is-unitless', $positional);

        return SassBoolean::fromBool($number->unit === null);
    }

    /**
     * @param array<int, SassValue> $positional
     * @throws SassThrowable
     */
    private function log(array $positional): SassValue
    {
        try {
            $number = $this->ensureUnitlessNumber($positional[0], 'math.log');
        } catch (InvalidArgumentTypeException $invalidArgumentTypeException) {
            throw new DeferToCssFunctionException(
                $invalidArgumentTypeException->getMessage(),
                0,
                $invalidArgumentTypeException,
            );
        }

        if (isset($positional[1]) && ! ($positional[1] instanceof SassNull)) {
            $base = $this->ensureUnitlessNumber($positional[1], 'math.log');

            return new SassNumber(CalculationNumberOperations::logarithm($number, $base));
        }

        return new SassNumber(CalculationNumberOperations::logarithm($number));
    }

    /**
     * @param array<int, SassValue> $positional
     * @throws SassThrowable
     */
    private function max(array $positional, ?BuiltinCallContext $context): SassValue
    {
        return $this->extrema($positional, true, $context);
    }

    /**
     * @param array<int, SassValue> $positional
     * @throws SassThrowable
     */
    private function min(array $positional, ?BuiltinCallContext $context): SassValue
    {
        return $this->extrema($positional, false, $context);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function percentage(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $number = $this->ensureNumber($positional[0], 'math.percentage');

        if ($number->unit !== null) {
            throw new MissingFunctionArgumentsException(
                $this->builtinErrorContext('math.percentage'),
                'a unitless number',
            );
        }

        $this->warnAboutDeprecatedMathFunction($context, 'percentage', $positional);

        return new SassNumber(((float) $number->value) * 100.0, '%');
    }

    /**
     * @param array<int, SassValue> $positional
     * @throws SassThrowable
     */
    private function pow(array $positional): SassValue
    {
        try {
            $base     = $this->ensureUnitlessNumber($positional[0], 'math.pow');
            $exponent = $this->ensureUnitlessNumber($positional[1], 'math.pow');
        } catch (InvalidArgumentTypeException $invalidArgumentTypeException) {
            throw new DeferToCssFunctionException(
                $invalidArgumentTypeException->getMessage(),
                0,
                $invalidArgumentTypeException,
            );
        }

        return new SassNumber(CalculationNumberOperations::power($base, $exponent));
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function random(array $positional, ?BuiltinCallContext $context): SassValue
    {
        if (! isset($positional[0]) || $positional[0] instanceof SassNull) {
            $this->warnAboutDeprecatedMathFunction($context, 'random', $positional);

            return new SassNumber(mt_rand() / mt_getrandmax());
        }

        $limit   = $this->ensureNumber($positional[0], 'math.random');
        $rounded = round($limit->value);

        if (abs((float) $limit->value - $rounded) > 1e-10 || $rounded < 1) {
            throw BuiltinArgumentException::mustBePositiveInteger(
                $this->builtinCallReference('math.random'),
                'limit',
            );
        }

        $this->warnAboutDeprecatedMathFunction($context, 'random', $positional);

        return new SassNumber(mt_rand(1, (int) $rounded));
    }

    /**
     * @param array<int, SassValue> $positional
     * @throws SassThrowable
     */
    private function round(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $number = $this->ensureNumber($positional[0], 'math.round');

        $this->warnAboutDeprecatedMathFunction($context, 'round', $positional);

        return new SassNumber(...CalculationNumberOperations::roundInteger(
            $number->value,
            $number->unit,
        ), );
    }

    /**
     * @param array<int, SassValue> $positional
     * @throws SassThrowable
     */
    private function sqrt(array $positional): SassValue
    {
        try {
            $number = $this->ensureUnitlessNumber($positional[0], 'math.sqrt');
        } catch (InvalidArgumentTypeException $invalidArgumentTypeException) {
            throw new DeferToCssFunctionException(
                $invalidArgumentTypeException->getMessage(),
                0,
                $invalidArgumentTypeException,
            );
        }

        return new SassNumber(sqrt($number));
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function unit(array $positional, ?BuiltinCallContext $context): SassValue
    {
        $number = $this->ensureNumber($positional[0], 'math.unit');

        $this->warnAboutDeprecatedMathFunction($context, 'unit', $positional);

        return new SassString($this->formatUnitString($number->unit), true);
    }

    private function formatUnitString(?string $unit): string
    {
        if ($unit === null || $unit === '') {
            return '';
        }

        [$numerator, $denominator] = UnitConverter::parseParts($unit);

        $numeratorString = implode('*', $numerator);

        if ($denominator === []) {
            return $numeratorString;
        }

        if ($numerator === []) {
            $denominatorString = implode('*', $denominator);

            return count($denominator) === 1
                ? $denominatorString . '^-1'
                : '(' . $denominatorString . ')^-1';
        }

        $denominatorString = count($denominator) === 1
            ? $denominator[0]
            : '(' . implode('*', $denominator) . ')';

        return $numeratorString . '/' . $denominatorString;
    }

    /**
     * @param array<int, SassValue> $positional
     * @throws SassThrowable
     */
    private function extrema(
        array $positional,
        bool $wantMax,
        ?BuiltinCallContext $context,
    ): SassValue {
        try {
            $numbers = array_map(
                fn(SassValue $value): SassNumber => $this->ensureNumber(
                    $value,
                    $wantMax ? 'math.max' : 'math.min',
                ),
                $positional,
            );

            $unit           = $numbers[0]->unit;
            $comparisonUnit = $unit;

            foreach ($numbers as $number) {
                if (
                    $unit !== null
                    && $number->unit !== $unit
                    && ! $this->unitsCompatible($unit, $number->unit)
                ) {
                    throw new DeferToCssFunctionException(
                        $this->builtinCallReference($wantMax ? 'math.max' : 'math.min')
                        . ' should be emitted as a CSS function.',
                    );
                }

                if ($number->unit !== null && $comparisonUnit === null) {
                    $comparisonUnit = $number->unit;
                }
            }

            $result         = $numbers[0];
            $bestComparable = $this->convertNumberValue($numbers[0], $comparisonUnit);

            foreach ($numbers as $number) {
                $comparable = $this->convertNumberValue($number, $comparisonUnit);

                if ($wantMax && $comparable > $bestComparable) {
                    $result         = $number;
                    $bestComparable = $comparable;
                }

                if (! $wantMax && $comparable < $bestComparable) {
                    $result         = $number;
                    $bestComparable = $comparable;
                }
            }

            $this->warnAboutDeprecatedMathFunction(
                $context,
                $wantMax ? 'max' : 'min',
                $positional,
            );

            return new SassNumber($result->value, $result->unit);
        } catch (InvalidArgumentTypeException $invalidArgumentTypeException) {
            throw new DeferToCssFunctionException(
                $invalidArgumentTypeException->getMessage(),
                0,
                $invalidArgumentTypeException,
            );
        }
    }

    private function ensureNumber(SassValue $value, string $context): SassNumber
    {
        if (! ($value instanceof SassNumber)) {
            $constant = $this->constantNumber($value);

            if ($constant !== null) {
                return $constant;
            }

            throw new InvalidArgumentTypeException(
                $this->builtinErrorContext($context),
                'number',
                SassValueType::diagnosticName($value),
            );
        }

        return $value;
    }

    private function constantNumber(SassValue $value): ?SassNumber
    {
        if (! ($value instanceof SassString) || $value->quoted) {
            return null;
        }

        return match (strtolower(trim($value->value))) {
            'pi'        => new SassNumber(M_PI),
            'e'         => new SassNumber(M_E),
            'infinity'  => new SassNumber(fdiv(1.0, 0.0)),
            '-infinity' => new SassNumber(fdiv(-1.0, 0.0)),
            'nan'       => new SassNumber(fdiv(0.0, 0.0)),
            default     => null,
        };
    }

    private function ensureUnitlessNumber(SassValue $value, string $context): float
    {
        $number = $this->ensureNumber($value, $context);

        if ($number->unit !== null) {
            throw new MissingFunctionArgumentsException(
                $this->builtinErrorContext($context),
                'a unitless number',
            );
        }

        return (float) $number->value;
    }

    private function unitsCompatible(?string $a, ?string $b): bool
    {
        return UnitConverter::compatible($a, $b);
    }

    private function convertNumberValue(SassNumber $number, ?string $unit): float
    {
        return UnitConverter::convert((float) $number->value, $number->unit, $unit);
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function warnAboutDeprecatedMathFunction(
        ?BuiltinCallContext $context,
        string $name,
        array $positional,
    ): void {
        if ($context === null || $context->logWarning === null) {
            return;
        }

        if (! ($this->activeBuiltinContext?->isGlobalBuiltinCall() ?? true) || in_array(
            $name,
            ['abs', 'clamp'],
            true,
        )) {
            return;
        }

        $suggestions = $this->deprecatedMathSuggestion($name, $positional);

        $context->warnAboutDeprecatedBuiltinFunction(
            $this->activeBuiltinContext->builtinDisplayName ?? 'math.' . $name,
            $suggestions,
        );
    }

    /**
     * @param array<int, SassValue> $positional
     */
    private function deprecatedMathSuggestion(string $name, array $positional): string
    {
        $arguments = $this->activeBuiltinContext?->rawPositionalArguments() ?? $positional;

        return 'math.'
            . $name
            . '('
            . implode(', ', $this->describeArguments($arguments))
            . ')';
    }

    /**
     * @param array<int, AstNode|SassValue> $arguments
     * @return array<int, string>
     */
    private function describeArguments(array $arguments): array
    {
        return array_map($this->describeValue(...), $arguments);
    }

    private function describeValue(SassValue|AstNode $value): string
    {
        if ($value instanceof SpreadArgumentNode) {
            return $this->describeValue($value->value) . '...';
        }

        if ($value instanceof VariableReferenceNode) {
            return '$' . $value->name;
        }

        if (
            $value instanceof SassString
            || $value instanceof SassNumber
            || $value instanceof SassBoolean
        ) {
            return (new ValueSerializer())->serialize($value);
        }

        if ($value instanceof Stringable) {
            return (string) $value;
        }

        return '';
    }

    private function shouldDeferToCss(SassThrowable $exception): bool
    {
        $message = $exception->getMessage();

        return str_contains($message, 'expects number arguments')
            || str_contains($message, 'expects number, got')
            || str_contains($message, 'expects compatible units')
            || str_contains($message, 'arguments must have compatible units');
    }
}
