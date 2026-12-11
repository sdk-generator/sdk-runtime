<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Tests;

use SDKGenerator\Runtime\Operation;
use PHPUnit\Framework\TestCase;

final class OperationTest extends TestCase
{
    public function testMethodAndPathAreEnoughAndEverythingElseIsInherited(): void
    {
        $operation = Operation::fromArray(['method' => 'GET', 'path' => '/ping']);

        self::assertSame('GET /ping', $operation->label);
        self::assertSame(Operation::DEFAULTS['success'], $operation->success);
        self::assertSame([], $operation->security);
        self::assertNull($operation->responseType);
        self::assertTrue($operation->succeeded(200));
        self::assertFalse($operation->succeeded(201));
    }

    public function testDeclaredValuesOverrideDefaults(): void
    {
        $operation = Operation::fromArray([
            'method' => 'POST',
            'path' => '/users',
            'label' => 'create user',
            'success' => [201, 202],
            'responseType' => 'App\\User',
        ]);

        self::assertSame('create user', $operation->label);
        self::assertTrue($operation->succeeded(202));
        self::assertSame('App\\User', $operation->responseType);
    }

    public function testErrorTypeFallsBackToDefault(): void
    {
        $operation = Operation::fromArray([
            'method' => 'GET',
            'path' => '/x',
            'errorResponses' => [404 => ['type' => 'App\\NotFound', 'schemaNullable' => false], 'default' => ['type' => 'App\\Problem', 'schemaNullable' => false]],
        ]);

        self::assertSame('App\\NotFound', $operation->errorResponseFor(404)['type'] ?? null);
        self::assertSame('App\\Problem', $operation->errorResponseFor(500)['type'] ?? null);
        self::assertNull(Operation::fromArray(['method' => 'GET', 'path' => '/x'])->errorResponseFor(500));
    }

    public function testRejectsUnknownKeysInsteadOfIgnoringThem(): void
    {
        $this->expectException(\Error::class);
        /** @phpstan-ignore argument.type */
        Operation::fromArray(['method' => 'GET', 'path' => '/x', 'sucess' => [204]]);
    }
}
