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

    /** @param list<array<string, list<string>>>|null $requirements Operation-local scopes using the same wire names as the URI. */
    public static function resolve(string $uri, ?self $params = null, ?array &$requirements = null): string
    {
        /** @var array<string, string> $values Encoded substitutions emitted by write(). */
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
        if ($requirements && $values) {
            // Expand only the scope values. Literal percent escapes in the scope must survive.
            $raw = null;
            array_walk_recursive($requirements, static function (string &$scope) use ($values, &$raw): void {
                if (str_contains($scope, '{')) {
                    $raw ??= array_map(rawurldecode(...), $values);
                    $scope = strtr($scope, $raw);
                }
            });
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
