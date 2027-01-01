<?php

declare(strict_types=1);

namespace Tests;

use Error;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use StoredObjects\DatabaseConnection;
use StoredObjects\StoredObjects;

#[CoversClass(StoredObjects::class)]
final class QueryValidationTest extends TestCase {
	
	#[TestWith(['desc; drop'])]
	#[TestWith(['DESC'])]
	#[TestWith([''])]
	public function testOrderRejectsInvalidDirection ( string $direction ): void {
		
		$query = $this->createQuery();
		
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid order direction');
		
		$query->order('id', $direction);
		
	}
	
	#[TestWith(['= 1 or 1 ='])]
	#[TestWith(['like'])]
	public function testWhereRejectsInvalidOperator ( string $operator ): void {
		
		$query = $this->createQuery();
		
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid operator');
		
		$query->where('id', $operator, 1);
		
	}
	
	#[TestWith(['<'])]
	#[TestWith(['>'])]
	#[TestWith(['<='])]
	#[TestWith(['>='])]
	#[TestWith(['~'])]
	#[TestWith(['!~'])]
	#[TestWith(['&'])]
	#[TestWith(['|'])]
	#[TestWith(['^'])]
	public function testWhereRejectsNullWithOperator ( string $operator ): void {
		
		$query = $this->createQuery();
		
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid operator for null');
		
		$query->where('a', $operator, null);
		
	}
	
	#[TestWith(['=', 'where `a` is null'])]
	#[TestWith(['!=', 'where not `a` is null'])]
	public function testWhereAcceptsNullWithOperator ( string $operator, string $condition ): void {
		
		$query = $this->createQuery()->where('a', $operator, null);
		
		self::assertSame("select * from `test_objects` {$condition}", (string) $query);
		
	}
	
	#[TestWith(['where'])]
	#[TestWith(['and'])]
	#[TestWith(['or'])]
	#[TestWith(['xor'])]
	public function testConditionRequiresValue ( string $joiner ): void {
		
		$query = $this->createQuery();
		
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Missing value');
		
		$query->$joiner('a');
		
	}
	
	#[TestWith(['and'])]
	#[TestWith(['or'])]
	#[TestWith(['xor'])]
	public function testJoinersRequireWhere ( string $joiner ): void {
		
		$query = $this->createQuery();
		
		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('Missing where()');
		
		$query->$joiner('a', 1);
		
	}
	
	#[TestWith(['where'])]
	#[TestWith(['and'])]
	#[TestWith(['or'])]
	#[TestWith(['xor'])]
	public function testConditionRejectsArray ( string $joiner ): void {
		
		$query = $this->createQuery()->where('a', 1);
		
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid value');
		
		$query->$joiner('b', [1, 2]);
		
	}
	
	#[DataProvider('invalidColumns')]
	public function testOrderRejectsInvalidColumn ( string $column ): void {
		
		$query = $this->createQuery();
		
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid column name');
		
		$query->order($column);
		
	}
	
	#[DataProvider('invalidColumns')]
	public function testGroupRejectsInvalidColumn ( string $column ): void {
		
		$query = $this->createQuery();
		
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid column name');
		
		$query->group($column);
		
	}
	
	#[DataProvider('invalidColumns')]
	public function testWhereRejectsInvalidColumn ( string $column ): void {
		
		$query = $this->createQuery();
		
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid column name');
		
		$query->where($column, 1);
		
	}
	
	#[TestWith(['and'])]
	#[TestWith(['or'])]
	#[TestWith(['xor'])]
	public function testJoinersRejectInvalidColumn ( string $joiner ): void {
		
		$query = $this->createQuery()->where('id', 1);
		
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid column name');
		
		$query->$joiner('id` = 1 -- ', 1);
		
	}
	
