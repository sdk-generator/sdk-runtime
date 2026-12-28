<?php
declare(strict_types=1);

namespace SDKRuntime\Tests;

use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use SDKRuntime\Attributes\Wire;
use SDKRuntime\Models\DTO;
use SimpleXMLElement;
use UnexpectedValueException;

/** @property object $settlementAmount */
final class DynamicPayment extends DTO
{
    #[Wire('object')]
    public const string KIND = 'payment';

    #[Wire('payment-id')]
    public string $id;

    public DynamicDetails $details;
}

final class DynamicDetails extends DTO
{
    public string $name;
}

final class DynamicPropertiesTest extends TestCase
{
    public function testExtrasArePublicAndEditableOnNewAndHydratedObjects(): void
    {
        $payment = new DynamicPayment();
        $payment->settlementAmount = (object) ['value' => '10.00'];
        self::assertEquals((object) [
            'object' => 'payment',
            'settlementAmount' => $payment->settlementAmount,
        ], $payment->payload());

        $details = (object) ['name' => 'Ana', 'note' => null, 'codes' => [1, 2]];
        $data = (object) [
            'object' => 'payment',
            'payment-id' => 'p1',
            'types' => ['credit', 'debit'],
            'details' => $details,
            'settlementAmount' => $payment->settlementAmount,
        ];
        $copy = DynamicPayment::hydrate($data);
        self::assertInstanceOf(DynamicDetails::class, $copy->details);
        self::assertTrue(property_exists($copy->details, 'note'));
        self::assertSame($payment->settlementAmount, $copy->settlementAmount);
        self::assertEquals($data, $copy->payload());
        self::assertEquals($copy, unserialize(serialize($copy)));
        self::assertEquals($copy, clone $copy);
        unset($copy->settlementAmount);
        self::assertFalse(property_exists($copy->payload(), 'settlementAmount'));
    }

    /** @param array<string, ?string> $input */
    #[TestWith([['id' => null, 'payment-id' => 'p1']])]
    #[TestWith([['payment-id' => 'p1', 'id' => 'p2']])]
    public function testWireNameWinsRegardlessOfInputOrder(array $input): void
    {
        $payment = DynamicPayment::hydrate((object) $input);
        self::assertSame('p1', $payment->id);
    }

    public function testUnmappedXmlFieldsStillFail(): void
    {
        $this->expectException(UnexpectedValueException::class);
        DynamicPayment::hydrate(new SimpleXMLElement('<payment><other>1</other></payment>'));
    }
}
