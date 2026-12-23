<?php
declare(strict_types=1);

namespace SDKRuntime\Tests;

use GuzzleHttp\Psr7\{Response, UploadedFile, Utils};
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\{RequestInterface, ResponseInterface, UploadedFileInterface};
use SDKClient\Authentication\{Bearer, Security};
use SDKClient\{ContentType, Methods};
use SDKClient\Transport\Transport;
use SDKRuntime\{ApiClient, ApiException, Connector};
use SDKRuntime\Attributes\{Discriminator, Wire};
use SDKRuntime\Models\DTO;

final class DocumentItem extends DTO
{
    #[Wire('full-name')]
    public string $name;
}

final class DocumentList extends \TypedArray\TypedCollection
{
    protected DocumentItem $type;
}

enum Direction: string
{
    case North = 'N';
}

final class RepresentationTest extends TestCase
{
    use ApiClient;

    private const string BASE = 'https://api.example.test/v1';

    private function reply(string $body, ?string $mime = 'application/json', int $status = 200): Connector
    {
        $transport = $this->createStub(Transport::class);
        $transport->method('send')->willReturn(new Response($status, $mime ? ['Content-Type' => $mime] : [], $body));
        return new Connector(self::BASE, transport: $transport);
    }

    /** @param 'int'|'float'|'bool'|'array'|'string'|'mixed'|class-string<Direction> $type */
    #[TestWith(['int', '1.0', 1])]
    #[TestWith(['float', '1', 1.0])]
    #[TestWith(['bool', 'false', false])]
    #[TestWith(['array', '[]', []])]
    #[TestWith(['string', '"Ana"', 'Ana'])]
    #[TestWith(['mixed', 'null', null])]
    #[TestWith([Direction::class, '"N"', Direction::North])]
    public function testNativeResultsWithoutAContentType(string $type, string $json, mixed $expected): void
    {
        self::assertSame($expected, self::call(Methods::GET, '/', [200 => $type], connector: $this->reply($json, null)));
    }

    #[TestWith(['text/plain', 'Ana', 'Ana'])]
    #[TestWith(['text/csv', "name\r\nAna\r\n", "name\r\nAna\r\n"])]
    #[TestWith(['application/xml', '<name>Ana</name>', '<name>Ana</name>'])]
    #[TestWith(['application/json', '"Ana"', 'Ana'])]
    public function testStringTargetsRespectTheResponseFormat(string $mime, string $body, string $expected): void
    {
        $result = self::call(Methods::GET, '/', [200 => 'string'], connector: $this->reply($body, $mime));
        self::assertSame($expected, $result);
    }

    public function testOneOrManyUsesTheShapeOfTheDecodedResponse(): void
    {
        $types = [200 => ['object' => DocumentItem::class, 'array' => DocumentList::class]];
        $item = '{"full-name":"Ana"}';
        $single = self::call(Methods::GET, '/1', $types, connector: $this->reply($item));
        self::assertInstanceOf(DocumentItem::class, $single);
        $many = self::call(Methods::GET, '/1,2', $types, connector: $this->reply("[$item,$item]"));
        self::assertInstanceOf(DocumentList::class, $many);
        self::assertEquals($single, $many[1]);
        self::assertCount(0, self::call(Methods::GET, '/', $types, connector: $this->reply('[]')));

        $this->expectException(ApiException::class);
        self::call(Methods::GET, '/', $types, connector: $this->reply('false'));
    }

    public function testWrongResultTypeRetainsTheHttpResponse(): void
    {
        try {
            self::call(Methods::GET, '/', [200 => 'int'], connector: $this->reply('1.2'));
            self::fail('Fractional value lost.');
        } catch (ApiException $error) {
            self::assertSame(200, $error->response->getStatusCode());
            self::assertInstanceOf(\UnexpectedValueException::class, $error->getPrevious());
        }
    }

    public function testSelectsTheMostSpecificTypeAndUsesTheFirstForMissingMime(): void
    {
        $types = [200 => ['application/*+json' => DocumentItem::class, '*/*' => ResponseInterface::class]];
        $client = $this->reply('{"full-name":"Ana"}', 'Application/Vnd.Documents+Json; charset=UTF-8');
        self::assertSame('Ana', self::call(Methods::GET, '/', $types, connector: $client)->name);
        $raw = self::call(Methods::GET, '/', $types, connector: $this->reply('pdf', 'application/pdf'));
        self::assertInstanceOf(ResponseInterface::class, $raw);
        self::assertSame(0, $raw->getBody()->tell());
        self::assertSame('csv', self::call(Methods::GET, '/', [200 => ['text/csv' => 'string']],
            connector: $this->reply('csv', null)));
        self::assertNull(self::call(Methods::HEAD, '/', [200 => ['application/json' => 'array']],
            connector: $this->reply('', 'text/plain')));
    }

