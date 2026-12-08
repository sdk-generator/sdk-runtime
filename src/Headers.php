<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime;

/** Header parameters own their PSR-7 map of wire names and string values. */
abstract class Headers extends Param implements \Stringable
{
    /** @var array<array-key,'csv'|'ssv'|'tsv'|'pipes'|'object'|'object-explode'> */
    protected const array SERIALIZATION = [];
    /** @var array<array-key,'application/json'|'text/plain'> */
    protected const array CONTENT = [];

    /** @return array<string,string> */
    public function toArray(): array
    {
        return self::serializeValues(parent::toArray(), static::SERIALIZATION, static::CONTENT);
    }

    public function __toString(): string
    {
        $lines = [];
        foreach ($this->toArray() as $name => $value) { $lines[] = $name . ': ' . $value; }
        return implode("\r\n", $lines);
    }

    /**
     * @param array<string, scalar|list<scalar>|Model|Map|TypedArray|\stdClass|null> $values
     * @param array<array-key,'csv'|'ssv'|'tsv'|'pipes'|'object'|'object-explode'> $formats
     * @param array<array-key,'application/json'|'text/plain'> $content
     * @internal Shared with legacy operation inputs.
     * @return array<string, string> Parameters that carry a value, as they appear on the wire.
     */
    public static function serializeValues(array $values, array $formats = [], array $content = []): array
    {
        foreach ($content as $name => $media) {
            if (isset($values[$name])) { $values[$name] = ParameterStyles::content($values[$name], $media, true); }
        }
        $result = [];
        foreach ($values as $name => $value) {
            if ($value !== null) {
                if (isset($formats[$name])) {
                    $result[$name] = ParameterStyles::simple($value, (string) $name, $formats[$name], header: true);
                } elseif (is_array($value) || is_object($value)) {
                    throw new \UnexpectedValueException("Structured header parameter $name requires serialization metadata.");
                } else {
                    $result[$name] = ParameterValues::scalar($value);
                }
            }
        }
        return $result;
    }

}
