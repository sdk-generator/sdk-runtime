<?php
declare(strict_types=1);

namespace SDKRuntime\Models;

use AllowDynamicProperties;
use ReflectionClass;
use ReflectionClassConstant;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionUnionType;
use SDKRuntime\Attributes\{Discriminator, NullableField, RequestOnly, Required, ResponseOnly, Validator, Wire};
use TypedArray\{TypedCollection, TypedMap};

/**
 * Index inputs by wire name. False skips a request-only field. Only aliases
 * and discriminators need a tuple of property name, type and resolver.
 *
 * @phpstan-type InputType string|null|array{string, ?string, ?Discriminator}|false
 * @phpstan-type Field array{wire?: string, types?: list<string>, nullable?: bool, checks?: list<Validator>, resolver?: Discriminator, requestOnly?: true, responseOnly?: true}
 * @phpstan-type Metadata array{
 *     required?: array<string, true>,
 *     fixed?: array<array-key, string|int|bool>,
 *     fields?: array<string, Field>
 * }
 */
#[AllowDynamicProperties]
abstract class Model
{
    /** @var array<class-string, Metadata> */
    private static array $attributeCache = [];

    protected const bool OMIT_NULL = false;

    /**
     * Validate the final values and apply aliases in the same pass.
     *
     * @param array<array-key, mixed> $fields
     * @param Metadata|null $metadata
     * @return array<array-key, mixed>
     */
    final protected function prepare(array $fields, ?array $metadata = null): array
    {
        $metadata ??= self::metadata();
        $required = $metadata['required'] ?? [];
        $data = $metadata || static::OMIT_NULL ? [] : $fields;

        foreach ($fields as $field => $value) {
            // Casting an object to an array prefixes private and protected keys with NUL.
            if (\str_starts_with((string) $field, "\0")) {
                unset($data[$field]);
                continue;
            }

            if (!$metadata && !static::OMIT_NULL && !\is_object($value) && !\is_array($value)) {
                continue;
            }

            $options = $metadata['fields'][$field] ?? [];
            if (isset($options['responseOnly']) || ($value === null && static::OMIT_NULL)) {
                continue;
            }

            if (isset($required[$field])) {
                unset($required[$field]);
            }
            if (($value === null || isset($options['checks'])) && ($error = Validation::check($value, $options)) !== null) {
                throw new ValidationException(static::class, $field, $error);
            }

            static::write($data, (string) ($options['wire'] ?? $field), $value);
        }

        if ($required) {
            throw new ValidationException(static::class, \array_key_first($required), 'required');
        }

        return $data;
    }

    /** @param array<array-key, mixed> $data */
    protected static function write(array &$data, string $field, mixed $value): void
    {
        $data[$field] = self::outgoing($value);
    }

    /** Prepare a request value, including bare collections of DTOs. */
    final public static function outgoing(mixed $value): mixed
    {
        if ($value instanceof \BackedEnum) {
            return $value->value;
        }
        if ($value instanceof DTO) {
            return $value->payload();
        }
        if ($value instanceof \Psr\Http\Message\UploadedFileInterface) {
            return new \SDKClient\Serializers\MultipartFile($value);
        }
        $plainObject = $value instanceof \stdClass && $value::class === \stdClass::class;
        if ($plainObject) {
            $value = (array) $value;
        } elseif (!\is_iterable($value)) {
            return $value;
        }

        $items = [];
        /** @var array-key $key */
        foreach ($value as $key => $item) {
            $items[$key] = self::outgoing($item);
        }

        if ($plainObject) {
            return (object) $items;
        }
        return $value instanceof TypedCollection || $value instanceof TypedMap
            ? $value->jsonSerialize($items)
            : $items;
    }

    /** @return Metadata */
    final protected static function metadata(): array
    {
        return self::$attributeCache[static::class] ?? self::inspect();
    }

