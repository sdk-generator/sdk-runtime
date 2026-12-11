<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Execution;

use SDKGenerator\Runtime\ApiException;
use SDKGenerator\Runtime\Hydrator;
use SDKGenerator\Runtime\JsonHydrator;
use SDKGenerator\Runtime\Operation;
use SDKGenerator\Runtime\Transport\HttpResponse;

/**
 * How a failed response becomes an ApiException. Kept apart from ResponseDecoder so that a call that succeeds
 * never loads it.
 *
 * @internal Implementation detail: not covered by the backward-compatibility promise (see docs/PUBLIC_API.md).
 *
 * @phpstan-import-type Representation from Operation
 */
final class ResponseFailure
{
    /** An ApiException for a non-success response, carrying the decoded error payload when the API documents one. */
    public static function of(Operation $spec, HttpResponse $response, ?string $contentType = null): ApiException
    {
        $declared = $spec->errorResponseFor($response->status, $contentType);
        if ($declared !== null) {
            return self::declaredFailure($spec->label, $response, $declared);
        }
        return new ApiException($response, $spec->label);
    }

    /**
     * @param Representation $declared
     */
    private static function declaredFailure(string $label, HttpResponse $response, array $declared): ApiException
    {
        $payload = null;
        $previous = null;
        if ($declared['type'] !== null) {
            try {
                $media = $declared['mediaType'] ?? 'application/json';
                $encoding = $declared['encoding'] ?? (in_array($media, ['text/plain', 'application/octet-stream'], true) ? 'text' : 'json');
                $payload = match ($encoding) {
                    'text', 'binary' => Hydrator::hydrate($response->body, $declared['type'], false, $label . ' error'),
                    'json' => JsonHydrator::decode($response->body, $declared['type'], $declared['schemaNullable']),
                };
            } catch (\Throwable $exception) {
                $previous = $exception;
                $payload = null;
            }
        }
        return new ApiException($response, $label, $payload, $previous);
    }
}
