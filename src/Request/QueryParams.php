<?php
declare(strict_types=1);

namespace SDKRuntime\Request;

use SDKClient\Serializers\FormSerializer;

class QueryParams extends Parameters implements \Stringable
{
    /** @var list<string> Wire names of comma-separated lists. */
    protected const array CSV = [];

    /** @param array<string, mixed> $queryParams */
    public function __construct(array $queryParams = [])
    {
        parent::__construct($queryParams);
    }

    /** @return array<array-key, mixed> */
    public function toArray(): array
    {
        return $this->prepare($this->fields());
    }

    public function __toString(): string
    {
        return FormSerializer::query($this->toArray(), static::CSV);
    }

    public function getQueryParam(string $key): mixed
    {
        return $this->fields()[$key] ?? null;
    }
}