    /**
     * Only hydration requests a type map. Read attributes in the same pass on first use.
     *
     * @param array<string, InputType>|null $types
     * @return Metadata
     */
    final protected static function inspect(?array &$types = null): array
    {
        $seen = [];
        $readAttributes = !isset(self::$attributeCache[static::class]);
        /** @var Metadata $metadata */
        $metadata = self::$attributeCache[static::class] ?? [];
        $model = new ReflectionClass(static::class);
        foreach ($model->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic()) {
                continue;
            }

            $name = $property->name;
            if ($readAttributes) {
                static::inspectField($property, $metadata);
            }
            $wire = static::key($metadata['fields'][$name]['wire'] ?? $name);
            if ($readAttributes) {
                self::reserveWire($seen, $wire);
                if ($wire !== $name && $model->isSubclassOf(DTO::class) && !$model->hasProperty($wire)) {
                    // Only the declared property can supply this wire key on send.
                    $metadata['fields'][$wire]['responseOnly'] = true;
                }
            }

            if ($types !== null) {
                $resolver = $metadata['fields'][$name]['resolver'] ?? null;
                if ($resolver !== null && !$resolver->mapping) {
                    $resolver = self::bind($property, $resolver);
                    $metadata['fields'][$name]['resolver'] = $resolver;
                    $type = null;
                } else {
                    $type = self::typeOf($property);
                }
                $types[$wire] = match (true) {
                    isset($metadata['fields'][$name]['requestOnly']) => false,
                    $name !== $wire || $resolver !== null => [$name, $type, $resolver],
                    default => $type,
                };
            }
        }
        if ($readAttributes && $model->isSubclassOf(DTO::class)) {
            foreach ($model->getReflectionConstants(ReflectionClassConstant::IS_PUBLIC) as $constant) {
                $binding = ($constant->getAttributes(Wire::class)[0] ?? null)?->newInstance();
                if ($binding === null) {
                    continue;
                }
                $wire = $binding->value;
                $value = $constant->getValue();
                if (!is_string($value) && !is_int($value) && !is_bool($value)) {
                    throw new \UnexpectedValueException("Invalid wire constant: $wire");
                }
                self::reserveWire($seen, $wire);
                $metadata['fixed'][$wire] = $value;
            }
        }
        return self::$attributeCache[static::class] = $metadata;
    }

    /** @param Metadata $metadata */
    protected static function inspectField(ReflectionProperty $property, array &$metadata): void
    {
        $name = $property->name;
        foreach ($property->getAttributes() as $attribute) {
            $class = $attribute->getName();
            if ($class === Required::class) {
                $metadata['required'][$name] = true;
                $metadata['fields'][$name]['nullable'] ??= false;
            } elseif ($class === Wire::class) {
                /** @var \ReflectionAttribute<Wire> $attribute */
                $metadata['fields'][$name]['wire'] = $attribute->newInstance()->value;
            } elseif ($class === Discriminator::class) {
                /** @var \ReflectionAttribute<Discriminator> $attribute */
                $metadata['fields'][$name]['resolver'] = $attribute->newInstance();
            } elseif ($class === NullableField::class) {
                $metadata['fields'][$name]['nullable'] = true;
            } elseif ($class === RequestOnly::class) {
                $metadata['fields'][$name]['requestOnly'] = true;
            } elseif ($class === ResponseOnly::class) {
                $metadata['fields'][$name]['responseOnly'] = true;
            } elseif (\is_a($class, Validator::class, true)) {
                /** @var \ReflectionAttribute<Validator> $attribute */
                $metadata['fields'][$name]['checks'][] = $attribute->newInstance();
            }
        }
        if (isset($metadata['fields'][$name]['responseOnly'])) {
            unset($metadata['required'][$name]);
        }
    }

    protected static function key(string $name): string
    {
        return $name;
    }

    /** @param array<array-key, true> $seen */
    private static function reserveWire(array &$seen, string $wire): void
    {
        if (isset($seen[$wire])) {
            throw new \UnexpectedValueException("Duplicate wire name: $wire");
        }
        $seen[$wire] = true;
    }

    /** Compile an attribute once, from the union that owns it. */
    final protected static function bind(ReflectionProperty $property, Discriminator $resolver): Discriminator
    {
        if ($resolver->mapping) {
            return $resolver;
        }
        $type = $property->getType();
        if (!$type instanceof ReflectionUnionType) {
            throw new \UnexpectedValueException("Expected a DTO union for $property->name");
        }
        $mapping = $booleanAliases = [];
        foreach ($type->getTypes() as $part) {
            if (!$part instanceof ReflectionNamedType || $part->isBuiltin()) {
                continue;
            }
            $class = $part->getName();
            if (!is_subclass_of($class, DTO::class)) {
                throw new \UnexpectedValueException("Expected a DTO in $property->name");
            }
            $tag = $class::metadata()['fixed'][$resolver->field] ?? throw new \UnexpectedValueException(
                "Missing wire constant $resolver->field on $class"
            );
            // XML encodes boolean fields as 1 or 0.
            if (is_bool($tag)) {
                $booleanAliases[(int) $tag] = $class;
                $tag = $tag ? 'true' : 'false';
            }
            if (isset($mapping[$tag])) {
                throw new \UnexpectedValueException("Ambiguous discriminator: $resolver->field");
            }
            $mapping[$tag] = $class;
        }
        return new Discriminator($resolver->field, $mapping + $booleanAliases, $resolver->whenMissing);
    }

    protected const array SCALARS = ['int', 'float', 'bool'];

    final protected static function typeOf(ReflectionProperty $property): ?string
    {
        $type = $property->getType();
        if ($type instanceof ReflectionUnionType) {
            // An expandable reference (string|Customer) has one possible DTO.
            $dto = null;
            foreach ($type->getTypes() as $part) {
                if (!$part instanceof ReflectionNamedType) {
                    return null;
                }
                if (!$part->isBuiltin()) {
                    if ($dto !== null || !\is_a($part->getName(), DTO::class, true)) {
                        return null;
                    }
                    $dto = $part->getName();
                }
            }
            return $dto;
        }
        if (!$type instanceof ReflectionNamedType) {
            return null;
        }
        $name = $type->getName();
        if ($type->isBuiltin()) {
            return \in_array($name, self::SCALARS, true) ? $name : null;
        }
        // Earlier PHP versions keep relative type names in reflection.
        return match ($name) {
            'self' => $property->getDeclaringClass()->name,
            'parent' => \get_parent_class($property->getDeclaringClass()->name) ?: null,
            default => $name,
        };
    }
}
