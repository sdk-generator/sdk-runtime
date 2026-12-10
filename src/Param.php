<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime;

/** The parameters of one operation in one location (query, headers, cookies). Uninitialized properties remain absent. */
abstract class Param extends Model
{
    /** @return array<array-key,mixed> Initialized values under their wire names, enums as their values. */
    public function toArray(): array
    {
        $parameters = [];
        foreach ($this->wireValues() as $wireName => $value) {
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
