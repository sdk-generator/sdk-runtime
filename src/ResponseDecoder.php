<?php
declare(strict_types=1);

namespace SDKRuntime;

use Psr\Http\Message\ResponseInterface;
use SDKClient\{ContentType, Response};
use SDKClient\Serializers\{CsvSerializer, JsonSerializer, RawSerializer, XmlSerializer};
use SDKClient\Streaming\ServerSentEvents;
use SDKRuntime\Attributes\Discriminator;
use SDKRuntime\Models\DTO;
use TypedArray\TypedArray;

/** @internal Map the HTTP representation selected for a status to its declared return type. */
final class ResponseDecoder
{
    /** @param string|Discriminator|array<string, string|Discriminator|null>|null $type */
    public static function decode(Response $reply, string|Discriminator|array|null $type): mixed
    {
        $media = null;
        if (is_array($type) && !isset($type['object'], $type['array'])) {
            if (!$reply->allowsBody) {
                // Keep explicit raw responses and ignore unrelated media types on bodyless replies.
                $type += ['*/*' => null];
            }
            $media = $reply->http->getHeaderLine('Content-Type');
            $key = ContentType::select($media, array_keys($type));
            $type = $type[$key];
            $media = $media ?: $key;
        }
        if ($type === ResponseInterface::class) {
            return $reply->http;
        }
        if ($type === null || !$reply->allowsBody) {
            return null;
        }

        $media ??= $reply->http->getHeaderLine('Content-Type') ?: ContentType::JSON;
        $serializer = ContentType::resolve($media);
        if ($type === 'string' && ($serializer === CsvSerializer::class || $serializer === XmlSerializer::class)) {
            $serializer = RawSerializer::class;
        }

        $data = $serializer::deserialize($reply->getBody());
        if (is_array($type)) {
            $type = match (true) {
                is_array($data) => $type['array'],
                $data instanceof \stdClass => $type['object'],
                default => throw new \UnexpectedValueException('Expected an object or an array.'),
            };
        }
        if ($data instanceof \Generator && $type !== 'mixed') {
            return self::records($data, $type, $serializer === ServerSentEvents::class);
        }
        return self::result($data, $type);
    }

    private static function result(mixed $data, string|Discriminator $type): mixed
    {
        if ($type === 'mixed' || $type === get_debug_type($data)) {
            return $data;
        }
        $object = $data instanceof \stdClass || $data instanceof \SimpleXMLElement;
        if ($type instanceof Discriminator) {
            if (!$object) {
                throw new \UnexpectedValueException('Expected an object with a discriminator.');
            }
            $type = $type->resolve($data);
        }
        if ($type === 'float' && is_int($data)) {
            return (float) $data;
        }
        if ($type === 'int' && is_float($data) && (float) (int) $data === $data) {
            return (int) $data;
        }
        if (($object || is_array($data)) && is_a($type, TypedArray::class, true)) {
            return DTO::collection($type, $data);
        }
        if ($object && is_a($type, DTO::class, true)) {
            return $type::hydrate($data);
        }
        if ((is_int($data) || is_string($data)) && is_a($type, \BackedEnum::class, true)) {
            return $type::from($data);
        }
        throw new \UnexpectedValueException("Expected $type, got " . get_debug_type($data));
    }

    /**
     * @param \Generator<int, mixed> $records
     * @return \Generator<int, mixed>
     */
    private static function records(\Generator $records, string|Discriminator $type, bool $events): \Generator
    {
        foreach ($records as $record) {
            if ($events) {
                /** @var \stdClass&object{data: string} $record ServerSentEvents::deserialize() preserves the envelope. */
                $record->item = self::result(JsonSerializer::decode($record->data), $type);
                yield $record;
            } else {
                yield self::result($record, $type);
            }
        }
    }
}
