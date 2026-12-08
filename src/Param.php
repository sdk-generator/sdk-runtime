<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime;

/** Fields of one operation location. Uninitialized properties remain absent. */
abstract class Param extends Model
{
    /** @return array<string, bool|float|int|string|list<bool|float|int|string>|Model|Map|TypedArray|null> Initialized values under their OpenAPI wire names. */
    public function toArray(): array
    {
        $values = $this->initializedProperties();
        $parameters = [];
        foreach (static::OPERATION_FIELDS as $properties) {
            foreach ($properties as $wireName => $property) {
                if (!array_key_exists($property, $values)) { continue; }
                $value = $values[$property];
                $parameters[$wireName] = $value instanceof \BackedEnum ? $value->value : (is_array($value)
                    ? array_map(static fn (mixed $item): mixed => $item instanceof \BackedEnum ? $item->value : $item, $value)
                    : $value);
            }
        }
        /** @var array<string, bool|float|int|string|list<bool|float|int|string>|Model|Map|TypedArray|null> $parameters Types are declared by generated properties; wire encoding belongs to each input type. */
        return $parameters;
    }
}
