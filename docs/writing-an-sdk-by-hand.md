# Writing an API client by hand

Install sdk-runtime directly to write a PHP client for an HTTP API, including payment gateways or internal services
without a published specification. Write the client class, operation metadata and models. The runtime supplies the transport,
retries, authentication, validation and error handling. [Hand-written Redsys SDK](https://github.com/sdk-generator/redsys-sdk)

```sh
composer require sdk-generator/sdk-runtime
```

## 1. Declare servers and operations

```php
use SDKGenerator\Runtime\ApiClient;

class Client extends ApiClient
{
    // Environments are servers: choose one with Configuration::$server, or ask Client::serverUrl('test').
    protected const array SERVERS = [
        ['url' => 'https://api.example.com', 'name' => 'live'],
        ['url' => 'https://sandbox.example.com', 'name' => 'test'],
    ];

    // The shape of a call. Only method and path are required; see operation-metadata.md for every key.
    private const array CREATE = [
        'method' => 'POST',
        'path' => '/v1/orders',
        'requestBody' => ['type' => Order::class, 'nullable' => false, 'required' => true],
        'responseType' => Receipt::class,
        'success' => [201],
    ];

    public function create(Order $order): Receipt
    {
        /** @var Receipt $receipt */
        $receipt = $this->executeInputs(self::operation(self::CREATE), body: $order);
        return $receipt;
    }
}
```

Pass a `Configuration` object to `Client::connect()` to set timeouts, retries, middleware or an HTTP client. [Transport and servers](transport.md)

## 2. The models

A JSON request or response model extends `DTO`. This order checks its fields through PHP 8.4 property hooks. Its `Wire` attributes specify the JSON names.

```php
use SDKGenerator\Runtime\{DTO, Wire};

final class Order extends DTO
{
    protected const array REQUIRED_FIELDS = ['reference', 'cents'];
    protected const array VALIDATION = ['reference' => ['pattern' => '^[0-9]{4}[0-9A-Za-z]{0,8}$'], 'cents' => ['minimum' => 0]];

    #[Wire('Order_Ref')]
    public string $reference {
        set { $this->assigning('reference', $value); $this->reference = $value; }
    }

    #[Wire('Amount')]
    public int $cents {
        set { $this->assigning('cents', $value); $this->cents = $value; }
    }
}

final class Receipt extends DTO
{
    protected const array REQUIRED_FIELDS = ['receiptId'];

    #[Wire('receipt-id')]
    public string $receiptId;
}

$order = new Order((object) ['Order_Ref' => '2026A', 'Amount' => 1499]);
$order->validateForRequest();
$client = Client::connect('https://api.example.com');
$receipt = $client->create($order);
$receipt->validateForResponse();
echo $receipt->receiptId;
```

An assignment such as `$order->reference = 'abc'` fails at the property hook. `validateForRequest()` checks the whole DTO before sending. `validateForResponse()` checks the decoded receipt when you require its fields and rules. To keep undeclared fields, set `ADDITIONAL_PROPERTIES_TYPE` and `ADDITIONAL_PROPERTIES_NULLABLE` in the DTO. [Validation](validation.md)

`Model` is the common base for typed fields. For URL-encoded fields, extend `FormBody` and accept typed constructor arguments. Use `PathParams` for a group of path values and pass it to `executeInputs(path: ...)`. [JSON and form examples](using-an-sdk.md#json-and-form-inputs)

## 3. Errors and security

An HTTP failure is an `ApiException` (status, headers, decoded body). Declare `'errorResponses' => [422 => ['type' => '\\Acme\\ProblemDetails']]`
on an operation to decode a failure into a model (`$exception->error`). Authentication is declared once as `SECURITY_SCHEMES` and given as
`Configuration::$securityCredentials` ([Authentication](authentication.md)): API keys, basic, bearer, OAuth2 with
automatic renewal, OpenID Connect, mutual TLS.

## When the API signs or transforms what it sends

Do it before the call and after it, in your own class, not in the runtime: build the body model, sign it, call
`executeInputs()`, then verify and read the answer. Redsys signs the parameters with a key derived for each operation, and answers
with a signed envelope; `Gateway` in redsys-sdk does exactly that around two operations.

## Generating a client from a specification

Use the separate sdk-generator tool to produce an installable SDK from an API specification. [sdk-generator](https://github.com/sdk-generator/sdk-generator)
