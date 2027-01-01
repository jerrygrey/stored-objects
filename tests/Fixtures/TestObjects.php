<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use StoredObjects\StoredObjects;

final class TestObjects extends StoredObjects {
	
	public const SIBLING = TestObject::class;
	
	protected const TABLE_NAME = 'test_objects';
	
}
