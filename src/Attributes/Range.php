<?php
declare(strict_types=1);

namespace SDKRuntime\Attributes;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class Range implements Validator
{
    public function __construct(
        private int|float $min = -INF,
        private int|float $max = INF,
        private int|float|null $multipleOf = null,
    ) {
        if ($multipleOf !== null && ($multipleOf <= 0 || !\is_finite($multipleOf))) {
            throw new \InvalidArgumentException('multipleOf must be finite and positive.');
        }
    }

    public function validate(mixed $value): ?string
    {
        if (!\is_int($value) && !\is_float($value)) {
            return null;
        }
        if ($value < $this->min) {
            return 'minValue';
        }
        if ($value > $this->max) {
            return 'maxValue';
        }
        if ($this->multipleOf === null) {
            return null;
        }
        if (\is_int($value) && \is_int($this->multipleOf)) {
            return $value % $this->multipleOf === 0 ? null : 'multipleOf';
        }

        // A decimal rate such as 392.4 / 0.00001 rounds just below an integer.
        $q = $value / $this->multipleOf;
        return \is_finite($q) && \abs($q - \round($q)) <= \abs($q) * 8 * PHP_FLOAT_EPSILON
            ? null : 'multipleOf';
    }
}
