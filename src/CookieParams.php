<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime;

/** Cookie parameters serialize to the value of the Cookie header. */
abstract class CookieParams extends Param implements \Stringable
{
    /** @var array<string,'text/plain'> */
    protected const array CONTENT = [];

    public function __toString(): string
    {
        return self::serializeValues($this->toArray(), static::CONTENT);
    }

    /**
     * @param array<string,bool|float|int|string|list<bool|float|int|string>|Model|Map|TypedArray|null> $cookies
     * @param array<array-key,mixed> $content
     * @internal Shared with legacy operation inputs.
     */
    public static function serializeValues(array $cookies, array $content = []): string
    {
        $rawCookies = [];
        foreach ($content as $name => $media) {
            if ($media !== 'text/plain') { throw new \InvalidArgumentException('Cookie content supports only text/plain.'); }
            if (array_key_exists($name, $cookies) && $cookies[$name] !== null) {
                $rawCookies[] = CookieHeader::pair((string) $name, ParameterStyles::content($cookies[$name], $media));
            }
            unset($cookies[$name]);
        }
        return implode('; ', array_filter([implode('; ', $rawCookies), str_replace('&', '; ', QuerySerializer::encode($cookies))], static fn (string $value): bool => $value !== ''));
    }
}
