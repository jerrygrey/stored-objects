<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use stored_objects;

final class TestObjects extends stored_objects
{
    public const sibling = TestObject::class;

    protected const table_name = 'test_objects';
}
