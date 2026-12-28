<?php

declare(strict_types=1);

namespace SDKRuntime\Tests;

use PHPUnit\Framework\Attributes\{DataProvider, TestWith};
use PHPUnit\Framework\TestCase;
use SDKRuntime\Attributes\{Discriminator, NullableField, Required, Wire};
use SDKRuntime\Models\DTO;
use SDKClient\Serializers\JsonSerializer;
use SDKClient\Serializers\XmlSerializer;
use SimpleXMLElement;
use TypedArray\{IntegerArray, TypedArray, TypedMap};

final class Contact extends DTO
{
    #[Wire('first-name')]
    public string $firstName;
    public IntegerArray $phones;
}

final class Contacts extends TypedArray
{
    protected Contact $type;
}

final class ContactMap extends TypedMap
{
    protected Contact $type;
}

final class LabelMap extends TypedMap
{
    protected string $type;
}

final class Labelled extends DTO
{
    public LabelMap $labels;
}

final class Cat extends DTO
{
    public string $kind;
    public string $name;
}

final class Dog extends DTO
{
    public string $kind;
    public bool $trained;
}

final class Pets extends TypedArray
{
    protected Cat|Dog $type;
}

final class Owner extends DTO
{
    public Contacts $contacts;

    #[Discriminator('kind', ['cat' => Cat::class, 'dog' => Dog::class])]
    public Pets $pets;
}

enum Priority: int
{
    case Normal = 0;
}

final class TypedArrayRoundTripTest extends TestCase
{
    public function testPayloadOnlyRenamesPresentFieldsAndPreservesOrder(): void
    {
        $contact = new class extends DTO {
            #[Wire('second'), NullableField]
            public ?int $first = null;

            #[Required]
            public string $name = 'Ana';

            #[Wire('first')]
            public int $second = 42;

            #[Wire('not-present')]
            public string $absent;
            protected string $internal = 'hidden';
        };

        self::assertSame(['second' => null, 'name' => 'Ana', 'first' => 42], (array) $contact->payload());
        self::assertSame('{}', JsonSerializer::serialize((new DTO())->payload()));
    }

    /** @return iterable<string, array{array-key, array-key}> */
    public static function keys(): iterable
    {
        yield 'list' => [0, 1];
        yield 'named keys' => ['home', 'work'];
        yield 'sparse indices' => [0, 2];
        yield 'mixed keys' => ['01', 7];
    }

    #[DataProvider('keys')]
    public function testNestedKeysSurviveBothDirections(int|string $first, int|string $second): void
    {
        $phones = [$first => 101, $second => 103];
        $json = json_encode([
            'contacts' => [
                $first => ['first-name' => 'Ana', 'phones' => $phones],
                $second => ['first-name' => 'David', 'phones' => []],
            ],
            'pets' => [
                $first => ['kind' => 'cat', 'name' => 'Klaus'],
                $second => ['kind' => 'dog', 'trained' => false],
            ],
        ], JSON_THROW_ON_ERROR);

        $owner = Owner::hydrate(JsonSerializer::decode($json));

        $contact = $owner->contacts[$first];
        self::assertSame('Ana', $contact->firstName);
        self::assertSame($phones, (array) $owner->contacts[$first]->phones);
        self::assertInstanceOf(Cat::class, $owner->pets[$first]);
        self::assertInstanceOf(Dog::class, $owner->pets[$second]);
        self::assertSame($json, JsonSerializer::serialize($owner->payload()));
        self::assertSame($contact, $owner->contacts[$first]);
    }

    public function testRelativePropertyTypesResolveToTheirDeclaringClass(): void
    {
        $template = new class extends DTO {
            public ?self $next;
            public parent $root;
        };
        $document = $template::hydrate(JsonSerializer::decode('{"next":{"next":null},"root":{}}'));
        self::assertInstanceOf($template::class, $document->next);
        self::assertSame(DTO::class, $document->root::class);
    }

    public function testRootCollectionsReuseItemHydrationAndWireNames(): void
    {
        $input = '{"item":{"first-name":"Ana"},"home":{"first-name":"Eva"}}';
        $map = DTO::collection(ContactMap::class, JsonSerializer::decode($input));
        self::assertSame('Ana', $map['item']->firstName);
        self::assertSame($input, JsonSerializer::serialize(DTO::outgoing($map)));

        $xml = XmlSerializer::serialize(DTO::outgoing($map));
        self::assertEquals($map, DTO::collection(ContactMap::class, new SimpleXMLElement($xml)));
        $contacts = DTO::collection(Contacts::class, new SimpleXMLElement($xml));
        self::assertSame('Eva', $contacts[1]->firstName);
    }

    public function testRootCollectionUsesTheProvidedDiscriminator(): void
    {
        $pets = DTO::collection(
            Pets::class,
            JsonSerializer::decode('[{"kind":"dog","trained":true},{"kind":"cat","name":"Klaus"}]'),
            new Discriminator('kind', ['cat' => Cat::class, 'dog' => Dog::class]),
        );
        self::assertInstanceOf(Dog::class, $pets[0]);
        self::assertInstanceOf(Cat::class, $pets[1]);
    }

