<?php
declare(strict_types=1);

namespace SDKRuntime\Tests;

use PHPUnit\Framework\TestCase;
use SDKRuntime\Attributes\{Discriminator, Wire};
use SDKRuntime\Models\{DTO, ValidationException};
use SimpleXMLElement;
use TypedArray\{TypedCollection, TypedMap};
use UnexpectedValueException;

/** @property string $object */
final class WireCard extends DTO
{
    #[Wire('object')]
    public const string KIND = 'card';
    public const string INTERNAL = 'private metadata';
    public string $id;
}

final class WireBank extends DTO
{
    #[Wire('object')]
    public const string KIND = 'bank';
}

final class WireAccount extends DTO
{
    #[Discriminator('object')]
    public WireCard|WireBank|string $source;
}

final class WireSources extends TypedMap
{
    #[Discriminator('object')]
    protected WireCard|WireBank $type;
}

final class WireDeleted extends DTO
{
    #[Wire('object')]
    public const string KIND = 'card';
    #[Wire('deleted')]
    public const bool DELETED = true;
    #[Wire('api-version')]
    public const int VERSION = 2;
}

final class WireActive extends DTO
{
    #[Wire('active')]
    public const bool ACTIVE = true;
}

final class WireInactive extends DTO
{
    #[Wire('active')]
    public const bool ACTIVE = false;
}

final class WireSwitch extends DTO
{
    #[Discriminator('active')]
    public WireActive|WireInactive $state;
}

final class WireAmbiguous extends DTO
{
    #[Discriminator('object')]
    public WireCard|WireDeleted $card;
}

final class WireXMLRecord extends DTO
{
    #[Wire('item')]
    public const string TYPE = 'fixed';
}

final class WireXMLList extends TypedCollection
{
    protected WireXMLRecord $type;
}

final class WireXMLWrapper extends DTO
{
    public WireXMLList $rows;
}

final class WireConstantsTest extends TestCase
{
    public function testPayloadBeforeHydrationAndPartialResponses(): void
    {
        $account = new WireAccount();
        $account->source = new WireCard();
        $payload = $account->payload();
        self::assertInstanceOf(\stdClass::class, $payload);
        self::assertEquals((object) ['object' => 'card'], $payload->source);
        $decoded = WireAccount::hydrate($payload);
        self::assertInstanceOf(WireCard::class, $decoded->source);
        self::assertSame('id-1', WireAccount::hydrate((object) ['source' => 'id-1'])->source);
        self::assertInstanceOf(WireBank::class, WireAccount::hydrate((object) ['source' => (object) ['object' => 'bank']])->source);
    }

    public function testMapKeepsKeysAndValues(): void
    {
        $map = DTO::collection(WireSources::class, (object) [
            'a' => (object) ['object' => 'bank'], 'b' => (object) ['object' => 'card'],
        ]);
        self::assertInstanceOf(WireBank::class, $map['a']);
        self::assertInstanceOf(WireCard::class, $map['b']);
    }

    public function testDynamicFieldsCannotOverrideAWireConstant(): void
    {
        $dto = new WireCard();
        $dto->object = 'alternate';
        self::assertEquals((object) ['object' => 'card'], $dto->payload());
    }

    public function testFixedFieldsAreNotExtras(): void
    {
        $raw = (object) ['api-version' => 2, 'deleted' => true, 'object' => 'card', 'name' => 'Ana'];
        $deleted = WireDeleted::hydrate($raw);
        self::assertSame(['name' => 'Ana'], (array) $deleted);
        self::assertEquals($raw, $deleted->payload());
    }

    public function testMatchingValuesOfWrongTypeAreRejected(): void
    {
        $this->expectException(ValidationException::class);
        WireDeleted::hydrate((object) ['api-version' => '2']);
    }

    public function testAmbiguityRequiresExplicitMapping(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Ambiguous discriminator');
        WireAmbiguous::hydrate((object) ['card' => (object) ['object' => 'card']]);
    }

    public function testXmlReadsTypedLiteralsAndUnions(): void
    {
        $d = WireDeleted::hydrate(new SimpleXMLElement('<r><object>card</object><api-version>2</api-version><deleted>1</deleted></r>'));
        $payload = (array) $d->payload();
        self::assertSame(2, $payload['api-version']);
        self::assertTrue($payload['deleted']);
        self::assertSame('card', $payload['object']);
        $a = WireAccount::hydrate(new SimpleXMLElement('<r><source><object>card</object><id>22</id></source></r>'));
        self::assertInstanceOf(WireCard::class, $a->source);
        self::assertSame('22', $a->source->id);
    }

    public function testBooleanTagsRoundTripInXmlAndJson(): void
    {
        foreach ([new WireActive(), new WireInactive()] as $state) {
            $dto = new WireSwitch();
            $dto->state = $state;
            $payload = $dto->payload();
            self::assertInstanceOf(\stdClass::class, $payload);
            self::assertInstanceOf($state::class, WireSwitch::hydrate($payload)->state);
            $xml = \SDKClient\Serializers\XmlSerializer::serialize($payload);
            self::assertInstanceOf($state::class, WireSwitch::hydrate(new SimpleXMLElement($xml))->state);
        }
    }

    public function testDuplicateXmlLiteralsAreRejected(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Repeated field');
        WireCard::hydrate(new SimpleXMLElement('<r><object>card</object><object>card</object></r>'));
    }

    public function testXmlItemConstantCannotBeConfusedWithAListWrapper(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Ambiguous XML wrapper');
        WireXMLWrapper::hydrate(new SimpleXMLElement('<r><rows><item>fixed</item></rows></r>'));
    }
}
