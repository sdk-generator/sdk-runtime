<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Execution;

use SDKGenerator\Runtime\Model;
use SDKGenerator\Runtime\Map;
use SDKGenerator\Runtime\Operation;
use SDKGenerator\Runtime\RequestInput;
use TypedArray\TypedArray;

/**
 * Turns what a generated method receives (path values, a parameter object, a body) into a RequestInput.
 *
 * @internal Implementation detail: not covered by the backward-compatibility promise (see docs/PUBLIC_API.md).
 */
final class InputBuilder
{
    /**
     * @param array<string, scalar|\BackedEnum|list<scalar>|Model|Map|TypedArray<mixed>|\stdClass|null>|Model $path Path values by name (an enum case stands for its value), or a parameter object that declares them.
     * @param ?Model $parameters Object holding the query, header, cookie and (optionally) body values.
     */
    public static function build(Operation $spec, array|Model $path, ?Model $parameters, mixed $body, bool $bodyPresent): RequestInput
    {
        /** @var array<string, scalar|list<scalar>|Model|Map|TypedArray<mixed>|\stdClass|null> $pathValues */
        $pathValues = $path instanceof Model ? self::operationFields($path)['path'] : array_map(self::plain(...), $path);
        $query = [];
        $headers = [];
        if ($parameters !== null) {
            $fields = self::operationFields($parameters);
            $query = $fields['query'];
            $headers = $fields['header'];
            if ($fields['cookie'] !== []) {
                $headers = RequestParameters::withCookies($headers, $fields['cookie'], $spec->parameterContent['cookie'] ?? []);
            }
            $body = $fields['body'];
            $bodyPresent = $fields['bodyPresent'];
        }
        return new RequestInput($pathValues, $query, $headers, $body, $bodyPresent);
    }

    /**
     * Keep typed inputs intact until request preparation calls their own serializers.
     * @param array<string,scalar|\BackedEnum|list<scalar>|Model|Map|TypedArray<mixed>|\stdClass|null>|Model $path
     */
    public static function separate(
        array|Model $path,
        mixed $body,
        ?\SDKGenerator\Runtime\QueryParams $query,
        ?\SDKGenerator\Runtime\Headers $headers,
        ?\SDKGenerator\Runtime\CookieParams $cookies,
    ): RequestInput {
        /** @var array<string,scalar|list<scalar>|Model|Map|TypedArray<mixed>|\stdClass|null> $pathValues */
        $pathValues = $path instanceof \SDKGenerator\Runtime\Param ? array_map(self::plain(...), $path->wireValues())
            : ($path instanceof Model ? self::operationFields($path)['path'] : array_map(self::plain(...), $path));
        $present = $body !== \SDKGenerator\Runtime\Omitted::Value;
        return new RequestInput($pathValues, $query ?? [], $headers ?? [], $present ? $body : null, $present, $cookies);
    }

    /**
     * Transfer only initialized properties, preserving OpenAPI wire names.
     * Shared runtime Model validation checks required and nested fields.
     *
     * @return array{
     *   path:array<string,bool|float|int|string|list<bool|float|int|string>|Model|Map|TypedArray<mixed>|null>,
     *   query:array<string,bool|float|int|string|list<bool|float|int|string>|Model|Map|TypedArray<mixed>|null>,
     *   header:array<string,bool|float|int|string|list<bool|float|int|string>|Model|Map|TypedArray<mixed>|null>,
     *   cookie:array<string,bool|float|int|string|list<bool|float|int|string>|Model|Map|TypedArray<mixed>|null>,
     *   body:mixed, bodyPresent:bool
     * }
     */
    public static function operationFields(Model $dto): array
    {
        $values = $dto->initializedProperties();
        $bodyValue = $values['body'] ?? null;
        // A query or path parameter may also be named "body"; only an explicit operation body is a payload.
        $hasBody = defined($dto::class . '::OPERATION_BODY') && constant($dto::class . '::OPERATION_BODY') === true;
        $body = $hasBody ? $bodyValue : null;
        $bodyPresent = $hasBody && array_key_exists('body', $values);
        $fields = ['path' => [], 'query' => [], 'header' => [], 'cookie' => []];
        /** @var array<string,array<string,string>> $locations */
        $locations = constant($dto::class . '::OPERATION_FIELDS');
        foreach ($locations as $location => $properties) {
            if (!array_key_exists($location, $fields)) {
                throw new \UnexpectedValueException('Unsupported operation parameter location.');
            }
            foreach ($properties as $wireName => $property) {
                if (!array_key_exists($property, $values)) { continue; }
                $value = self::plain($values[$property]);
                if ($value instanceof Model || $value instanceof Map || $value instanceof TypedArray) {
                    if ($location === 'cookie') { throw new \UnexpectedValueException('Structured cookie parameters are unsupported.'); }
                } elseif (is_array($value)) {
                    if ($location === 'cookie' || !array_is_list($value)) {
                        throw new \UnexpectedValueException("Operation parameter must be a supported scalar list: $wireName");
                    }
                    $items = [];
                    foreach ($value as $item) {
                        if (!is_scalar($item)) { throw new \UnexpectedValueException("Parameter list members must be scalars: $wireName"); }
                        $items[] = $item;
                    }
                    $value = $items;
                } elseif ($value !== null && !is_scalar($value)) {
                    throw new \UnexpectedValueException("Non-scalar operation parameter: $wireName");
                }
                $fields[$location][$wireName] = $value;
            }
        }
        return $fields + ['body' => $body, 'bodyPresent' => $bodyPresent];
    }

    /**
     * A parameter value as it travels: an enum case is its backing value, and so is each one in a list.
     * Anything else is returned as it is, for the serializers to accept or refuse.
     */
    private static function plain(mixed $value): mixed
    {
        if ($value instanceof \BackedEnum) {
            return $value->value;
        }
        if (is_array($value) && array_is_list($value)) {
            return array_map(static fn (mixed $item): mixed => $item instanceof \BackedEnum ? $item->value : $item, $value);
        }
        return $value;
    }
}
