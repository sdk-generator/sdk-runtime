<?php
declare(strict_types=1);

namespace SDKRuntime\Models;

final class ValidationException extends \UnexpectedValueException
{
    public function __construct(
        public readonly string $model,
        public readonly string|int $field,
        public readonly string $rule,
    ) {
        parent::__construct("$model::$field failed $rule validation.");
    }
}
