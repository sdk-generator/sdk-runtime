<?php
declare(strict_types=1);

namespace SDKRuntime\Request;

use SDKClient\Serializers\FormSerializer;

class Cookies extends Parameters implements \Stringable
{
    /** @param array<string, mixed> $cookieParams */
    public function __construct(array $cookieParams = [])
    {
        parent::__construct($cookieParams);
    }

    protected static function write(array &$data, string $field, mixed $value): void
    {
        $data[] = rawurlencode($field) . '=' . rawurlencode(FormSerializer::text($value));
    }

    public function __toString(): string
    {
        /** @var list<string> $pairs write() appends encoded name-value pairs. */
        $pairs = $this->prepare($this->fields());
        return implode('; ', $pairs);
    }

    public function getCookieParam(string $key): mixed
    {
        return $this->fields()[$key] ?? null;
    }
}
