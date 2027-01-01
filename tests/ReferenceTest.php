<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use StoredObjects\DatabaseConnection;
use StoredObjects\StoredObject;
use Tests\Fixtures\TestObject;
use UnexpectedValueException;

#[CoversClass(StoredObject::class)]
final class ReferenceTest extends TestCase {
	
	#[TestWith(['test_untyped#a'])]
	#[TestWith(['test_other_type#a'])]
	#[TestWith(['strtoupper#a'])]
	#[TestWith(['unknown_function#a'])]
	#[TestWith(['#a'])]
	public function testRejectsFunctionWithoutCollection ( string $reference ): void {
		
		$object = TestObject::fromRow(
			$this->createStub(DatabaseConnection::class),
			['id' => 'a', 'ai' => 1, 'update' => 1, 'object_obj' => $reference]
		);
		
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('Invalid reference');
		
		$object->object;
		
	}
	
}
