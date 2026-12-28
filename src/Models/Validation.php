<?php
declare(strict_types=1);

namespace SDKRuntime\Models;

use SDKRuntime\Attributes\Validator;

/** @internal Consumes the normalized metadata prepared by Model. */
final class Validation
{
    /** @param array{nullable?: bool, checks?: list<Validator>} $options */
    public static function check(mixed $value, array $options): ?string
    {
        if ($value === null) {
            // A wire name alone must not change the property's nullability.
            return ($options['nullable'] ?? !isset($options['checks'])) ? null : 'nullable';
        }

        if ($value instanceof \BackedEnum) {
            $value = $value->value;
        }

        foreach ($options['checks'] ?? [] as $validator) {
            if (($error = $validator->validate($value)) !== null) {
                return $error;
            }
        }
        return null;
    }
}
