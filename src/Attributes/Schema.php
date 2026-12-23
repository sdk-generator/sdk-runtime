<?php
declare(strict_types=1);

namespace SDKRuntime\Attributes;

use Opis\JsonSchema\Parsers\SchemaParser;
use Opis\JsonSchema\{SchemaLoader, Validator as SchemaValidator};

/** Additional checks on the final wire object. Only load the schema engine when sending. */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class Schema implements Validator
{
    private \stdClass|bool $definition;

    public function __construct(string $json)
    {
        $definition = \json_decode($json, flags: JSON_THROW_ON_ERROR);
        if (!$definition instanceof \stdClass && !\is_bool($definition)) {
            throw new \TypeError('A JSON schema must be an object or boolean.');
        }
        $this->definition = $definition;
    }

    public function validate(mixed $value): ?string
    {
        /** @var SchemaValidator $validator */
        static $validator = new SchemaValidator(new SchemaLoader(new SchemaParser(options: [
            'allowDefaults' => false, 'allowFormats' => false,
            'allowFilters' => false, 'allowMappers' => false, 'allowTemplates' => false,
            'allowGlobals' => false, 'allowSlots' => false, 'allowKeywordValidators' => false,
            'allowPragmas' => false, 'allowDataKeyword' => false,
        ])));
        return $validator->dataValidation($value, $this->definition)?->keyword();
    }
}
