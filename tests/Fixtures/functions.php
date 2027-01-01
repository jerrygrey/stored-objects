<?php

declare(strict_types=1);

use Tests\Fixtures\TestObjects;

function test_objects ( database_connection $database ): TestObjects {
	
	return new TestObjects($database);
	
}
