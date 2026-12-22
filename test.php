<?php

use SDKRuntime\Attributes\{Discriminator, Format, Length, NullableField, Range, Required, Wire};
use SDKRuntime\Connector;
use SDKRuntime\Models\DTO;
use SDKRuntime\Request\Headers;
use SDKClient\Methods;
use SDKClient\Serializers\JsonSerializer;
use TypedArray\IntegerArray;
use TypedArray\TypedArray;

require_once __DIR__ . '/vendor/autoload.php';

class Pet extends DTO
{
    public string $name;
    public string $type;
    public int $age;
    public string $kind;
}

class Cat extends Pet
{
    public bool $declawed;
}

class Dog extends Pet
{
    public bool $trained;
}

class Pets extends TypedArray
{
    public Pet $type;
}

class Person extends DTO
{
    #[Required]
    public string $type = 'person';

    #[Required, Wire('first-name'), Length(min: 1, max: 50)]
    public string $firstName;

    #[Required, Wire('last-name'), Length(min: 1, max: 50)]
    public string $lastName;

    #[Required, Range(min: 0, max: 120)]
    public int $age;

    #[NullableField]
    public ?Address $address;

    #[Wire('phone-numbers')]
    public IntegerArray $phoneNumbers;
}

class Company extends DTO
{
    public string $type = 'company';
    public string $name;
    public Address $address;
    /** @var list<mixed> */
    public array $employees;
}

class Address extends DTO
{
    public string $street;
    public string $city;
    public string $state;
    public string $zip;
}

class User extends DTO
{
    #[Required, Discriminator('type', ['person' => Person::class, 'company' => Company::class])]
    public Company|Person $profile;

    #[Required, Length(min: 3, max: 20)]
    public string $username;

    #[Required, Format('email')]
    public string $email;

    #[NullableField]
    public ?string $phone;

    #[NullableField, Discriminator('kind', ['cat' => Cat::class, 'dog' => Dog::class])]
    public ?Pets $pet;
}

class DefaultHeaders extends Headers
{
    #[Wire('X-Minutes'), Range(min: 1)]
    public int $minutes;
}

final class UsersHeaders extends DefaultHeaders
{
    #[Wire('X-Minutes'), Range(min: 1, max: 60)]
    public int $minutes;
}

abstract class TestSDK
{
    use \SDKRuntime\ApiClient;
}

final class TestApi extends TestSDK
{
    public static function getById(
        int $id,
        ?Connector $connector = null,
        UsersHeaders $headers = new UsersHeaders(),
    ): User {
        return static::call(
            method: Methods::GET,
            uri: "/users/$id",
            responses: [200 => User::class],
            headers: $headers,
            connector: $connector,
        ) ?? throw new UnexpectedValueException('Expected a user in the response.');
    }
}

if (isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    TestSDK::connect(new Connector(
        base_uri: 'http://127.0.0.1:8084',
        headers: new DefaultHeaders(['minutes' => 10]),
    ));
    echo JsonSerializer::serialize(TestApi::getById((int) ($argv[1] ?? 1))->payload()), PHP_EOL;
}