    public function testXmlMapKeepsKeysIncludingItemAndEmptyMaps(): void
    {
        foreach ([['home' => 'Madrid'], ['item' => 'Ana'], ['item' => 'A', 'work' => 'B'], []] as $labels) {
            $input = new Labelled();
            $input->labels = new LabelMap($labels);
            $xml = XmlSerializer::serialize($input->payload());
            $result = Labelled::hydrate(new SimpleXMLElement($xml));

            self::assertSame($labels, (array) $result->labels);
            self::assertSame($xml, XmlSerializer::serialize($result->payload()));
        }
    }

    #[TestWith(['<labels><home>A</home><home>B</home></labels>'])]
    #[TestWith(['<labels><item>A</item><item>B</item></labels>'])]
    #[TestWith(['<labels/><labels/>'])]
    #[TestWith(['<labels lang="en"/>'])]
    #[TestWith(['<labels>mixed<home>A</home></labels>'])]
    public function testXmlMapRejectsAmbiguousInput(string $fields): void
    {
        $this->expectException(\UnexpectedValueException::class);
        Labelled::hydrate(new SimpleXMLElement("<root>$fields</root>"));
    }

    public function testXmlRoundTripPreservesCollectionsAndDiscriminators(): void
    {
        $owner = Owner::hydrate(new SimpleXMLElement(<<<'XML'
            <owner>
                <contacts><first-name>A &amp; B</first-name><phones>0</phones><phones>42</phones><phones>42</phones></contacts>
                <contacts><first-name>Eva</first-name><phones/></contacts>
                <pets><kind>cat</kind><name>Klaus</name></pets>
                <pets><kind>dog</kind><trained>false</trained></pets>
            </owner>
            XML));

        self::assertSame('A & B', $owner->contacts[0]->firstName);
        self::assertSame([0, 42, 42], (array) $owner->contacts[0]->phones);
        self::assertSame([], (array) $owner->contacts[1]->phones);
        self::assertInstanceOf(Cat::class, $owner->pets[0]);
        self::assertInstanceOf(Dog::class, $owner->pets[1]);
        self::assertFalse($owner->pets[1]->trained);

        $xml = XmlSerializer::serialize($owner->payload());
        self::assertEquals($owner, Owner::hydrate(new SimpleXMLElement($xml)));
    }

    #[TestWith(['<contacts><phones>1x</phones></contacts>'])]
    #[TestWith(['<pets><kind>dog</kind><trained>maybe</trained></pets>'])]
    #[TestWith(['<pets><kind>cat</kind><kind>dog</kind></pets>'])]
    #[TestWith(['<pets><kind>unknown</kind></pets>'])]
    public function testInvalidXmlCollectionItemIsRejected(string $fields): void
    {
        $this->expectException(\UnexpectedValueException::class);
        Owner::hydrate(new SimpleXMLElement("<owner>$fields</owner>"));
    }

    public function testXmlScalarsUseDeclaredTypesWithoutCoercingJson(): void
    {
        $message = new class extends DTO {
            public Priority $priority;
            public float $weight;
        };
        $xml = new SimpleXMLElement('<root><priority>0</priority><weight>1.5</weight></root>');
        $result = $message::hydrate($xml);
        self::assertSame(Priority::Normal, $result->priority);
        self::assertSame(1.5, $result->weight);

        $this->expectException(\TypeError::class);
        $message::hydrate((object) ['priority' => '0']);
    }

    public function testRemovingAnItemDoesNotRenumberTheRest(): void
    {
        $contact = new Contact();
        $contact->phones = new IntegerArray([101, 102, 103]);
        unset($contact->phones[1]);

        $json = JsonSerializer::serialize($contact->payload());

        self::assertSame('{"phones":{"0":101,"2":103}}', $json);
        self::assertSame([0 => 101, 2 => 103], (array) Contact::hydrate(JsonSerializer::decode($json))->phones);
    }

    public function testParentWithoutAttributesKeepsNestedAliasesInBothFormats(): void
    {
        $contact = new Contact();
        $contact->firstName = 'Ana & David';
        $parent = new class extends DTO {
            /** @var array<string, Contacts> */
            public array $people;
        };
        $parent->people = ['home' => new Contacts([$contact])];

        self::assertSame('{"people":{"home":[{"first-name":"Ana & David"}]}}', JsonSerializer::serialize($parent->payload()));
        $xml = new SimpleXMLElement(XmlSerializer::serialize($parent->payload()));
        self::assertSame($contact->firstName, (string) $xml->people->home->item->{'first-name'});
        self::assertSame($contact, $parent->people['home'][0]);
    }

    public function testWireNamesAreLimitedToThePayloadAndHydration(): void
    {
        $contact = new Contact();
        $contact->firstName = 'Ana';

        self::assertSame('{"firstName":"Ana"}', json_encode($contact, JSON_THROW_ON_ERROR));
        self::assertSame(['firstName' => 'Ana'], (array) $contact);
        self::assertSame(['first-name' => 'Ana'], (array) $contact->payload());
        self::assertSame('{"first-name":"Ana"}', JsonSerializer::serialize($contact->payload()));

        $xml = new SimpleXMLElement(XmlSerializer::serialize($contact->payload()));
        self::assertSame('Ana', (string) $xml->{'first-name'});
    }
}
