<?php
declare(strict_types=1);

namespace SDKRuntime\Models;

use ReflectionAttribute;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionUnionType;
use SDKRuntime\Attributes\{AdditionalProperties, Discriminator, NullableField, RequestOnly, Required, ResponseOnly, Rule, Schema, Validator, Wire};
use TypedArray\{TypedCollection, TypedMap};

/**
 * @phpstan-type FieldRule array{wire?: string, types?: list<string>, nullable?: bool, checks?: list<Validator>, resolver?: Discriminator, requestOnly?: true, responseOnly?: true}
 * @phpstan-type Rules array{
 *     required?: array<string, true>,
 *     extra?: array{field: string, type: class-string<TypedMap>, declared: array<array-key, true>},
 *     schema?: Schema,
 *     fields?: array<string, FieldRule>
 * }
 */
abstract class Model
{
    /** @var array<class-string, Rules> */
    private static array $ruleCache = [];

    protected const bool OMIT_NULL = false;

    /**
     * Validate the final values and apply aliases in the same pass.
     *
     * @param array<array-key, mixed> $fields
     * @param Rules|null $rules
     * @return array<array-key, mixed>
     */
    final protected function prepare(array $fields, ?array $rules = null): array
    {
        $rules ??= self::rules();
        $required = $rules['required'] ?? [];
        $data = $rules || static::OMIT_NULL ? [] : $fields;

        foreach ($fields as $field => $value) {
            // Casting an object to an array prefixes private and protected keys with NUL.
            if (\str_starts_with((string) $field, "\0")) {
                unset($data[$field]);
                continue;
            }

            if (!$rules && !static::OMIT_NULL && !\is_object($value) && !\is_array($value)) {
                continue;
            }

            $rule = $rules['fields'][$field] ?? [];
            if (isset($rule['responseOnly']) || ($value === null && static::OMIT_NULL)) {
                continue;
            }

            if (isset($required[$field])) {
                unset($required[$field]);
            }
            if (($value === null || isset($rule['checks'])) && ($error = Validation::check($value, $rule)) !== null) {
                throw new ValidationException(static::class, $field, $error);
            }

            static::write($data, (string) ($rule['wire'] ?? $field), $value);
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

    /** @return Rules */
    final protected static function rules(): array
    {
        return self::$ruleCache[static::class] ?? self::inspect();
    }

    /**
     * Only hydration requests a type map. Discover rules in the same pass on first use.
     *
     * @param array<string, string|null>|null $types
     * @return Rules
     */
    final protected static function inspect(?array &$types = null): array
    {
        $readRules = !isset(self::$ruleCache[static::class]);
        /** @var Rules $rules */
        $rules = self::$ruleCache[static::class] ?? [];
        $model = new ReflectionClass(static::class);
        if ($readRules && ($schema = $model->getAttributes(Schema::class)[0] ?? null)) {
            if (!$model->isSubclassOf(DTO::class)) {
                throw new \LogicException('Schema validates a DTO payload.');
            }
            $rules['schema'] = $schema->newInstance();
        }
        foreach ($model->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic()) {
                continue;
            }

            $name = $property->name;
            if ($readRules) {
                static::inspectField($property, $rules);
            }
            if (($rules['extra']['field'] ?? null) === $name) {
                if (isset($rules['fields'][$name])) {
                    throw new \LogicException('Declare additional properties on a dedicated typed map.');
                }
                continue;
            }
            if ($readRules) {
                $wire = static::key($rules['fields'][$name]['wire'] ?? $name);
                if (isset($seen[$wire])) {
                    throw new \UnexpectedValueException("Duplicate wire name: $wire");
                }
                $seen[$wire] = true;
            }

            if ($types !== null) {
                $types[$name] = self::typeOf($property);
            }
        }
        if ($readRules && isset($rules['extra'])) {
            $rules['extra']['declared'] = $seen ?? [];
        }
        return self::$ruleCache[static::class] ??= $rules;
    }

    /** @param Rules $rules */
    protected static function inspectField(ReflectionProperty $property, array &$rules): void
    {
        $name = $property->name;
        foreach ($property->getAttributes(Rule::class, ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
            $rule = $attribute->newInstance();
            if ($rule instanceof Validator) {
                $rules['fields'][$name]['checks'][] = $rule;
            } elseif ($rule instanceof Required) {
                $rules['required'][$name] = true;
                $rules['fields'][$name]['nullable'] ??= false;
            } elseif ($rule instanceof Wire) {
                $rules['fields'][$name]['wire'] = $rule->value;
            } elseif ($rule instanceof Discriminator) {
                $rules['fields'][$name]['resolver'] = $rule;
            } elseif ($rule instanceof NullableField) {
                $rules['fields'][$name]['nullable'] = true;
            } elseif ($rule instanceof RequestOnly) {
                $rules['fields'][$name]['requestOnly'] = true;
            } elseif ($rule instanceof ResponseOnly) {
                $rules['fields'][$name]['responseOnly'] = true;
            } elseif ($rule instanceof AdditionalProperties) {
                $type = self::typeOf($property);
                if (isset($rules['extra']) || !$type || !\is_a($type, TypedMap::class, true) || !\is_a(static::class, DTO::class, true)) {
                    throw new \LogicException('Declare additional properties on a single typed map.');
                }
                $rules['extra'] = ['field' => $name, 'type' => $type, 'declared' => []];
            }
        }
        if (isset($rules['fields'][$name]['responseOnly'])) {
            unset($rules['required'][$name]);
        }
    }

    protected static function key(string $name): string
    {
        return $name;
    }

    // Assign in the base scope so a parameter may share a name with private storage.
    final protected function assign(string $field, mixed $value): void
    {
        $this->$field = $value;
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
