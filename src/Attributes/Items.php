<?php
declare(strict_types=1);

namespace SDKRuntime\Attributes;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class Items implements Validator
{
    public function __construct(private int $min = 0, private int $max = PHP_INT_MAX) {}

    public function validate(mixed $value): ?string
    {
        if (!\is_countable($value)) {
            throw new \TypeError('Items expects an array or Countable.');
        }
        $count = \count($value);
        if ($count < $this->min) {
            return 'minItems';
        }
        return $count > $this->max ? 'maxItems' : null;
    }
}
