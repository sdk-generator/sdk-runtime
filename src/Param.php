<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime;

/** The parameters of one operation in one location (query, headers, cookies). Uninitialized properties remain absent. */
abstract class Param extends Model
{
    /** Generated subclasses may disable lookup when none of their fields, including inherited ones, use #[Wire]. */
    protected const bool USES_WIRE_ATTRIBUTES = true;

    /** @return array<array-key,mixed> Initialized values under their wire names, enums as their values. */
    public function toArray(): array
    {
        $parameters = [];
        $values = static::USES_WIRE_ATTRIBUTES ? $this->wireValues() : $this->initializedProperties();
        foreach ($values as $wireName => $value) {
            $parameters[$wireName] = $value instanceof \BackedEnum ? $value->value : (is_array($value)
                ? array_map(static fn (mixed $item): mixed => $item instanceof \BackedEnum ? $item->value : $item, $value)
                : $value);
        }
        return $parameters;
    }

    /** Every field of a parameter class is a parameter: null never stands for a required one. */
    protected function isParameter(string $field): bool
    {
        return true;
    }
}
