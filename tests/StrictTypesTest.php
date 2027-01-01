<?php

declare(strict_types=1);

namespace Tests;

use Error;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use StoredObjects\DatabaseConnection;
use StoredObjects\StoredObject;
use StoredObjects\StoredObjects;
use Tests\Fixtures\TestObject;
use Tests\Fixtures\TestObjects;
use TypeError;

#[CoversClass(StoredObject::class)]
#[CoversClass(StoredObjects::class)]
final class StrictTypesTest extends TestCase {
	
	#[TestWith(['_where'])]
	#[TestWith(['_group'])]
	#[TestWith(['_order'])]
	#[TestWith(['_limit'])]
	public function testQueryPartsCannotBeChangedDirectly ( string $property ): void {
		
		$objects = $this->createObjects();
		
		$this->expectException(Error::class);
		$this->expectExceptionMessage('Cannot access protected property');
		
		$objects->$property = [];
		
	}
	
	public function testWhereRejectsNumericColumn (  ): void {
		
		$objects = $this->createObjects();
		
		$this->expectException(TypeError::class);
		
		$objects->where(1, 'value');
		
	}
	
	public function testIdCannotBeChanged (  ): void {
		
		$object = $this->createObject();
		
		$this->expectException(Error::class);
		$this->expectExceptionMessage('Cannot modify protected(set) property');
		
		$object->id = 'b';
		
	}
	
	public function testUpdateRejectsString (  ): void {
		
		$object = $this->createObject();
		
		$this->expectException(TypeError::class);
		
		$object->update = 'yesterday';
		
	}
	
	public function testDeleteClearsProperties (  ): void {
		
		$object = $this->createObject();
		$object->delete();
		
		self::assertNull($object->id);
		self::assertNull($object->update);
		self::assertNull($object->number);
		
	}
	
	#[Group('database')]
	public function testLoadsRowWithoutUpdateTime (  ): void {
		
		$database = new DatabaseConnection();
		$database->query('create temporary table `test_objects` (`id` text, `ai` int unsigned, `update` int unsigned)');
		$database->query("insert into `test_objects` values ('a', 1, null)");
		
		$object = (new TestObjects($database))->one();
		
		self::assertSame(StoredObject::TIMESTAMP_WASTE_DISPOSAL, $object->update);
		
	}
	
	private function createObjects (  ): TestObjects {
		
		return new TestObjects($this->createStub(DatabaseConnection::class));
		
	}
	
	private function createObject (  ): TestObject {
		
		return TestObject::fromRow(
			$this->createStub(DatabaseConnection::class),
			['id' => 'a', 'ai' => 1, 'update' => 1, 'number' => 1]
		);
		
	}
	
}
