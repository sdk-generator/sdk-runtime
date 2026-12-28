<?php
declare(strict_types=1);

namespace SDKRuntime\Request;

use ReflectionProperty;
use SDKRuntime\Models\Model;

/** @phpstan-import-type Metadata from Model */
abstract class Parameters extends Model
{
    protected const bool OMIT_NULL = true;

    /** @param array<string, mixed> $values */
    protected function __construct(array $values)
    {
        if (!$values) {
            return;
        }

        $names = [];
        foreach (self::metadata()['fields'] ?? [] as $field => $options) {
            $names[static::key($options['wire'] ?? $field)] = $field;
        }
        foreach ($values as $key => $value) {
            $field = $names[static::key((string) $key)] ?? $key;
            $this->$field = $value;
        }
    }

    /** @param Metadata $metadata */
    protected static function inspectField(ReflectionProperty $property, array &$metadata): void
    {
        parent::inspectField($property, $metadata);
        $metadata['fields'][$property->name] ??= [];
    }
}
