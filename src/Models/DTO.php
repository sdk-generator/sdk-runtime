<?php
declare(strict_types=1);

namespace SDKRuntime\Models;

use BackedEnum;
use ReflectionEnum;
use ReflectionProperty;
use SDKRuntime\Attributes\Discriminator;
use SDKClient\Serializers\XmlSerializer;
use SimpleXMLElement;
use stdClass;
use TypedArray\{TypedArray, TypedMap};
use UnexpectedValueException;

/** @phpstan-consistent-constructor */
class DTO extends Model
{
    /** @var array<class-string, array<string, ?string>> */
    private static array $types = [];

    final public function payload(): object
    {
        $rules = self::rules();
        $fields = (array) $this;
        if (isset($rules['extra'])) {
            $extra = $rules['extra'];
            $map = $fields[$extra['field']] ?? null;
            unset($fields[$extra['field']]);
        }

        $data = $this->prepare($fields, $rules);
        if (isset($map, $extra)) {
            if ($collision = \array_intersect_key((array) $map, $extra['declared'])) {
                throw new ValidationException(static::class, \array_key_first($collision), 'additionalProperties');
            }
            $data += (array) self::outgoing($map);
        }
        $payload = (object) $data;
        if (isset($rules['schema']) && ($error = $rules['schema']->validate($payload)) !== null) {
            throw new ValidationException(static::class, '@schema', $error);
        }
        return $payload;
    }

    public static function hydrate(stdClass|SimpleXMLElement $data): static
    {
        if ($data instanceof SimpleXMLElement) {
            XmlSerializer::assertMappable($data);
        }
        return self::read($data);
    }

    private static function read(stdClass|SimpleXMLElement $data): static
    {
        if (!isset(self::$types[static::class])) {
            $fields = [];
            $rules = self::inspect($fields);
            /** @var array<string, ?string> $fields */
            self::$types[static::class] = $fields;
        } else {
            $rules = self::rules();
        }

        $dto = new static();
        $remaining = $data instanceof SimpleXMLElement ? XmlSerializer::fieldCount($data) : 0;
        foreach (self::$types[static::class] as $name => $type) {
            $rule = $rules['fields'][$name] ?? [];
            $wire = $rule['wire'] ?? $name;
            if (!\property_exists($data, $wire)) {
                continue;
            }

            $value = $data->$wire;
            if (isset($rule['requestOnly'])) {
                if ($value instanceof SimpleXMLElement) {
                    $remaining -= \count($value);
                }
                continue;
            }
            $result = self::as($value, $type, $rule['resolver'] ?? null);
            if ($value instanceof SimpleXMLElement) {
                $count = \count($value);
                if ($count > 1 && (!$result instanceof TypedArray || $result instanceof TypedMap)) {
                    throw new UnexpectedValueException("Repeated field: $wire");
                }
                $remaining -= $count;
            }
            $dto->$name = $result;
        }
        if ($remaining) {
            throw new UnexpectedValueException('Unmapped fields for ' . static::class);
        }
        if (isset($rules['extra']) && $data instanceof stdClass) {
            $extra = $rules['extra'];
            $unknown = \array_diff_key((array) $data, $extra['declared']);
            $dto->{$extra['field']} = self::as($unknown, $extra['type'], null);
        }
        return $dto;
    }

    private static function as(mixed $value, ?string $type, ?Discriminator $resolver): mixed
    {
        $class = self::objectType($type);
        if ($value === null || ($class !== null && $value instanceof $class)) {
            return $value;
        }
        if ($class !== null && \is_a($class, TypedArray::class, true)) {
            if ($value instanceof SimpleXMLElement) {
                if (\is_a($class, TypedMap::class, true)) {
                    XmlSerializer::fieldCount($value);
                    $value = $value->children();
                } else {
                    $value = XmlSerializer::items($value, $wrapper);
                }
            }
            return $value instanceof stdClass || \is_iterable($value)
                ? self::readCollection($class, $value, $resolver, $wrapper ?? null)
                : $value;
        }
        if ($resolver !== null && ($value instanceof stdClass || $value instanceof SimpleXMLElement)) {
            $class = $resolver->resolve($value);
        }
        if ($class !== null && \is_a($class, self::class, true)) {
            return $value instanceof stdClass || $value instanceof SimpleXMLElement ? $class::read($value) : $value;
        }
        $enum = $class !== null && \is_a($class, BackedEnum::class, true);
        if ($value instanceof SimpleXMLElement) {
            if ($enum) {
                $type = (new ReflectionEnum($class))->getBackingType()?->getName();
            }
            $value = XmlSerializer::scalar($value, $type);
        }
        return $enum && (\is_int($value) || \is_string($value)) ? $class::from($value) : $value;
    }

    private static function objectType(?string $type): ?string
    {
        return $type !== null && \in_array($type, self::SCALARS, true) ? null : $type;
    }

    /**
     * Hydrate a top-level collection from decoded JSON or an XML document.
     *
     * @template T of TypedArray
     * @param class-string<T> $type
     * @param array<array-key, mixed>|stdClass|SimpleXMLElement $values
     * @return T
     */
    final public static function collection(string $type, array|stdClass|SimpleXMLElement $values, ?Discriminator $resolver = null): TypedArray
    {
        if ($values instanceof SimpleXMLElement) {
            XmlSerializer::assertMappable($values);
            XmlSerializer::fieldCount($values);
        }
        return self::readCollection($type, $values, $resolver);
    }

    /**
     * @template T of TypedArray
     * @param class-string<T> $type
     * @param iterable<mixed>|stdClass $values
     * @return T
     */
    private static function readCollection(string $type, iterable|stdClass $values, ?Discriminator $resolver, ?string $wrapper = null): TypedArray
    {
        /** @var array<class-string<TypedArray>, string|Discriminator|null> $types */
        static $types = [];
        if (!\array_key_exists($type, $types)) {
            $property = \property_exists($type, 'type') ? new ReflectionProperty($type, 'type') : null;
            $tag = $property?->getAttributes(Discriminator::class)[0] ?? null;
            $types[$type] = $tag?->newInstance() ?? ($property ? self::typeOf($property) : null);
        }
        $itemType = $types[$type];
        if ($itemType instanceof Discriminator) {
            $resolver ??= $itemType;
            $itemType = null;
        }
        $itemClass = self::objectType($itemType);
        $structured = $values instanceof SimpleXMLElement;
        if (!$structured) {
            $values = (array) $values;
            if ($resolver === null && $itemClass === null) {
                return new $type($values);
            }
        } elseif ($wrapper !== null && $itemClass !== null && \is_a($itemClass, self::class, true)) {
            $rules = $itemClass::rules()['fields'] ?? [];
            $plain = \property_exists($itemClass, $wrapper) && !isset($rules[$wrapper]['wire']);
            if ($plain || \in_array($wrapper, \array_column($rules, 'wire'), true)) {
                throw new UnexpectedValueException("Ambiguous XML wrapper for $itemClass");
            }
        }

        $items = new $type();
        $map = $structured && $items instanceof TypedMap;
        $append = $structured && !$map;
        foreach ($values as $key => $item) {
            if ($map && $items->offsetExists($key)) {
                throw new UnexpectedValueException("Duplicate XML map key: $key");
            }
            $items[$append ? null : $key] = self::as($item, $itemType, $resolver);
        }
        return $items;
    }
}
