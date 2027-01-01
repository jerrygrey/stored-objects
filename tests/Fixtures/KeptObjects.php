<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use StoredObjects\StoredObjects;

final class KeptObjects extends StoredObjects {
	
	public const string SIBLING = KeptObject::class;
	
	protected const string TABLE_NAME = 'test_objects';
	
}
