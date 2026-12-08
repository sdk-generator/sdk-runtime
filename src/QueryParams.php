<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime;

/** Query parameters with serialization metadata supplied by the generator. */
abstract class QueryParams extends Param implements \Stringable
{
    /** @var array<array-key, 'multi'|'csv'|'ssv'|'tsv'|'pipes'|'deepObject'|'nested'|'form-object'|'form-object-explode'> */
    protected const array SERIALIZATION = [];
    /** @var array<string, 'application/json'|'text/plain'> */
    protected const array CONTENT = [];
    /** @var list<string> */
    protected const array ALLOW_RESERVED = [];

    public function __toString(): string
    {
        return $this->toQueryString();
    }

    /** @param array<string,string> $overrides Security parameters take precedence and use normal percent-encoding. */
    public function toQueryString(array $overrides = []): string
    {
        $parameters = $this->toArray();
        $formats = static::SERIALIZATION;
        foreach ($overrides as $name => $value) {
            $parameters[$name] = $value;
            unset($formats[$name]);
        }
        foreach (static::CONTENT as $name => $media) {
            if (isset($parameters[$name]) && !array_key_exists($name, $overrides)) {
                $parameters[$name] = ParameterStyles::content($parameters[$name], $media);
            }
        }
        return QuerySerializer::encode($parameters, $formats, PHP_QUERY_RFC3986, array_values(array_diff(static::ALLOW_RESERVED, array_keys($overrides))));
    }
}
