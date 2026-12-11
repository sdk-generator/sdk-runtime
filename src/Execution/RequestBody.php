<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Execution;

use SDKGenerator\Runtime\Constraints;
use SDKGenerator\Runtime\DTO;
use SDKGenerator\Runtime\FormBody;
use SDKGenerator\Runtime\Model;
use SDKGenerator\Runtime\FormSerializer;
use SDKGenerator\Runtime\Hydrator;
use SDKGenerator\Runtime\MediaType;
use SDKGenerator\Runtime\MultipartSerializer;
use SDKGenerator\Runtime\Operation;
use SDKGenerator\Runtime\Serializer;

/**
 * Adapts the operation context to the body object's serializer, preserving raw bodies and streams.
 *
 * @internal Implementation detail: not covered by the backward-compatibility promise (see docs/PUBLIC_API.md).
 */
final class RequestBody
{
    /**
     * Resolves presence and representation, then delegates to the owning type or shared native codec.
     *
     * @return array{string|\Psr\Http\Message\StreamInterface|null, ?string} The bytes and the Content-Type header, or nulls when there is no body.
     */
    public static function prepare(Operation $spec, mixed $body, bool $present): array
    {
        $plan = OperationPlan::of($spec);
        $kind = $plan->bodyKind ??= self::bodyKind($spec);
        $body = self::checkedBody($spec, $kind, $body, $present);
        return $present ? self::serializeBody($spec, $kind, $body) : [null, null];
    }

    /**
     * How the request body is carried, decided from the declared media type and body encoding.
     *
     * @return 'json'|'text'|'binary'|'form'|'multipart'
     */
    private static function bodyKind(Operation $spec): string
    {
        $media = $spec->requestMediaType;
        $json = MediaType::isJson($media);
        $baseMedia = strtolower(trim(explode(';', $media, 2)[0]));
        $rawMedia = !$json && !str_contains($baseMedia, '*') && !in_array($baseMedia, ['application/x-www-form-urlencoded', 'multipart/form-data'], true)
            && preg_match("@^[!#$%&'*+.^_`|~a-z0-9-]+/[!#$%&'*+.^_`|~a-z0-9-]+(?:\\s*;[^\\r\\n]*)?$@iD", $media) === 1;
        $encoding = $spec->requestBody['encoding'] ?? 'json';
        $kind = match (true) {
            $json => 'json',
            $encoding === 'text' && $rawMedia => 'text',
            $encoding === 'binary' && $rawMedia => 'binary',
            $media === 'application/x-www-form-urlencoded' => 'form',
            $media === 'multipart/form-data' => 'multipart',
            default => null,
        };
        if ($kind === null
            || ($media !== 'application/x-www-form-urlencoded' && $spec->bodySerialization !== [])
            || ($media !== 'multipart/form-data' && $spec->bodyParts !== [])) {
            throw new \InvalidArgumentException('Unsupported request body media type or serialization metadata.');
        }
        return $kind;
    }

    /** Resolves presence and native input types; an existing model is returned by Hydrator unchanged. */
    private static function checkedBody(Operation $spec, string $kind, mixed $body, bool $bodyPresent): mixed
    {
        if ($spec->requestBody === null) {
            if ($bodyPresent && !$body instanceof Model) {
                throw new \UnexpectedValueException('A body without declared metadata must be a Model.');
            }
            return $body;
        }
        $encoding = $spec->requestBody['encoding'] ?? 'json';
        if (!in_array($kind, ['json', 'text', 'binary'], true) || ($kind === 'json' && $encoding !== 'json')) {
            throw new \InvalidArgumentException('Request body encoding does not match its media type.');
        }
        $rules = $spec->requestBody['rules'] ?? [];
        if ($kind === 'binary' && $rules !== []) {
            throw new \InvalidArgumentException('Binary body constraints are unsupported.');
        }
        if (!$bodyPresent) {
            if ($spec->requestBody['required']) {
                throw new \UnexpectedValueException($spec->label . ' requires a request body.');
            }
            return $body;
        }
        $where = $spec->label . ' body';
        $body = Hydrator::hydrate($body, $spec->requestBody['type'], $spec->requestBody['nullable'], $where);
        // Native inputs can have rules that belong to this operation, such as a root list's uniqueItems.
        if ($rules !== [] && !$body instanceof Model) {
            if ($body === null) {
                $rules = array_intersect_key($rules, ['const' => true, 'enum' => true, 'schema' => true, 'jsonSchema' => true]);
            }
            Constraints::validate($body, $rules, $where, 'request');
        }
        return $body;
    }

    /**
     * Wire bytes of a present body and the Content-Type header that goes with them.
     *
     * @return array{string|\Psr\Http\Message\StreamInterface, string}
     */
    private static function serializeBody(Operation $spec, string $kind, mixed $body): array
    {
        $contentType = $spec->requestMediaType;
        if ($kind === 'text' || $kind === 'binary') {
            if (!is_string($body) && !$body instanceof \Psr\Http\Message\StreamInterface) { throw new \UnexpectedValueException('Raw body must contain bytes.'); }
            return [$body, $contentType];
        }
        if ($kind === 'json') {
            return [$body instanceof \SDKGenerator\Runtime\DTO ? $body->toJsonForRequest()
                : json_encode(Serializer::value($body, 'request'), JSON_THROW_ON_ERROR), $contentType];
        }
        if (!$body instanceof DTO && !$body instanceof FormBody) { throw new \UnexpectedValueException('Form body must be a DTO or a FormBody.'); }
        if ($kind === 'multipart') {
            $multipart = MultipartSerializer::encode($body, $spec->bodyParts);
            return [$multipart, $contentType . '; boundary=' . $multipart->getBoundary()];
        }
        return [$body instanceof \SDKGenerator\Runtime\FormBody ? (string) $body
            : FormSerializer::encode($body, $spec->bodySerialization), $contentType];
    }
}
