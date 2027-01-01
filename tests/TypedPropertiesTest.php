<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use StoredObjects\DatabaseConnection;
use StoredObjects\StoredObject;
use Tests\Fixtures\TypedObject;
use TypeError;

#[CoversClass(StoredObject::class)]
final class TypedPropertiesTest extends TestCase {
	
	#[TestWith([1, true])]
	#[TestWith([0, false])]
	#[TestWith([null, null])]
	public function testLoadsBoolean ( ?int $value, ?bool $expected ): void {
		
		self::assertSame($expected, $this->load('active', $value)->active);
		
	}
	
	#[TestWith(['1.50', 1.5])]
	#[TestWith([null, null])]
	public function testLoadsDecimalAsFloat ( ?string $value, ?float $expected ): void {
		
		self::assertSame($expected, $this->load('price', $value)->price);
		
	}
	
	public function testLoadedValuesAreNotChanges (  ): void {
		
		$database = $this->createMock(DatabaseConnection::class);
		$database->expects($this->never())->method('executeStatement');
		
		TypedObject::fromRow(
			$database, ['id' => 'a', 'ai' => 1, 'update' => 1, 'active' => 1, 'price' => '1.50']
		)->store();
		
	}
	
	public function testWrongTypeThrowsTypeError (  ): void {
		
		$this->expectException(TypeError::class);
		$this->expectExceptionMessage('$number');
		
		$this->load('number', 'text');
		
	}
	
	private function load ( string $column, int|string|null $value ): TypedObject {
		
		return TypedObject::fromRow(
			$this->createStub(DatabaseConnection::class),
			['id' => 'a', 'ai' => 1, 'update' => 1, 'name' => 'one', $column => $value]
		);
		
	}
	
}