    public function testHeadPreservesRawResponsesSelectedByMediaType(): void
    {
        $types = [200 => ['application/pdf' => ResponseInterface::class, 'application/json' => DocumentItem::class]];
        $raw = self::call(Methods::HEAD, '/', $types, connector: $this->reply('', 'application/pdf'));
        self::assertInstanceOf(ResponseInterface::class, $raw);
        self::assertSame('application/pdf', $raw->getHeaderLine('Content-Type'));
        self::assertNull(self::call(Methods::HEAD, '/', $types, connector: $this->reply('')));
        self::assertNull(self::call(Methods::HEAD, '/', $types, connector: $this->reply('', 'text/plain')));
    }

    public function testUnmappedMediaNeverFallBackToAnotherShape(): void
    {
        $this->expectException(ApiException::class);
        self::call(Methods::GET, '/', [200 => ['application/json' => DocumentItem::class]],
            connector: $this->reply('text', 'text/plain'));
    }

    public function testDiscriminatorAtRootUsesTheSameSelectionAsANestedObject(): void
    {
        $type = new Discriminator('kind', ['document' => DocumentItem::class]);
        $result = self::call(Methods::GET, '/', [200 => $type],
            connector: $this->reply('{"kind":"document","full-name":"Ana"}'));
        self::assertInstanceOf(DocumentItem::class, $result);
        self::assertSame('Ana', $result->name);
    }

    #[TestWith(['application/x-ndjson', "{\"full-name\":\"Ana\"}\n"])]
    #[TestWith(['application/json-seq', "\x1e{\"full-name\":\"Ana\"}\n"])]
    #[TestWith(['text/csv', "full-name\nAna\n"])]
    #[TestWith(['text/csv', "\u{FEFF}\"full-name\"\r\nAna\r\n"])]
    public function testLazyRecordsUseTheDtoWireNames(string $mime, string $body): void
    {
        $stream = self::call(Methods::GET, '/', [200 => DocumentItem::class], connector: $this->reply($body, $mime), stream: true);
        self::assertInstanceOf(\Generator::class, $stream);
        self::assertSame('Ana', $stream->current()->name);
    }

    public function testStreamingScalarsAndEvents(): void
    {
        $lines = self::call(Methods::GET, '/', [200 => 'int'], connector: $this->reply("1\n2\n", ContentType::NDJSON), stream: true);
        self::assertSame([1, 2], iterator_to_array($lines));
        $names = self::call(Methods::GET, '/', [200 => 'string'], connector: $this->reply("\"Ana\"\n", ContentType::JSONL), stream: true);
        self::assertSame(['Ana'], iterator_to_array($names));
        $json = '{"full-name":"Ana"}';
        $events = self::call(Methods::GET, '/', [200 => DocumentItem::class],
            connector: $this->reply("id: 42\ndata: $json\n\n", ContentType::SSE), stream: true);
        $event = $events->current();
        self::assertSame('42', $event->id);
        self::assertSame($json, $event->data);
        self::assertSame('Ana', $event->item->name);
    }

    public function testNativeUploadAndNamesSurviveMultipart(): void
    {
        $body = new class extends DTO {
            #[Wire('document-file')]
            public UploadedFileInterface $file;
        };
        $body->file = new UploadedFile(Utils::streamFor("a\0b"), 3, UPLOAD_ERR_OK, 'a.bin', 'application/octet-stream');
        $server = $this->createMock(Transport::class);
        $server->expects(self::once())->method('send')->willReturnCallback(static function (RequestInterface $r): Response {
            $bytes = (string) $r->getBody();
            self::assertStringContainsString('name="document-file"; filename="a.bin"', $bytes);
            self::assertStringContainsString("a\0b", $bytes);
            return new Response(204);
        });
        self::call(Methods::POST, '/', [204 => null], $body, ContentType::MULTIPART, connector: new Connector(self::BASE, transport: $server));
    }

    public function testNestedUploadsCannotSilentlyBecomeEmptyJsonObjects(): void
    {
        $upload = new UploadedFile(Utils::streamFor('abc'), 3, UPLOAD_ERR_OK, 'photo.jpg');
        $transport = $this->createMock(Transport::class);
        $transport->expects(self::never())->method('send');
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('multipart/form-data');
        self::call(Methods::POST, '/', [204 => null], ['files' => [$upload]], ContentType::JSON,
            connector: new Connector(self::BASE, transport: $transport));
    }

    public function testNamedSecurityIsResolvedOnTheSelectedServer(): void
    {
        $transport = $this->createMock(Transport::class);
        $transport->expects(self::once())->method('send')->willReturnCallback(static function (RequestInterface $request): Response {
            self::assertSame('Bearer file-token', $request->getHeaderLine('Authorization'));
            self::assertSame('files.example.test', $request->getUri()->getHost());
            return new Response(204);
        });
        $files = new Connector('https://files.example.test', transport: $transport,
            security: new Security(['oauth' => new Bearer('file-token')]));
        $api = new Connector(self::BASE, transport: $transport, servers: ['files' => $files],
            security: new Security(['oauth' => new Bearer('main-token')]));
        self::call(Methods::GET, '/', [204 => null], connector: $api, server: 'files', requirements: [['oauth' => []]]);
        $this->expectException(\InvalidArgumentException::class);
        self::call(Methods::GET, '/', [204 => null], connector: $api, requirements: [['absent' => []]]);
    }
}
