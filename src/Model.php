<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime;

use TypedArray\TypedArray;

/**
 * Typed fields and their rules, shared by JSON models (DTO), parameters (Param) and form bodies (FormBody).
 *
 * A model is its public properties: each is called like its field on the wire, or carries its wire name in a `Wire`
 * attribute when that name cannot be a PHP identifier. A value is typed by its property and checked by its `set` hook (see
 * assigning()) when it comes in. How the fields travel (JSON, query string, headers, cookies, form) is the subclass's
 * business.
 */
abstract class Model
{
    /** @var list<string> Field names that must be present. A model that requires none declares nothing. */
    protected const array REQUIRED_FIELDS = [];
    /** @var array<string, array<string, mixed>> Field => rules (see Constraints). */
    protected const array VALIDATION = [];

    /** @var array<class-string, list<string>> Properties whose `set` hook checks their rules (see assigning()). */
    private static array $hooked = [];

    /** While above zero, an answer is being read: no rule runs and an undeclared member is ignored. */
    private static int $tolerant = 0;

    /**
     * Sets one member of a decoded object on the model: the property it names, through its wire name.
     * A generated model overrides this with a `match` that converts the common cases inline, and hands every other
     * member to `parent::assignMember()`, which converts it to the property's type.
     *
     * Generator contract (docs/PUBLIC_API.md, tier 2): generated models call it, so it stays within a major version.
     * Applications do not call it.
     */
    protected function assignMember(string $name, mixed $value): void
    {
        $property = $this->propertyFor($name);
        if ($property !== null) {
            $this->{$property} = Hydrator::hydrateProperty($this, $property, $value, static::class . "::$name");
        } elseif (self::$tolerant === 0) {
            throw new \InvalidArgumentException('Unknown property ' . static::class . "::$name.");
        }
    }

    /** The public property a wire name is read into, or null when the model declares none. */
    protected function propertyFor(string $wireName): ?string
    {
        $property = Wire::property(static::class, $wireName);
        if (!property_exists($this, $property) || (isset(Wire::names(static::class)[$property]) && $property === $wireName)) {
            return null;
        }
        return $property;
    }

    /**
     * Runs $work reading an API's answer: the answer is trusted, so no rule, required field or model check runs
     * (PHP's own type errors and enum `from()` still refuse a value that does not fit), and a property the model does
     * not declare is ignored, so an API that adds a field does not break clients generated before it.
     *
     * @internal Used by the runtime itself; not covered by the backward-compatibility promise.
     * @template T
     * @param \Closure(): T $work
     * @return T
     */
    public static function readingResponse(\Closure $work): mixed
    {
        self::$tolerant++;
        try {
            return $work();
        } finally {
            self::$tolerant--;
        }
    }

    /**
     * Whether an API's answer is being read (see readingResponse()): collections and maps skip their rules then too.
     *
     * @internal Used by the runtime itself; not covered by the backward-compatibility promise.
     */
    public static function isReadingResponse(): bool
    {
        return self::$tolerant > 0;
    }

    /**
     * The properties that hold a value. (`get_object_vars()` is not used: with a `set` hook, PHP reports an
     * uninitialized property as null, and a field that was never set must stay absent.)
     *
     * @internal Used by the runtime itself; not covered by the backward-compatibility promise.
     * @return array<string, mixed>
     */
    public function initializedProperties(): array
    {
        $values = [];
        // An array cast holds initialized properties only; the names of non-public ones start with a NUL byte.
        foreach ((array) $this as $name => $value) {
            if (is_string($name) && $name !== '' && $name[0] !== "\0") {
                $values[$name] = $value;
            }
        }
        return $values;
    }

    /**
     * The properties that hold a value, under their wire names.
     *
     * @internal Used by the runtime itself; not covered by the backward-compatibility promise.
     * @return array<string, mixed>
     */
    public function wireValues(): array
    {
        $values = $this->initializedProperties();
        $names = Wire::names(static::class);
        if ($names === []) {
            return $values;
        }
        $wire = [];
        foreach ($values as $property => $value) {
            $wire[$names[$property] ?? $property] = $value;
        }
        return $wire;
    }

    /** @return array<string, mixed> The fields the model's checks look at: its properties, and what a subclass adds. */
    protected function fields(): array
    {
        return $this->initializedProperties();
    }

    /** @return list<string> Fields left out of the checks in this mode (see DTO: readOnly and writeOnly). */
    protected function fieldsNotIn(string $mode): array
    {
        return [];
    }

    /** Whether a field is an operation parameter, which null never stands for. */
    protected function isParameter(string $field): bool
    {
        return false;
    }

    /** @param array<string, mixed> $defined */
    private function assertRequiredFields(array $defined, string $mode): void
    {
        foreach (static::REQUIRED_FIELDS as $name) {
            if ($mode === 'request' && array_key_exists($name, $defined) && $defined[$name] === null && $this->isParameter($name)) {
                throw new \UnexpectedValueException('Required wire parameter ' . static::class . "::$name cannot be omitted as null.");
            }
            if (!array_key_exists($name, $defined) && !in_array($name, $this->fieldsNotIn($mode), true)) {
                throw new \UnexpectedValueException('Required property ' . static::class . "::$name is absent.");
            }
        }
    }

