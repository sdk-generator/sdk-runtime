<?php
declare(strict_types=1);

namespace SDKRuntime\Request;

use BackedEnum;
use Psr\Http\Message\ResponseInterface;
use SDKClient\Serializers\FormSerializer;
use SDKRuntime\Models\{Model, ValidationException};

/**
 * @phpstan-import-type Rules from Model
 * @phpstan-consistent-constructor
 */
class Headers extends Parameters implements \Stringable
{
    /** @param array<string, mixed> $headers */
    public function __construct(array $headers = [])
    {
        parent::__construct($headers);
    }

    /** @param Rules $rules */
    protected static function inspectField(\ReflectionProperty $property, array &$rules): void
    {
        parent::inspectField($property, $rules);
        $type = $property->getType();
        if ($type === null) {
            return;
        }

        $names = [];
        foreach ($type instanceof \ReflectionUnionType ? $type->getTypes() : [$type] as $part) {
            $name = $part instanceof \ReflectionNamedType ? $part->getName() : (string) $part;
            if ($name === 'string' || $name === 'mixed') {
                return;
            }
            $names[] = $name;
        }
        $rules['fields'][$property->name]['types'] = $names;
    }

    protected static function key(string $name): string
    {
        return strtolower($name);
    }

    /**
     * @param array<string, string> $defaults
     * @return array<string, string>
     */
    public function toArray(array $defaults = []): array
    {
        $rules = self::rules();
        $fields = $this->fields();
        if ($defaults && $rules) {
            $fields = self::read($defaults, $rules, $fields);
        }
        /** @var array<string, string> $headers write() emits one string per header name. */
        $headers = $this->prepare($fields, $rules);
        return $headers;
    }

    /** Read only declared headers. The original response retains all header lines. */
    final public static function fromResponse(ResponseInterface $response): static
    {
        $headers = new static();
        foreach (self::read($response->getHeaders(), self::rules()) as $field => $value) {
            $headers->assign((string) $field, $value);
        }
        return $headers;
    }

    /**
     * @param array<array-key, string|string[]> $headers
     * @param Rules $rules
     * @param array<array-key, mixed> $fields
     * @return array<array-key, mixed>
     */
    private static function read(array $headers, array $rules, array $fields = []): array
    {
        $headers = array_change_key_case($headers);
        foreach ($rules['fields'] ?? [] as $field => $rule) {
            if (isset($fields[$field])) {
                continue;
            }

            $value = $headers[self::key($rule['wire'] ?? $field)] ?? null;
            if ($value === null) {
                continue;
            }
            if (is_array($value)) {
                if (count($value) !== 1) {
                    throw new ValidationException(static::class, $field, 'singleValue');
                }
                $value = $value[0];
            }
            $fields[$field] = isset($rule['types'])
                ? self::parse($value, $rule['types']) ?? throw new ValidationException(static::class, $field, 'type')
                : $value;
        }
        return $fields;
    }

    /** @param list<string> $types */
    private static function parse(string $value, array $types): int|float|bool|BackedEnum|null
    {
        foreach ($types as $type) {
            $parsed = match ($type) {
                'int' => filter_var($value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE),
                'float' => filter_var($value, FILTER_VALIDATE_FLOAT, FILTER_NULL_ON_FAILURE),
                'bool', 'true', 'false' => match (strtolower($value)) {
                    '1', 'true' => $type !== 'false' ? true : null,
                    '0', 'false' => $type !== 'true' ? false : null,
                    default => null,
                },
                default => is_a($type, BackedEnum::class, true)
                    ? array_find($type::cases(), static fn(BackedEnum $case) => (string) $case->value === $value)
                    : null,
            };
            if ($parsed !== null) {
                return $parsed;
            }
        }
        return null;
    }

    protected static function write(array &$data, string $field, mixed $value): void
    {
        $data[$field] = FormSerializer::text($value);
    }

    public function __toString(): string
    {
        $lines = [];
        foreach ($this->toArray() as $name => $value) {
            $lines[] = "$name: $value";
        }
        return implode("\r\n", $lines);
    }

    public function getHeader(string $key): ?string
    {
        $rules = self::rules()['fields'] ?? [];
        foreach ($this->fields() as $field => $value) {
            if (!str_starts_with((string) $field, "\0") && strcasecmp($rules[$field]['wire'] ?? (string) $field, $key) === 0) {
                return $value === null ? null : FormSerializer::text($value);
            }
        }
        return null;
    }
}
