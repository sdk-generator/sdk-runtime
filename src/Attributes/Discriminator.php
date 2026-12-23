<?php
declare(strict_types=1);

namespace SDKRuntime\Attributes;

use BackedEnum;
use SDKClient\Serializers\XmlSerializer;
use SDKRuntime\Models\DTO;
use SimpleXMLElement;
use stdClass;
use UnexpectedValueException;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class Discriminator implements Rule
{
    /**
     * @param array<array-key, class-string<DTO>|self> $mapping Use 'true' and 'false' for boolean tags.
     * @param class-string<DTO>|null $whenMissing
     */
    public function __construct(public string $field, public array $mapping, public ?string $whenMissing = null) {}

    /** @return class-string<DTO> */
    public function resolve(stdClass|SimpleXMLElement $data): string
    {
        $key = $data->{$this->field} ?? null;
        if ($key === null && $this->whenMissing !== null && !\property_exists($data, $this->field)) {
            return $this->whenMissing;
        }
        if ($key instanceof SimpleXMLElement) {
            if (\count($key) !== 1) {
                throw new UnexpectedValueException("Repeated discriminator: $this->field");
            }
            $key = XmlSerializer::scalar($key, null);
        } elseif ($key instanceof BackedEnum) {
            $key = $key->value;
        } elseif (\is_bool($key)) {
            $key = $key ? 'true' : 'false';
        }
        if (!\is_string($key) && !\is_int($key)) {
            throw new UnexpectedValueException("Invalid discriminator: $this->field");
        }
        $target = $this->mapping[$key] ?? throw new UnexpectedValueException("Unknown discriminator: $this->field");
        return $target instanceof self ? $target->resolve($data) : $target;
    }
}
