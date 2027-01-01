<?php

declare(strict_types=1);

namespace Tests;

use Error;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionClassConstant;
use StoredObjects\DatabaseConnection;
use StoredObjects\StoredObject;
use StoredObjects\StoredObjects;

#[CoversClass(DatabaseConnection::class)]
#[CoversClass(StoredObject::class)]
#[CoversClass(StoredObjects::class)]
final class SubclassConstantsTest extends TestCase {
	
	public function testCollectionRequiresTableName (  ): void {
		
		$objects = new class ($this->createStub(DatabaseConnection::class)) extends StoredObjects {};
		
		$this->expectException(Error::class);
		$this->expectExceptionMessage('TABLE_NAME');
		
		$objects->__toString();
		
	}
	
	#[TestWith([DatabaseConnection::class])]
	#[TestWith([StoredObject::class])]
	#[TestWith([StoredObjects::class])]
	public function testConstantsHaveTypes ( string $class ): void {
		
		$untyped = array_filter(
			new ReflectionClass($class)->getReflectionConstants(),
			static fn ( ReflectionClassConstant $constant ): bool => $constant->getDeclaringClass()->getName() === $class
				and !$constant->hasType()
		);
		
		self::assertSame([], $untyped);
		
	}
	
	public function testReferenceRequiresSibling (  ): void {
		
		$object = new class ($this->createStub(DatabaseConnection::class)) extends StoredObject {
			
			protected const TABLE_NAME = 'test_objects';
			
			public ?string $id = 'a';
			protected ?int $ai = 1;
			
		};
		
		$this->expectException(Error::class);
		$this->expectExceptionMessage('SIBLING');
		
		$object->__toString();
		
	}
	
}
