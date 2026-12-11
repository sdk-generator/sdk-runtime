<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime;

use TypedArray\TypedArray;

/**
 * The values of one call, already split by where they travel: path, query string, headers and body.
 * Generated code rarely builds one: it passes parameter objects to the execute methods, which build it.
 *
 * Without `$bodyPresent` a body counts as present when it is not null; pass it to tell an omitted body from
 * an explicit JSON `null`.
 */
final readonly class RequestInput
{
    public bool $bodyPresent;

    /**
     * @param array<string, scalar|list<scalar>|Model|Map|TypedArray<mixed>|\stdClass|null> $path
     * @param QueryParams|array<string, scalar|list<scalar>|Model|Map|TypedArray<mixed>|\stdClass|null> $query
     * @param Headers|array<string, scalar|list<scalar>|Model|Map|TypedArray<mixed>|\stdClass|null> $headers
     */
    public function __construct(
        public array $path = [],
        public array|QueryParams $query = [],
        public array|Headers $headers = [],
        public mixed $body = null,
        ?bool $bodyPresent = null,
        public ?CookieParams $cookies = null,
    ) {
        $this->bodyPresent = $bodyPresent ?? $body !== null;
    }
}