    /**
     * Checks the whole model on demand: what it requires, every rule, and every model, collection and map inside it.
     * Nothing calls this by itself: a model checks its own level when it is built, and each rule when a value
     * is assigned (see assigning()), so this is for a check you want to make explicitly.
     */
    public function validate(): void
    {
        $this->validateWithMode('neutral');
    }

    /**
     * Checks this model and nothing below it during construction. Sending a model only serializes its values.
     *
     * @internal Used by the runtime itself; not covered by the backward-compatibility promise.
     */
    public function validateLevel(string $mode): void
    {
        $fields = $this->fields();
        $this->assertRequiredFields($fields, $mode);
        $this->checkModelRules($fields, $mode);
        $this->checkFieldRules($fields, $mode, true);
    }

    protected function validateWithMode(string $mode): void
    {
        $fields = $this->fields();
        $this->assertRequiredFields($fields, $mode);
        $this->checkModelRules($fields, $mode);
        $this->checkFieldRules($fields, $mode, false);
        foreach ($fields as $value) {
            if ((is_object($value) && !$value instanceof \UnitEnum) || is_array($value)) {
                self::validateNestedValue($value, $mode);
            }
        }
    }

    /**
     * Rules about the model as a whole. A plain model has none (see DTO).
     *
     * @param array<string, mixed> $fields
     */
    protected function checkModelRules(array $fields, string $mode): void
    {
    }

    /**
     * @param array<string, mixed> $fields
     * @param bool $skipHooked Leave out the properties whose `set` hook already checked their value.
     */
    private function checkFieldRules(array $fields, string $mode, bool $skipHooked): void
    {
        if (static::VALIDATION === []) {
            return;
        }
        $skipped = $this->fieldsNotIn($mode);
        if ($skipHooked) {
            $skipped = array_merge($skipped, self::hookedFields());
        }
        foreach (static::VALIDATION as $field => $rules) {
            if (!property_exists($this, $field)) {
                throw new \LogicException('Validation refers to an unknown field ' . static::class . "::$field.");
            }
            if (!array_key_exists($field, $fields) || ($fields[$field] === null && !$this->rulesApplyToNull($field, $rules)) || in_array($field, $skipped, true)) {
                continue;
            }
            Constraints::validate($fields[$field], $rules, static::class . "::$field", $mode);
        }
    }

    /**
     * The properties of this class that have rules and a `set` hook, worked out once per class.
     *
     * @return list<string>
     */
    private static function hookedFields(): array
    {
        if (isset(self::$hooked[static::class])) {
            return self::$hooked[static::class];
        }
        $names = [];
        if ((new \ReflectionClass(\ReflectionProperty::class))->hasMethod('hasHook')) { // PHP 8.4
            foreach (array_keys(static::VALIDATION) as $field) {
                if (property_exists(static::class, $field) && (new \ReflectionProperty(static::class, $field))->hasHook(\PropertyHookType::Set)) {
                    $names[] = $field;
                }
            }
        }
        return self::$hooked[static::class] = $names;
    }

    /**
     * Checks one value against the rules of its property. The `set` hook of a property that has rules calls it
     * (generated models, PHP 8.4), so a value is checked once, when it is assigned or hydrated.
     *
     * Generator contract (docs/PUBLIC_API.md, tier 2): generated models call it, so it stays within a major version.
     * Applications do not call it.
     */
    final protected function assigning(string $field, mixed $value): void
    {
        $rules = static::VALIDATION[$field] ?? null;
        if ($rules === null || self::$tolerant > 0 || ($value === null && !$this->rulesApplyToNull($field, $rules))) {
            return;
        }
        Constraints::validate($value, $rules, static::class . "::$field", 'neutral');
    }

    /** @param array<string,mixed> $rules */
    private function rulesApplyToNull(string $field, array $rules): bool
    {
        if (!array_key_exists('const', $rules) && !array_key_exists('enum', $rules) && !array_key_exists('schema', $rules) && !array_key_exists('jsonSchema', $rules)) {
            return false;
        }
        return !$this->isParameter($field);
    }

    /**
     * Shared traversal for DTO fields, collection items, map values and unions.
     *
     * @internal Used by the runtime itself; not covered by the backward-compatibility promise.
     */
    public static function validateNestedValue(mixed $value, string $mode): void
    {
        if ($value instanceof DTO || $value instanceof Map) {
            match ($mode) {
                'request' => $value->validateForRequest(),
                'response' => $value->validateForResponse(),
                default => $value->validate(),
            };
        } elseif ($value instanceof self) {
            $value->validate();
        } elseif ($value instanceof AnyOf) {
            $value->validateForMode($mode);
        } elseif ($value instanceof TypedArray || is_array($value)) {
            // A collection checks its own items' type and rules on every write; what is left is what they contain.
            foreach ($value as $item) {
                if (is_object($item) || is_array($item)) {
                    self::validateNestedValue($item, $mode);
                }
            }
        }
    }
}
