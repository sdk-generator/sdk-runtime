<?php
declare(strict_types=1);

namespace SDKRuntime\Attributes;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class Pattern implements Validator
{
    public function __construct(private string $value) {}

    public function validate(mixed $value): ?string
    {
        if (!\is_string($value)) {
            throw new \TypeError('Pattern expects a string.');
        }
        return \preg_match('~' . \str_replace('~', '\~', $this->value) . '~u', $value) ? null : 'pattern';
    }
}
