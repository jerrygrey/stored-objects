<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use StoredObjects\DatabaseConnection;

#[CoversClass(DatabaseConnection::class)]
final class CharsetTest extends TestCase {
	
	public function testConnectionSetsCharset (  ): void {
		
		self::assertStringContainsString(';charset=utf8mb4', DatabaseConnection::DSN);
		
	}
	
}
