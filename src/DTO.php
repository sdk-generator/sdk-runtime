<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime;

/**
 * A JSON model: it is read from JSON and written as JSON.
 *
 * Beyond the typed fields of Model, JSON brings fields that travel in one direction only (readOnly, writeOnly), members the
 * schema does not name (additional properties), a discriminator, rules about the whole object (MODEL_VALIDATION), and the
 * tolerant reading of answers.
 */
class DTO extends Model implements \JsonSerializable, \Stringable
{
    /** @var array<string,mixed> Rules about the whole JSON object. */
    protected const array MODEL_VALIDATION = [];
    /** @var list<string> Fields that are sent in no request. */
    protected const array READ_ONLY_FIELDS = [];
    /** @var list<string> Fields that are present in no response. */
    protected const array WRITE_ONLY_FIELDS = [];
    /** @var array<string, mixed> Rules for the values of undeclared (additional) properties. */
    protected const array ADDITIONAL_PROPERTIES_VALIDATION = [];

    /** @var array<class-string, bool> Whether the class is a subtype that must agree with its discriminator. */
    private static array $discriminated = [];

    public function __construct(?object $json = null)
    {
        if ($json === null) {
            return;
        }

        $this->validateConstructionInput($json);
        foreach (get_object_vars($json) as $key => $value) {
            $this->assignMember((string) $key, $value);
        }
        if (!self::isReadingResponse()) {
            $this->validateLevel('neutral');
        }
    }

    /** Construct through the shared hydrator so a base model can dispatch to a subtype. */
    public static function fromValue(object $json): static
    {
        $result = Hydrator::hydrate($json, static::class, false, static::class);
        if (!$result instanceof static) {
            throw new \LogicException('Hydrator returned an incompatible DTO.');
        }
        return $result;
    }

    /** Check raw constructor data before hydration can convert its representation. */
    protected function validateConstructionInput(object $json): void
    {
        if (!self::isReadingResponse() && array_key_exists('jsonSchema', static::MODEL_VALIDATION)) {
            Constraints::validate(SchemaValidator::snapshot($json), ['jsonSchema' => static::MODEL_VALIDATION['jsonSchema']], static::class);
        }
    }

    /** A member the model does not declare is an additional property, when the schema allows them. */
    protected function assignMember(string $name, mixed $value): void
    {
        if ($this->propertyFor($name) !== null) {
            parent::assignMember($name, $value);
        } elseif (!self::isReadingResponse() || defined(static::class . '::ADDITIONAL_PROPERTIES_TYPE')) {
            AdditionalPropertyStore::put($this, $name, $this->hydrateAdditional($value, static::class . "::$name"));
        }
    }

    private function hydrateAdditional(mixed $value, string $where): mixed
    {
        if (!defined(static::class . '::ADDITIONAL_PROPERTIES_TYPE')) {
            throw new \InvalidArgumentException("Unknown JSON property $where.");
        }
        $type = constant(static::class . '::ADDITIONAL_PROPERTIES_TYPE');
        $nullable = constant(static::class . '::ADDITIONAL_PROPERTIES_NULLABLE');
        if (!is_string($type) || !is_bool($nullable)) {
            throw new \LogicException(static::class . ' declares malformed additional-properties metadata.');
        }
        return Hydrator::hydrate($value, $type, $nullable, $where);
    }

    public function setAdditionalProperty(string $name, mixed $value): void
    {
        if ($this->propertyFor($name) !== null || property_exists($this, $name)) {
            throw new \InvalidArgumentException('Property ' . static::class . "::$name is declared; assign it directly.");
        }
        if (!defined(static::class . '::ADDITIONAL_PROPERTIES_TYPE')) {
            throw new \InvalidArgumentException('Additional properties are not allowed by ' . static::class . '.');
        }
        $where = static::class . "::$name";
        $converted = $this->hydrateAdditional($value, $where);
        Constraints::validate($converted, static::ADDITIONAL_PROPERTIES_VALIDATION, $where);
        AdditionalPropertyStore::put($this, $name, $converted);
    }

