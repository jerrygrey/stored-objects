<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use StoredObjects\DatabaseConnection;
use StoredObjects\StoredObject;

#[CoversClass(StoredObject::class)]
final class StoreValidationTest extends TestCase {
	
	#[TestWith(['name` = 1, `id'])]
	#[TestWith(['first name'])]
	#[TestWith(['first-name'])]
	#[TestWith(["name\n"])]
	public function testStoreRejectsInvalidColumn ( string $column ): void {
		
		$database = $this->createMock(DatabaseConnection::class);
		$database->expects($this->never())->method('executeStatement');
		
		$object = $this->createObject($database);
		$object->$column = 'value';
		
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid column name');
		
		$object->store();
		
	}
	
	public function testStoreWritesNewProperty (  ): void {
		
		$database = $this->createMock(DatabaseConnection::class);
		$database->expects($this->once())->method('executeStatement')->with(
			'update `test_objects` set `name` = ?, `update` = ? where `id` = ?',
			['value', 50, 'a']
		);
		
		$object = $this->createObject($database);
		$object->name = 'value';
		$object->store(StoredObject::TIMESTAMP_WASTE_DISPOSAL + 50);
		
	}
	
	private function createObject ( DatabaseConnection $database ): StoredObject {
		
		return new class ($database) extends StoredObject {
			
			protected const TABLE_NAME = 'test_objects';
			
			public ?string $id = 'a';
			protected ?int $ai = 1;
			
		};
		
	}
	
}
