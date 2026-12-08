<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Execution;

use SDKGenerator\Runtime\Operation;
use SDKGenerator\Runtime\QueryParams;
use SDKGenerator\Runtime\QuerySerializer;
use SDKGenerator\Runtime\RequestInput;

/**
 * Builds the request of one call from its operation and its values: parameters first, then the body.
 *
 * @internal Implementation detail: not covered by the backward-compatibility promise (see docs/PUBLIC_API.md).
 */
final class RequestBuilder
{
    public static function build(Operation $spec, RequestInput $input): PreparedRequest
    {
        if (strtoupper($spec->method) === 'TRACE' && $input->bodyPresent) {
            throw new \InvalidArgumentException('HTTP TRACE must not contain a request body.');
        }
        $parameters = RequestParameters::prepare($spec, $input);
        // No body to send and no body metadata to check (the case of most GET and DELETE calls): RequestBody, and the
        // media type and serializer classes it loads, are not needed at all.
        [$bytes, $contentType] = !$input->bodyPresent && $spec->requestBody === null && $spec->requestMediaType === 'application/json'
            && $spec->bodySerialization === [] && $spec->bodyParts === []
            ? [null, null]
            : RequestBody::prepare($spec, $input->body, $input->bodyPresent);

        $headers = ['Accept' => ResponseDecoder::accept($spec)] + $parameters['headers'];
        if ($contentType !== null) {
            $headers['Content-Type'] = $contentType;
        }
        return new PreparedRequest($parameters['path'], $parameters['query'], $headers, $bytes);
    }

    /** @param array<string,string> $securityQuery Credentials retain precedence over operation query values. */
    public static function url(Operation $spec, PreparedRequest $request, string $baseUrl, array $securityQuery): string
    {
        if ($request->query instanceof QueryParams) {
            $encodedQuery = $securityQuery === [] ? (string) $request->query : $request->query->toQueryString($securityQuery);
            $url = rtrim($baseUrl, '/') . $request->path;
            return $encodedQuery === '' ? $url : $url . '?' . $encodedQuery;
        }
        if ($securityQuery === [] && $request->query === [] && $spec->queryAllowReserved === []) {
            return rtrim($baseUrl, '/') . $request->path;
        }
        $query = $request->query;
        $path = $request->path;
        $formats = $spec->querySerialization;
        foreach ($securityQuery as $name => $credential) {
            $query[$name] = $credential;
            unset($formats[$name]); // Security query keys keep their existing scalar precedence.
        }
        $allowReserved = array_values(array_diff($spec->queryAllowReserved, array_keys($securityQuery)));
        $encodedQuery = QuerySerializer::encode($query, $formats, allowReserved: $allowReserved);
        $url = rtrim($baseUrl, '/') . $path;
        return $encodedQuery === '' ? $url : $url . '?' . $encodedQuery;
    }

}
