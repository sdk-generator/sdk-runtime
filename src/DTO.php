<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime;

/** A JSON model with shared field validation and hydration. */
class DTO extends Model implements \JsonSerializable, \Stringable
{
    public function __construct(?object $json = null)
    {
        if ($json === null) {
            return;
        }

        $this->validateConstructionInput($json);
        foreach (get_object_vars($json) as $key => $value) {
            $this->assignMember((string) $key, $value);
        }
        if (!self::isReadingResponse()) {
            $this->validateLevel('neutral');
        }
    }

    /** Construct through the shared hydrator so a base model can dispatch to a subtype. */
    public static function fromValue(object $json): static
    {
        $result = Hydrator::hydrate($json, static::class, false, static::class);
        if (!$result instanceof static) {
            throw new \LogicException('Hydrator returned an incompatible DTO.');
        }
        return $result;
    }

    public function jsonSerialize(): object
    {
        return $this->serializeValidated('neutral');
    }

    public function toJsonForRequest(): string
    {
        return json_encode($this->jsonSerializeForRequest(), JSON_THROW_ON_ERROR);
    }

    /** @param array<string,'multi'|'csv'|'ssv'|'tsv'|'pipes'|'form-object'|'form-object-explode'|'deepObject'|'nested'> $formats */
    public function toFormForRequest(array $formats = []): string
    {
        return FormSerializer::encode($this, $formats);
    }

    /** @param array<string,array{contentType:?string,filename?:string,json?:bool,nested?:bool}> $parts */
    public function toMultipartForRequest(array $parts): \GuzzleHttp\Psr7\MultipartStream
    {
        return MultipartSerializer::encode($this, $parts);
    }

    public function __toString(): string
    {
        return json_encode($this, JSON_THROW_ON_ERROR);
    }
}
