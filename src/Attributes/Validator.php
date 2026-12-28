<?php
declare(strict_types=1);

namespace SDKRuntime\Attributes;

interface Validator
{
    /** Return the failed rule name, or null on success. */
    public function validate(mixed $value): ?string;
}
