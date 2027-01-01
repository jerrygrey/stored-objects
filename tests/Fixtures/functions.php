<?php

declare(strict_types=1);

use StoredObjects\DatabaseConnection;
use Tests\Fixtures\TestObjects;

function test_objects ( DatabaseConnection $database ): TestObjects {
	
	return new TestObjects($database);
	
}
