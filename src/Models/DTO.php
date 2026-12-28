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

/**
 * @phpstan-consistent-constructor
 * @phpstan-import-type InputType from Model
 */
class DTO extends Model
{
    final public function payload(): object
    {
        $metadata = self::metadata();
        $data = $this->prepare((array) $this, $metadata);
        foreach ($metadata['fixed'] ?? [] as $wire => $literal) {
            $data[$wire] = $literal;
        }
        return (object) $data;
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
        /** @var array<class-string, array<string, InputType>> $cache */
        static $cache = [];
        if (isset($cache[static::class])) {
            $types = $cache[static::class];
            $metadata = self::metadata();
        } else {
            $types = [];
            $metadata = self::inspect($types);
            /** @var array<string, InputType> $types */
            $cache[static::class] = $types;
        }

        $dto = new static();
        $xml = $data instanceof SimpleXMLElement;
        $remaining = $xml ? XmlSerializer::fieldCount($data) : 0;
        // A selected XML element represents all its siblings with that name.
        $fields = $xml ? $types + ($metadata['fixed'] ?? []) : (array) $data;
        foreach ($fields as $wire => $value) {
            if ($xml) {
                if (!\property_exists($data, (string) $wire)) {
                    continue;
                }
                /** @var SimpleXMLElement $value */
                $value = $data->$wire;
                $remaining -= \count($value);
            }

            if (!\array_key_exists($wire, $types)) {
                if (isset($metadata['fixed'][$wire])) {
                    $literal = $metadata['fixed'][$wire];
                    if ($value instanceof SimpleXMLElement) {
                        if (\count($value) !== 1) {
                            throw new UnexpectedValueException("Repeated field: $wire");
                        }
                        $value = XmlSerializer::scalar($value, get_debug_type($literal));
                    }
                    if ($value !== $literal) {
                        throw new ValidationException(static::class, $wire, 'const');
                    }
                } elseif (!\property_exists($dto, (string) $wire)) {
                    // A second key must not overwrite a property bound to a different wire name.
                    $dto->$wire = $value;
                }
                continue;
            }

            $type = $types[$wire];
            if ($type === false) {
                continue;
            }
            $name = $wire;
            $resolver = null;
            if (\is_array($type)) {
                [$name, $type, $resolver] = $type;
            }
            $result = $type === null && $resolver === null && !$xml
                ? $value
                : self::as($value, $type, $resolver);
            if ($value instanceof SimpleXMLElement && \count($value) > 1
                && (!$result instanceof TypedArray || $result instanceof TypedMap)) {
                throw new UnexpectedValueException("Repeated field: $wire");
            }
            $dto->$name = $result;
        }
        if ($remaining) {
            throw new UnexpectedValueException('Unmapped fields for ' . static::class);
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
            $types[$type] = $property && $tag ? self::bind($property, $tag->newInstance()) : ($property ? self::typeOf($property) : null);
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
            $meta = $itemClass::metadata();
            $fields = $meta['fields'] ?? [];
            $plain = \property_exists($itemClass, $wrapper) && !isset($fields[$wrapper]['wire']);
            if ($plain || isset($meta['fixed'][$wrapper]) || \in_array($wrapper, \array_column($fields, 'wire'), true)) {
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