	/** @return array<string, array{string}> */
	public static function invalidColumns (  ): array {
		
		return [
			'empty' => [''],
			'space' => ['first name'],
			'dot' => ['table.id'],
			'newline' => ["id\n"],
			'backtick' => ['id`'],
			'sql' => ['id` = 1 or 1 = 1 -- '],
		];
		
	}
	
	#[TestWith(['_position'])]
	#[TestWith(['_seek'])]
	#[TestWith(['_count'])]
	public function testStateCannotBeChanged ( string $property ): void {
		
		$query = $this->createQuery();
		
		$this->expectException(Error::class);
		$this->expectExceptionMessage($property);
		
		$query->$property = 1;
		
	}
	
	#[DataProvider('allowedOperators')]
	public function testAcceptsAllowedOperator ( string $operator, string $condition ): void {
		
		$query = $this->createQuery()->where('a', $operator, 1);
		
		self::assertSame("select * from `test_objects` {$condition}", (string) $query);
		
	}
	
	public function testListsOperatorsOnce (  ): void {
		
		self::assertSame(array_unique(StoredObjects::ALLOWED_OPERATORS), StoredObjects::ALLOWED_OPERATORS);
		
	}
	
	/** @return array<string, array{string, string}> */
	public static function allowedOperators (  ): array {
		
		return [
			'equal' => ['=', 'where `a` = ?'],
			'not equal' => ['!=', 'where not `a` = ?'],
			'like' => ['~', 'where `a` like ?'],
			'not like' => ['!~', 'where not `a` like ?'],
			'less than' => ['<', 'where `a` < ?'],
			'greater than' => ['>', 'where `a` > ?'],
			'less than or equal' => ['<=', 'where `a` <= ?'],
			'greater than or equal' => ['>=', 'where `a` >= ?'],
			'bitwise and' => ['&', 'where `a` & ?'],
			'bitwise or' => ['|', 'where `a` | ?'],
			'bitwise xor' => ['^', 'where `a` ^ ?'],
		];
		
	}
	
	#[TestWith(['where'])]
	#[TestWith(['and'])]
	#[TestWith(['or'])]
	#[TestWith(['xor'])]
	#[TestWith(['group'])]
	#[TestWith(['order'])]
	#[TestWith(['limit'])]
	public function testQueryMethodReturnsStatic ( string $method ): void {
		
		self::assertSame('static', (string) new ReflectionMethod(StoredObjects::class, $method)->getReturnType());
		
	}
	
	public function testBuildsCombinedQuery (  ): void {
		
		$query = $this->createQuery()
			->where('a', 1)
			->and('b_2', '!~', 'x%')
			->or('c', '>=', 3)
			->xor('d', null)
			->group('e')
			->order('id', 'desc')
			->limit(5, 10);
		
		self::assertSame(
			'select * from `test_objects` where `a` = ? and not `b_2` like ? or `c` >= ? xor `d` is null'
			. ' group by `e` order by `id` desc limit 10,5',
			(string) $query,
		);
		
	}
	
	#[TestWith(['id`', '=', 1])]
	#[TestWith(['id', 'like', 1])]
	#[TestWith(['id', '<', null])]
	public function testRejectedWhereKeepsConditions ( string $column, string $operator, ?int $value ): void {
		
		$query = $this->createQuery()->where('a', 1)->and('b', 2);
		
		try {
			$query->where($column, $operator, $value);
			self::fail('Expected the condition to be rejected');
		} catch (InvalidArgumentException) {
			self::assertSame('select * from `test_objects` where `a` = ? and `b` = ?', (string) $query);
		}
		
	}
	
	public function testWhereReplacesConditions (  ): void {
		
		$query = $this->createQuery()->where('a', 1)->and('b', 2)->where('c', 3);
		
		self::assertSame('select * from `test_objects` where `c` = ?', (string) $query);
		
	}
	
	private function createQuery (  ): StoredObjects {
		
		return new class ($this->createStub(DatabaseConnection::class)) extends StoredObjects {
			
			protected const TABLE_NAME = 'test_objects';
			
		};
		
	}
	
}
