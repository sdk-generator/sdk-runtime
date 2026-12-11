<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Tests\Fixtures;

use TypedArray\TypedArray;

final class Users extends TypedArray
{
    protected string $expected_type = User::class;
}
