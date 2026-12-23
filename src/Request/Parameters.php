<?php
declare(strict_types=1);

namespace SDKRuntime\Request;

use ReflectionProperty;
use SDKRuntime\Models\Model;

/** @phpstan-import-type Rules from Model */
abstract class Parameters extends Model
{
    protected const bool OMIT_NULL = true;

    /** @var array<string, mixed> */
    private array $extra = [];

    /** @param array<string, mixed> $values */
    protected function __construct(array $values)
    {
        if (!$values) {
            return;
        }

        $rules = self::rules()['fields'] ?? [];
        $names = [];
        foreach ($rules as $field => $rule) {
            $names[static::key($rule['wire'] ?? $field)] = $field;
        }
        foreach ($values as $key => $value) {
            $field = $names[static::key((string) $key)] ?? $key;
            if (isset($rules[$field])) {
                $this->assign($field, $value);
            } else {
                $this->extra[$key] = $value;
            }
        }
    }

    /** @param Rules $rules */
    protected static function inspectField(ReflectionProperty $property, array &$rules): void
    {
        parent::inspectField($property, $rules);
        $rules['fields'][$property->name] ??= [];
    }

    /** @return array<array-key, mixed> */
    final protected function fields(): array
    {
        return (array) $this + $this->extra;
    }
}
