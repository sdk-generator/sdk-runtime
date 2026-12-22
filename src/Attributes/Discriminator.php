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
    /** @param array<string, class-string<DTO>> $mapping */
    public function __construct(public string $field, public array $mapping) {}

    /** @return class-string<DTO> */
    public function resolve(stdClass|SimpleXMLElement $data): string
    {
        $key = $data->{$this->field} ?? null;
        if ($key instanceof SimpleXMLElement) {
            if (\count($key) !== 1) {
                throw new UnexpectedValueException("Repeated discriminator: $this->field");
            }
            $key = XmlSerializer::scalar($key, null);
        } elseif ($key instanceof BackedEnum) {
            $key = $key->value;
        }
        if (!\is_string($key) && !\is_int($key)) {
            throw new UnexpectedValueException("Invalid discriminator: $this->field");
        }
        return $this->mapping[$key] ?? throw new UnexpectedValueException("Unknown discriminator: $this->field");
    }
}
