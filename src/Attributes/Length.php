<?php
declare(strict_types=1);

namespace SDKRuntime\Attributes;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class Length implements Validator
{
    public function __construct(private int $min = 0, private int $max = PHP_INT_MAX) {}

    public function validate(mixed $value): ?string
    {
        if (\is_string($value)) {
            $length = \function_exists('mb_strlen')
                ? \mb_strlen($value, 'UTF-8')
                : \preg_match_all('/./us', $value);
            if ($length === false) {
                return 'UTF-8';
            }
            $unit = 'Length';
        } elseif (\is_countable($value)) {
            $length = \count($value);
            $unit = 'Items';
        } elseif ($value instanceof \stdClass) {
            $length = \count((array) $value);
            $unit = 'Properties';
        } else {
            throw new \TypeError('Length expects a string, array, Countable or stdClass.');
        }
        if ($length < $this->min) {
            return 'min' . $unit;
        }
        return $length > $this->max ? 'max' . $unit : null;
    }
}
