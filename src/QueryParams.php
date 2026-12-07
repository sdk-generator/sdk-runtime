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
        $parameters = $this->toArray();
        foreach (static::CONTENT as $name => $media) {
            if (isset($parameters[$name])) {
                $parameters[$name] = ParameterStyles::content($parameters[$name], $media);
            }
        }
        return QuerySerializer::encode($parameters, static::SERIALIZATION, PHP_QUERY_RFC3986, static::ALLOW_RESERVED);
    }
}
