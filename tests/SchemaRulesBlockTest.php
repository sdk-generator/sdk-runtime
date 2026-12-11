<?php
declare(strict_types=1);
namespace SDKGenerator\Runtime\Tests;

use SDKGenerator\Runtime\Constraints;
use SDKGenerator\Runtime\DTO;
use SDKGenerator\Runtime\JsonHydrator;
use SDKGenerator\Runtime\Map;
use TypedArray\TypedArray;
use PHPUnit\Framework\TestCase;

final class ResponseCodes extends TypedArray
{
    protected string $expected_type = 'integer';
    protected array $item_rules = ['minimum' => 1];
    protected array $array_rules = ['uniqueItems' => true];
}

final class SchemaRulesBlockTest extends TestCase {
    public function testNumericLimitsDecimalMultiplesAndJsonEquality(): void {
        foreach ([[0.3, ['multipleOf' => 0.1]], [-0.3, ['multipleOf' => 0.1]], [0, ['multipleOf' => 0.1]],
            [2, ['exclusiveMinimum' => 1, 'exclusiveMaximum' => 3]], [1.0, ['const' => 1]], [null, ['const' => null]],
            [[false, 0, '0'], ['uniqueItems' => true]], [(object) ['a' => 1], ['minProperties' => 1, 'maxProperties' => 1]]] as [$value, $rules]) {
            Constraints::validate($value, $rules, 'valid'); self::assertTrue(true);
        }
        foreach ([[0.31, ['multipleOf' => 0.1]], [1, ['exclusiveMinimum' => 1]], [3, ['exclusiveMaximum' => 3]], [null, ['const' => 1]],
            [[1, 1.0], ['uniqueItems' => true]], [[(object) ['a' => 1, 'b' => 2], (object) ['b' => 2, 'a' => 1.0]], ['uniqueItems' => true]],
            [(object) [], ['minProperties' => 1]], [(object) ['a' => 1, 'b' => 2], ['maxProperties' => 1]]] as [$value, $rules]) {
            try { Constraints::validate($value, $rules, 'invalid'); self::fail('Invalid JSON schema value accepted.'); }
            catch (\UnexpectedValueException) { self::assertTrue(true); }
        }
    }
    public function testModelCountsFollowWireDirectionAndNullableConstIsNotSkipped(): void {
        $dto = new class((object) ['id' => 1]) extends DTO {
            protected const array MODEL_VALIDATION = ['minProperties' => 1, 'maxProperties' => 1];
            protected const array READ_ONLY_FIELDS = ['id'];
            public int $id;
        };
        $dto->validateForResponse();
        try { $dto->validateForRequest(); self::fail('ReadOnly field satisfied request property count.'); }
        catch (\UnexpectedValueException) { self::assertTrue(true); }
        $dto = new class((object) ['value' => 7]) extends DTO {
            protected const array VALIDATION = ['value' => ['const' => 7]];
            public ?int $value;
        };
        $dto->value = null;
        $this->expectException(\UnexpectedValueException::class); $dto->validate();
    }
    public function testCollectionAndMapConstraintsAreRecheckedAfterMutations(): void {
        $values = new class([1, 2]) extends TypedArray {
            protected string $expected_type = 'integer';
            protected array $array_rules = ['minItems' => 2, 'uniqueItems' => true];
        };
        try { $values[] = 1; self::fail('Duplicate collection mutation accepted.'); }
        catch (\TypedArray\RuleViolation) { self::assertSame([1, 2], $values->toArray()); }
        $map = new class((object) ['first' => 1]) extends Map {
            protected const string VALUE_TYPE = 'int';
            protected const array MAP_VALIDATION = ['minProperties' => 1, 'maxProperties' => 2];
        };
        unset($map['first']);
        try { $map->jsonSerialize(); self::fail('Map mutation escaped property count validation.'); }
        catch (\UnexpectedValueException) { self::assertTrue(true); }
    }
    public function testTypedCollectionsAreCheckedByExplicitResponseValidation(): void
    {
        $class = (new class extends DTO {
            public ResponseCodes $codes;
        })::class;

        $valid = JsonHydrator::decode('{"codes":[1,2]}', $class);
        $valid->validateForResponse();

        foreach ([[1, 1], [0, 1]] as $items) {
            $response = JsonHydrator::decode(json_encode(['codes' => $items], JSON_THROW_ON_ERROR), $class);
            self::assertSame($items, $response->codes->toArray());
            try {
                $response->validateForResponse();
                self::fail('A collection read from the response bypassed explicit validation.');
            } catch (\TypedArray\RuleViolation) {
                self::assertSame($items, $response->codes->toArray());
            }
        }
    }

    public function testInheritedArrayObjectMutationsCannotBypassItemRules(): void {
        $values = new class([2, 4]) extends TypedArray {
            protected string $expected_type = 'integer';
            protected array $item_rules = ['multipleOf' => 2];
        };
        $this->expectException(\TypedArray\RuleViolation::class);
        $values->exchangeArray([3]);
    }
    public function testTheRulesOfAScalarResponseAreNotAppliedTheAnswerIsTrusted(): void {
        foreach ([false, true] as $statusMap) {
            $client = new class(\SDKGenerator\Runtime\Tests\Support\Cfg::make('https://example.test', transport: new \SDKGenerator\Runtime\Tests\Fixtures\FakeTransport(new \SDKGenerator\Runtime\Transport\HttpResponse(200, '0.31')))) extends \SDKGenerator\Runtime\ApiClient {
                public function fetch(bool $statusMap): mixed {
                    return $this->executeOperation(['method' => 'GET', 'path' => '/', 'responseType' => 'float'] + ($statusMap
                        ? ['responseTypes' => [200 => ['type' => 'float', 'schemaNullable' => false, 'rules' => ['multipleOf' => 0.1]]]]
                        : ['responseValidation' => ['multipleOf' => 0.1]]));
                }
            };
            self::assertSame(0.31, $client->fetch($statusMap));
        }
    }
    public function testUnicodeLengthAlreadyCountsCodePointsRatherThanBytes(): void {
        foreach (['ñ', '😀', "\n"] as $value) { Constraints::validate($value, ['minLength' => 1, 'maxLength' => 1], 'unicode'); self::assertTrue(true); }
        $this->expectException(\UnexpectedValueException::class);
        Constraints::validate("e\u{0301}", ['maxLength' => 1], 'combining-code-points');
    }
}
