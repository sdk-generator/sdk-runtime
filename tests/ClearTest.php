<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Tests;

use SDKGenerator\Runtime\Clear;
use SDKGenerator\Runtime\DTO;
use SDKGenerator\Runtime\FormBody;
use SDKGenerator\Runtime\Tests\Fixtures\Address;
use PHPUnit\Framework\TestCase;

/** A field that is a short text or an order to empty it, as `anyOf: [{maxLength: 5}, {enum: [""]}]` is generated. */
final class ClearableCustomer extends DTO
{
    protected const array VALIDATION = ['nickname' => ['maxLength' => 5]];

    public string|Clear $nickname {
        set {
            $this->assigning('nickname', $value);
            $this->nickname = $value;
        }
    }
    public Address|Clear|null $address;
}

final class ClearableCustomerForm extends FormBody
{
    public string|Clear $description;
}

final class ClearTest extends TestCase
{
    public function testClearIsSentAsAnEmptyString(): void
    {
        $customer = new ClearableCustomer();
        $customer->nickname = Clear::Value;
        $customer->address = Clear::Value;
        self::assertSame('{"nickname":"","address":""}', json_encode($customer->jsonSerializeForRequest(), JSON_THROW_ON_ERROR));
    }

    public function testTheRulesOfTheFieldAreNotAboutClear(): void
    {
        $customer = new ClearableCustomer();
        $customer->nickname = Clear::Value;
        self::assertSame(Clear::Value, $customer->nickname);
        $customer->nickname = 'Ann';
        self::assertSame('Ann', $customer->nickname);

        $this->expectException(\UnexpectedValueException::class);
        $customer->nickname = 'Annabelle';
    }

    public function testAnEmptyStringIsReadAsClear(): void
    {
        $customer = new ClearableCustomer((object) ['nickname' => '', 'address' => '']);
        self::assertSame(Clear::Value, $customer->nickname);
        self::assertSame(Clear::Value, $customer->address);
    }

    public function testAnyOtherValueIsReadAsAValueOfTheField(): void
    {
        $customer = new ClearableCustomer((object) ['nickname' => 'Ann', 'address' => (object) ['city' => 'Rome']]);
        self::assertSame('Ann', $customer->nickname);
        self::assertInstanceOf(Address::class, $customer->address);
        self::assertNull((new ClearableCustomer((object) ['nickname' => 'Ann', 'address' => null]))->address);
    }

    public function testAFormSendsClearAsAnEmptyField(): void
    {
        $form = new ClearableCustomerForm();
        $form->description = Clear::Value;
        self::assertSame('description=', \SDKGenerator\Runtime\FormSerializer::encode($form));
    }
}
