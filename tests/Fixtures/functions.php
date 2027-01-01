<?php

declare(strict_types=1);

use StoredObjects\DatabaseConnection;
use Tests\Fixtures\TestObjects;

function test_objects ( DatabaseConnection $database ): TestObjects {
	
	return new TestObjects($database);
	
}

function test_untyped ( DatabaseConnection $database ) {
	
	throw new LogicException('Function was called');
	
}

function test_other_type ( DatabaseConnection $database ): string {
	
	throw new LogicException('Function was called');
	
}
