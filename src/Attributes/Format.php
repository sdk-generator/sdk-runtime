<?php
declare(strict_types=1);

namespace SDKRuntime\Attributes;

use Opis\JsonSchema\Format as OpisFormat;
use Opis\JsonSchema\Resolvers\FormatResolver;
use SDKRuntime\Models\Formats;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class Format implements Validator
{
    private string $name;

    public function __construct(string|Formats $format)
    {
        $this->name = $format instanceof Formats ? $format->value : $format;
    }

    public function validate(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return $this->name === 'int32' && \is_int($value) && ($value < -2147483648 || $value > 2147483647)
                ? 'format' : null;
        }
        if ($this->name === 'byte') {
            return \preg_match('~^(?:[A-Za-z0-9+/]{4})*(?:[A-Za-z0-9+/]{2}==|[A-Za-z0-9+/]{3}=)?$~D', $value)
                ? null : 'format';
        }

        /** @var FormatResolver $resolver */
        static $resolver = new FormatResolver();
        $validator = $resolver->resolve($this->name, 'string');
        $valid = match (true) {
            $validator === null => true,
            $validator instanceof OpisFormat => $validator->validate($value),
            default => $validator($value),
        };

        return $valid ? null : 'format';
    }
}
