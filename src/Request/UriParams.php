<?php
declare(strict_types=1);

namespace SDKRuntime\Request;

use SDKClient\Serializers\FormSerializer;

class UriParams extends Parameters
{
    /** @var list<string> Wire names of path parameters serialized as comma-separated values. */
    protected const array CSV = [];

    /** @param array<string, mixed> $uriParams */
    public function __construct(array $uriParams = [])
    {
        parent::__construct($uriParams);
    }

    protected static function write(array &$data, string $field, mixed $value): void
    {
        $data["{{$field}}"] = in_array($field, static::CSV, true)
            ? (FormSerializer::csv($value) ?? '')
            : rawurlencode(FormSerializer::text($value));
    }

    public static function resolve(string $uri, ?self $params = null): string
    {
        $values = $params?->prepare($params->fields()) ?? [];
        $resolved = $values ? strtr($uri, $values) : $uri;
        if (str_contains($resolved, '{')) {
            throw new \InvalidArgumentException('Unresolved URI parameter.');
        }
        if (str_starts_with($resolved, '//') && !str_starts_with($uri, '//')) {
            throw new \InvalidArgumentException('A path parameter cannot introduce a URI authority.');
        }
        // URI resolution removes dot segments. Only the template may supply them.
        if (str_contains($resolved, '.')) {
            $template = explode('/', $uri);
            $path = substr($resolved, 0, strcspn($resolved, '?#'));
            foreach (explode('/', $path) as $index => $segment) {
                if (($segment === '.' || $segment === '..') && str_contains($template[$index], '{')) {
                    throw new \InvalidArgumentException('A path parameter cannot form a dot segment.');
                }
            }
        }
        return $resolved;
    }

    public function updateUri(string $uri): string
    {
        return self::resolve($uri, $this);
    }

    public function getUriParam(string $key): mixed
    {
        return $this->fields()[$key] ?? null;
    }
}
