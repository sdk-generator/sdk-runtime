<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Execution;

use SDKGenerator\Runtime\Model;
use SDKGenerator\Runtime\Map;
use SDKGenerator\Runtime\PathParams;
use SDKGenerator\Runtime\RequestInput;
use TypedArray\TypedArray;

/**
 * Turns what a generated method receives (path values, a body, query, header and cookie parameters) into a RequestInput.
 *
 * @internal Implementation detail: not covered by the backward-compatibility promise (see docs/PUBLIC_API.md).
 */
final class InputBuilder
{
    /**
     * Keep typed inputs intact until request preparation calls their own serializers.
     * @param array<string,scalar|\BackedEnum|list<scalar>|Model|Map|TypedArray<mixed>|\stdClass|null>|PathParams $path
     */
    public static function separate(
        array|PathParams $path,
        mixed $body,
        ?\SDKGenerator\Runtime\QueryParams $query,
        ?\SDKGenerator\Runtime\Headers $headers,
        ?\SDKGenerator\Runtime\CookieParams $cookies,
    ): RequestInput {
        /** @var array<string,scalar|list<scalar>|Model|Map|TypedArray<mixed>|\stdClass|null> $pathValues */
        $pathValues = array_map(self::plain(...), $path instanceof PathParams ? $path->wireValues() : $path);
        $present = $body !== \SDKGenerator\Runtime\Omitted::Value;
        return new RequestInput($pathValues, $query ?? [], $headers ?? [], $present ? $body : null, $present, $cookies);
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