    public function getAdditionalProperty(string $name): mixed
    {
        return AdditionalPropertyStore::all($this)[$name] ?? null;
    }

    /** @return array<string, mixed> */
    public function additionalProperties(): array
    {
        return AdditionalPropertyStore::all($this);
    }

    protected function fields(): array
    {
        $declared = $this->initializedProperties();
        $additional = AdditionalPropertyStore::all($this);
        return $additional === [] ? $declared : array_replace($declared, $additional);
    }

    /**
     * A field marked readOnly or writeOnly is checked only in the direction it travels; while building a model, whose
     * direction is not known yet, neither is required.
     */
    protected function fieldsNotIn(string $mode): array
    {
        return match ($mode) {
            'request' => static::READ_ONLY_FIELDS,
            'response' => static::WRITE_ONLY_FIELDS,
            default => array_merge(static::READ_ONLY_FIELDS, static::WRITE_ONLY_FIELDS),
        };
    }

    /** Legacy operation inputs (`Requests`) declare where each of their parameters travels. */
    protected function isParameter(string $field): bool
    {
        if (!defined(static::class . '::OPERATION_FIELDS')) {
            return false;
        }
        /** @var array<string, array<string, string>> $locations */
        $locations = constant(static::class . '::OPERATION_FIELDS');
        foreach ($locations as $names) {
            if (in_array($field, $names, true)) {
                return true;
            }
        }
        return false;
    }

    public function validateForRequest(): void
    {
        $this->validateWithMode('request');
    }

    public function validateForResponse(): void
    {
        $this->validateWithMode('response');
    }

    protected function checkModelRules(array $fields, string $mode): void
    {
        if (static::MODEL_VALIDATION !== []) {
            Constraints::validate($this->serializeValidated($mode), static::MODEL_VALIDATION, static::class, $mode);
        }
        if (self::$discriminated[static::class] ??= defined(static::class . '::DISCRIMINATOR_BASE') && constant(static::class . '::DISCRIMINATOR_BASE') !== static::class) {
            /** @var string $property */
            $property = constant(static::class . '::DISCRIMINATOR_PROPERTY');
            /** @var array<string, class-string> $mapping */
            $mapping = constant(static::class . '::DISCRIMINATOR_MAPPING');
            $json = Serializer::fields($fields, [], Wire::names(static::class), 'neutral');
            $selected = Discriminator::select($json, $property, $mapping, static::class);
            if (!$this instanceof $selected) {
                throw new \UnexpectedValueException('Discriminator disagrees with the hydrated class at ' . static::class . '.');
            }
        }
        if (static::ADDITIONAL_PROPERTIES_VALIDATION !== []) {
            foreach (AdditionalPropertyStore::all($this) as $name => $value) {
                Constraints::validate($value, static::ADDITIONAL_PROPERTIES_VALIDATION, static::class . "::$name", $mode);
            }
        }
    }

    public function jsonSerializeForRequest(): object
    {
        return $this->serializeValidated('request');
    }

    public function jsonSerializeForResponse(): object
    {
        return $this->serializeValidated('response');
    }

    /** @internal Called by Serializer after the owning model has been validated. */
    public function serializeValidated(string $mode): object
    {
        $excluded = $mode === 'request' ? static::READ_ONLY_FIELDS : static::WRITE_ONLY_FIELDS;
        return Serializer::fields($this->fields(), $excluded, Wire::names(static::class), $mode);
    }

    /** @internal Multipart fields preserve direct PSR uploads, which are not JSON values. */
    public function multipartSerializeForRequest(): object
    {
        return Serializer::fields($this->fields(), static::READ_ONLY_FIELDS, Wire::names(static::class), 'request', true);
    }

    public function jsonSerialize(): object
    {
        return $this->serializeValidated('neutral');
    }

    public function toJsonForRequest(): string
    {
        return json_encode($this->jsonSerializeForRequest(), JSON_THROW_ON_ERROR);
    }

    public function __toString(): string
    {
        return json_encode($this, JSON_THROW_ON_ERROR);
    }
}
