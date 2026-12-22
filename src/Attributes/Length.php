<?php
declare(strict_types=1);

namespace SDKRuntime\Attributes;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class Length implements Validator
{
    public function __construct(private int $min = 0, private int $max = PHP_INT_MAX) {}

    public function validate(mixed $value): ?string
    {
        if (!\is_string($value)) {
            throw new \TypeError('Length expects a string.');
        }
        $length = \function_exists('mb_strlen')
            ? \mb_strlen($value, 'UTF-8')
            : \preg_match_all('/./us', $value);
        if ($length === false) {
            return 'UTF-8';
        }
        if ($length < $this->min) {
            return 'minLength';
        }
        return $length > $this->max ? 'maxLength' : null;
    }
}
