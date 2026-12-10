<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime;

/**
 * A form body (`application/x-www-form-urlencoded` or `multipart/form-data`): typed fields that are sent as form fields.
 * Its operation supplies the encoding and serialization rules.
 */
abstract class FormBody extends Model implements \Stringable
{
    /** @var array<string,'multi'|'csv'|'ssv'|'tsv'|'pipes'|'form-object'|'form-object-explode'|'deepObject'|'nested'> */
    protected const array SERIALIZATION = [];
    /** @var list<string> Fields the API returns but never takes: they are not sent. */
    protected const array READ_ONLY_FIELDS = [];

    public function __toString(): string
    {
        return FormSerializer::encode($this, static::SERIALIZATION);
    }

    /** @param mixed ...$fields Named values, or one object containing already typed values. */
    public function __construct(mixed ...$fields)
    {
        if (array_is_list($fields) && count($fields) === 1 && is_object($fields[0])) {
            $fields = get_object_vars($fields[0]);
        }
        foreach ($fields as $name => $value) {
            if (!is_string($name)) {
                throw new \InvalidArgumentException('Form bodies accept named fields or one decoded object.');
            }
            $property = Wire::property($this, $name);
            if ($property === null) {
                throw new \InvalidArgumentException('Unknown property ' . static::class . "::$name.");
            }
            $this->{$property} = $value;
        }
        $this->validateLevel('request');
    }

    protected function fieldsNotIn(string $mode): array
    {
        return static::READ_ONLY_FIELDS;
    }

    /**
     * The fields to send, under their wire names, with nested models, collections and maps as JSON values.
     *
     * @internal Used by the form and multipart serializers; not covered by the backward-compatibility promise.
     * @param bool $multipart Keep uploaded files as they are.
     */
    public function serializeForRequest(bool $multipart = false): object
    {
        return Serializer::fields($this->initializedProperties(), static::READ_ONLY_FIELDS, Wire::names(static::class), 'request', $multipart);
    }
}
