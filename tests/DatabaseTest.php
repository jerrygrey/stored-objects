<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use OutOfBoundsException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use StoredObjects\DatabaseConnection;
use StoredObjects\DatabaseException;
use StoredObjects\StoredObject;
use StoredObjects\StoredObjects;
use Tests\Fixtures\KeptObjects;
use Tests\Fixtures\TestObject;
use Tests\Fixtures\TestObjects;

#[CoversClass(DatabaseConnection::class)]
#[CoversClass(StoredObject::class)]
#[CoversClass(StoredObjects::class)]
#[Group('database')]
final class DatabaseTest extends TestCase {
	
	private DatabaseConnection $database;
	
	private int $requestTime;
	
	protected function setUp (  ): void {
		
		$this->requestTime = $_SERVER['REQUEST_TIME'];
		
		$this->database = new DatabaseConnection();
		
		$this->database->query(<<<'SQL'
			create temporary table `test_objects` (
				`id` text default null,
				`ai` int unsigned not null auto_increment,
				`update` int unsigned default null,
				`number` int unsigned default null,
				`string` text,
				`array_arr` text,
				`object_obj` text,
				`storage_arr` text,
				key (`ai`)
			) default charset = utf8mb4 collate = utf8mb4_bin
			SQL);
		
		$this->database->query(<<<'SQL'
			insert into `test_objects` (`id`, `update`, `number`, `string`)
			values ('a', 1, 1, 'one'), ('b', 1, 2, 'two'), ('c', 1, 3, null)
			SQL);
		
	}
	
	protected function tearDown (  ): void {
		
		$_SERVER['REQUEST_TIME'] = $this->requestTime;
		
	}
	
	public function testIteratesRepeatedlyInOrder (  ): void {
		
		$objects = $this->objects()->order('number', 'desc');
		
		self::assertSame([3, 2, 1], $this->numbers($objects));
		self::assertSame([3, 2, 1], $this->numbers($objects));
		
	}
	
	public function testWhereAppliesAfterLoading (  ): void {
		
		$objects = $this->objects();
		$objects->rewind();
		$objects->where('number', 1);
		
		self::assertSame([1], $this->numbers($objects));
		
	}
	
	public function testAndAppliesAfterLoading (  ): void {
		
		$objects = $this->objects()->where('number', '>', 1);
		$objects->rewind();
		$objects->and('number', 3);
		
		self::assertSame([3], $this->numbers($objects));
		
	}
	
	public function testOrAppliesAfterLoading (  ): void {
		
		$objects = $this->objects()->where('number', 1)->order('number');
		$objects->rewind();
		$objects->or('number', 2);
		
		self::assertSame([1, 2], $this->numbers($objects));
		
	}
	
	public function testXorAppliesAfterLoading (  ): void {
		
		$objects = $this->objects()->where('number', '>', 1);
		$objects->rewind();
		$objects->xor('number', 2);
		
		self::assertSame([3], $this->numbers($objects));
		
	}
	
	public function testGroupAppliesAfterLoading (  ): void {
		
		$objects = $this->objects();
		$objects->rewind();
		$objects->group('update');
		
		self::assertCount(1, $this->numbers($objects));
		
	}
	
	public function testOrderAppliesAfterLoading (  ): void {
		
		$objects = $this->objects()->order('number');
		$objects->rewind();
		$objects->order('number', 'desc');
		
		self::assertSame([3, 2, 1], $this->numbers($objects));
		
	}
	
	public function testLimitAppliesAfterLoading (  ): void {
		
		$objects = $this->objects()->order('number');
		$objects->rewind();
		$objects->limit(2);
		
		self::assertSame([1, 2], $this->numbers($objects));
		
	}
	
	public function testCountRespectsWhereAfterLoading (  ): void {
		
		$objects = $this->objects();
		$objects->rewind();
		$objects->where('number', 1);
		
		self::assertSame(1, $objects->count());
		
	}
	
	public function testFirstRespectsWhereAfterLoading (  ): void {
		
		$objects = $this->objects();
		$objects->rewind();
		$objects->where('number', 2);
		
		self::assertSame(2, $objects->first()->number);
		
	}
	
	public function testLastRespectsWhereAfterLoading (  ): void {
		
		$objects = $this->objects();
		$objects->rewind();
		$objects->where('number', 2);
		
		self::assertSame(2, $objects->last()->number);
		
	}
	
	public function testWhereAfterFirstFindsAllMatches (  ): void {
		
		$objects = $this->objects()->order('number');
		$objects->first();
		$objects->where('number', '>', 1);
		
		self::assertSame([2, 3], $this->numbers($objects));
		
	}
	
	public function testWhereAfterLastFindsAllMatches (  ): void {
		
		$objects = $this->objects()->order('number');
		$objects->last();
		$objects->where('number', '>', 1);
		
		self::assertSame([2, 3], $this->numbers($objects));
		
	}
	
	public function testWhereAfterFirstKeepsLimit (  ): void {
		
		$objects = $this->objects()->order('number')->limit(2);
		$objects->first();
		$objects->where('number', '>', 0);
		
		self::assertSame([1, 2], $this->numbers($objects));
		
	}
	
	public function testRunningLoopKeepsItsRows (  ): void {
		
		$objects = $this->objects()->order('number');
		$numbers = [];
		
		foreach ($objects as $object) {
			
			$numbers[] = $object->number;
			
			$objects->where('number', 1);
			
		}
		
		self::assertSame([1, 2, 3], $numbers);
		
	}
	
	public function testFindsNullValues (  ): void {
		
		self::assertSame([3], $this->numbers($this->objects()->where('string', null)->and('number', 3)));
		
	}
	
	public function testBindsIntegersAsIntegers (  ): void {
		
		$this->database->query("update `test_objects` set `string` = '7.0' where `id` = 'a'");
		
		self::assertSame([1], $this->numbers($this->objects()->where('string', 7)));
		self::assertSame([], $this->numbers($this->objects()->where('string', '7')));
		
	}
	
	public function testReturnsFirstAndLast (  ): void {
		
		self::assertSame(1, $this->objects()->order('number')->first()->number);
		self::assertSame(3, $this->objects()->order('number')->last()->number);
		
		$loaded = $this->objects()->order('number');
		$loaded->rewind();
		
		self::assertSame(3, $loaded->last()->number);
		self::assertSame(1, $loaded->first()->number);
		
	}
	
	public function testFirstAfterLastReturnsFirst (  ): void {
		
		$objects = $this->objects()->order('number');
		$objects->last();
		
		self::assertSame(1, $objects->first()->number);
		
	}
	
	public function testLastAfterFirstReturnsLast (  ): void {
		
		$objects = $this->objects()->order('number');
		$objects->first();
		
		self::assertSame(3, $objects->last()->number);
		
	}
	
	public function testLoopAfterFirstFindsAllMatches (  ): void {
		
		$objects = $this->objects()->order('number');
		$objects->first();
		
		self::assertSame([1, 2, 3], $this->numbers($objects));
		
	}
	
	public function testLoopAfterLastFindsAllMatches (  ): void {
		
		$objects = $this->objects()->order('number');
		$objects->last();
		
		self::assertSame([1, 2, 3], $this->numbers($objects));
		
	}
	
	public function testCountAfterFirstCountsAllMatches (  ): void {
		
		$objects = $this->objects();
		$objects->first();
		
		self::assertSame(3, $objects->count());
		
	}
	
	public function testFirstIgnoresSeek (  ): void {
		
		$objects = $this->objects()->order('number');
		$objects->seek(1);
		
		self::assertSame(1, $objects->first()->number);
		
	}
	
	public function testFirstKeepsSeekForLoop (  ): void {
		
		$objects = $this->objects()->order('number');
		$objects->seek(1);
		$objects->first();
		
		self::assertSame([2, 3], $this->numbers($objects));
		
	}
	
	public function testReturnsNullWithoutMatch (  ): void {
		
		self::assertNull($this->objects()->where('number', 99)->one());
		
	}
	
	public function testLastReturnsNullWithoutMatch (  ): void {
		
		self::assertNull($this->objects()->where('number', 99)->last());
		
	}
	
	public function testSeeksFromStartAndEnd (  ): void {
		
		$objects = $this->objects()->order('number');
		
		$objects->seek(1);
		self::assertSame([2, 3], $this->numbers($objects));
		
		$objects->seek(-1);
		self::assertSame([3], $this->numbers($objects));
		
	}
	
	public function testSeeksToFirstFromEnd (  ): void {
		
		$objects = $this->objects()->order('number');
		
		$objects->seek(1);
		$objects->seek(-3);
		
		self::assertSame([1, 2, 3], $this->numbers($objects));
		
	}
	
	public function testIsValidBeforeLoading (  ): void {
		
		self::assertTrue($this->objects()->valid());
		
	}
	
	public function testIsNotValidBeforeLoadingWithoutRows (  ): void {
		
		self::assertFalse($this->objects()->where('number', 9)->valid());
		
	}
	
	public function testSeekMovesToRow (  ): void {
		
		$objects = $this->objects()->order('number');
		$objects->seek(1);
		
		self::assertSame(2, $objects->current()->number);
		
	}
	
	public function testSeekMovesToRowAfterLoading (  ): void {
		
		$objects = $this->objects()->order('number');
		$objects->rewind();
		$objects->seek(1);
		
		self::assertSame(2, $objects->current()->number);
		
	}
	
	public function testSeekMovesToRowFromEnd (  ): void {
		
		$objects = $this->objects()->order('number');
		$objects->seek(-1);
		
		self::assertSame(3, $objects->current()->number);
		
	}
	
	public function testSeekMovesKey (  ): void {
		
		$objects = $this->objects()->order('number');
		$objects->seek(1);
		
		self::assertSame(1, $objects->key());
		
	}
	
	public function testSeekMakesPositionValid (  ): void {
		
		$objects = $this->objects()->order('number');
		$objects->seek(1);
		
		self::assertTrue($objects->valid());
		
	}
	
	public function testNextContinuesAfterSeek (  ): void {
		
		$objects = $this->objects()->order('number');
		$objects->seek(1);
		$objects->next();
		
		self::assertSame(3, $objects->current()->number);
		
	}
	
	public function testRejectedSeekKeepsPosition (  ): void {
		
		$objects = $this->objects()->order('number');
		$objects->seek(1);
		
		try {
			$objects->seek(3);
		} catch (OutOfBoundsException) {
			self::assertSame(2, $objects->current()->number);
		}
		
	}
	
	public function testSeekMovesRunningLoop (  ): void {
		
		$objects = $this->objects()->order('number');
		$numbers = [];
		
		foreach ($objects as $position => $object) {
			
			$numbers[] = $object->number;
			
			if ($position === 0) {
				$objects->seek(1);
			}
			
		}
		
		self::assertSame([1, 3], $numbers);
		
	}
	
	public function testSeekInLoopLeavesNextLoopAlone (  ): void {
		
		$objects = $this->objects()->order('number');
		
		foreach ($objects as $position => $object) {
			
			if ($position === 0) {
				$objects->seek(1);
			}
			
		}
		
		self::assertSame([1, 2, 3], $this->numbers($objects));
		
	}
	
	#[TestWith([3])]
	#[TestWith([-4])]
	public function testSeekRejectsPositionOutOfRange ( int $position ): void {
		
		$objects = $this->objects();
		
		$this->expectException(OutOfBoundsException::class);
		$this->expectExceptionMessage('Invalid position');
		
		$objects->seek($position);
		
	}
	
	public function testWhereAfterSeekFindsAllMatches (  ): void {
		
		$objects = $this->objects()->order('number');
		$objects->seek(2);
		$objects->where('number', '<', 3);
		
		self::assertSame([1, 2], $this->numbers($objects));
		
	}
	
	public function testOrderAfterSeekStartsAtFirstRow (  ): void {
		
		$objects = $this->objects()->order('number');
		$objects->seek(1);
		$objects->order('number', 'desc');
		
		self::assertSame([3, 2, 1], $this->numbers($objects));
		
	}
	
	public function testDeleteAfterSeekDeletesAllMatches (  ): void {
		
		$objects = $this->objects()->order('number');
		$objects->seek(2);
		$objects->delete();
		
		self::assertCount(0, $this->objects());
		
	}
	
	public function testSeekRejectsEmptyResult (  ): void {
		
		$objects = $this->objects()->where('number', 99);
		
		$this->expectException(OutOfBoundsException::class);
		
		$objects->seek(0);
		
	}
	
	public function testCounts (  ): void {
		
		self::assertCount(3, $this->objects());
		self::assertCount(0, $this->objects()->where('number', 99));
		self::assertSame(0, $this->objects()->limit(1, 50)->count());
		
	}
	
	#[TestWith([2, 0, 2])]
	#[TestWith([2, 2, 1])]
	#[TestWith([5, 0, 3])]
	public function testCountRespectsLimit ( int $limit, int $offset, int $count ): void {
		
		self::assertSame($count, $this->objects()->limit($limit, $offset)->count());
		
	}
	
	public function testKeepsCountOfZero (  ): void {
		
		$objects = $this->objects()->where('number', 9);
		$objects->count();
		
		$this->database->query('insert into `test_objects` (`id`, `number`) values (\'d\', 9)');
		
		self::assertSame(0, $objects->count());
		
	}
	
	public function testCountRespectsLimitSetAfterwards (  ): void {
		
		$objects = $this->objects();
		$objects->count();
		
		self::assertSame(2, $objects->limit(2)->count());
		
	}
	
	public function testCountRespectsWhereAddedAfterwards (  ): void {
		
		$objects = $this->objects();
		$objects->count();
		
		self::assertSame(1, $objects->where('number', 1)->count());
		
	}
	
	public function testCountRespectsAndAddedAfterwards (  ): void {
		
		$objects = $this->objects()->where('number', '>', 1);
		$objects->count();
		
		self::assertSame(1, $objects->and('number', 3)->count());
		
	}
	
	public function testCountRespectsOrAddedAfterwards (  ): void {
		
		$objects = $this->objects()->where('number', 1);
		$objects->count();
		
		self::assertSame(2, $objects->or('number', 2)->count());
		
	}
	
	public function testCountRespectsXorAddedAfterwards (  ): void {
		
		$objects = $this->objects()->where('number', '>', 1);
		$objects->count();
		
		self::assertSame(1, $objects->xor('number', 2)->count());
		
	}
	
	public function testCountRespectsGroupAddedAfterwards (  ): void {
		
		$objects = $this->objects();
		$objects->count();
		
		self::assertSame(1, $objects->group('update')->count());
		
	}
	
	public function testCountsGroups (  ): void {
		
		$this->database->query("update `test_objects` set `string` = 'one' where `id` = 'b'");
		$this->database->query("update `test_objects` set `string` = 'two' where `id` = 'c'");
		$this->database->query("insert into `test_objects` (`id`, `update`, `string`) values ('d', 1, 'three')");
		
		self::assertSame(3, $this->objects()->group('string')->count());
		
	}
	
	#[TestWith([2, 0, 2])]
	#[TestWith([2, 1, 3])]
	#[TestWith([5, 1, 3])]
	public function testLastRespectsLimit ( int $limit, int $offset, int $number ): void {
		
		self::assertSame($number, $this->objects()->order('number')->limit($limit, $offset)->last()->number);
		
	}
	
	public function testLimitOfZeroFindsNothing (  ): void {
		
		self::assertSame([], $this->numbers($this->objects()->limit(0)));
		
	}
	
	public function testLimitOfZeroCountsNothing (  ): void {
		
		self::assertSame(0, $this->objects()->limit(0)->count());
		
	}
	
	public function testFirstReturnsNullWithLimitOfZero (  ): void {
		
		self::assertNull($this->objects()->limit(0)->first());
		
	}
	
	public function testLastReturnsNullWithLimitOfZero (  ): void {
		
		self::assertNull($this->objects()->limit(0)->last());
		
	}
	
	public function testLimitOfZeroDeletesNothing (  ): void {
		
		$this->objects()->limit(0)->delete();
		
		self::assertCount(3, $this->objects());
		
	}
	
	public function testFirstRespectsOffset (  ): void {
		
		self::assertSame(2, $this->objects()->order('number')->limit(2, 1)->first()->number);
		
	}
	
	public function testFirstKeepsEarlierCount (  ): void {
		
		$objects = $this->objects();
		$objects->count();
		$objects->first();
		
		self::assertSame(3, $objects->count());
		
	}
	
	public function testSeekRespectsLimit (  ): void {
		
		$objects = $this->objects()->limit(2);
		
		$this->expectException(OutOfBoundsException::class);
		
		$objects->seek(2);
		
	}
	
	public function testCreatesObject (  ): void {
		
		$object = new TestObject($this->database);
		$object->number = 4;
		$object->string = "quotes \" ' and 😀";
		$object->store();
		
		$row = $this->row($object->id);
		
		self::assertSame(4, TestObject::decodeToken($object->id, TestObject::ALPHABET_WITHOUT_UPPERCASE));
		self::assertSame(4, $row['number']);
		self::assertSame("quotes \" ' and 😀", $row['string']);
		
	}
	
	public function testLoadingRowWithoutIdAddsNoRow (  ): void {
		
		$this->database->query("update `test_objects` set `id` = null where `id` = 'a'");
		
		$this->objects()->where('number', 1)->one();
		
		self::assertCount(3, $this->objects());
		
	}
	
	public function testLoadingRowWithoutIdSavesItsToken (  ): void {
		
		$this->database->query("update `test_objects` set `id` = null where `id` = 'a'");
		
		$object = $this->objects()->where('number', 1)->one();
		
		self::assertSame(TestObject::encodeToken(1, TestObject::ALPHABET_WITHOUT_UPPERCASE), $object->id);
		self::assertSame(1, $this->row($object->id)['number']);
		
	}
	
	public function testStoresChangeToRowLoadedWithoutId (  ): void {
		
		$this->database->query("update `test_objects` set `id` = null where `id` = 'a'");
		
		$object = $this->objects()->where('number', 1)->one();
		$object->string = 'changed';
		$object->store();
		
		self::assertSame('changed', $this->row($object->id)['string']);
		
	}
	
	public function testCreatesObjectWithOwnId (  ): void {
		
		$this->createObjectWithOwnId();
		
		self::assertSame(4, $this->row('own')['ai']);
		
	}
	
	public function testDuplicateOwnIdAddsNoRow (  ): void {
		
		$this->database->query('alter table `test_objects` add unique key (`id`(32))');
		$this->createObjectWithOwnId();
		$this->expectErrorLog();
		
		try {
			$this->createObjectWithOwnId();
			self::fail('Expected the duplicate to be rejected');
		} catch (DatabaseException) {
			self::assertCount(4, $this->objects());
		}
		
	}
	
	public function testStoresRelationsArraysAndStorage (  ): void {
		
		$object = $this->object('a');
		$object->object = $this->object('b');
		$object->array = ['key' => [1, 'é']];
		$object->extra = 'stored';
		$object->store();
		
		$row = $this->row('a');
		self::assertSame('test_objects#b', $row['object_obj']);
		self::assertSame('{"key":[1,"é"]}', $row['array_arr']);
		self::assertSame('{"extra":"stored"}', $row['storage_arr']);
		
		$reloaded = $this->object('a');
		self::assertSame(2, $reloaded->object->number);
		self::assertSame(['key' => [1, 'é']], $reloaded->array);
		self::assertSame('stored', $reloaded->extra);
		
	}
	
	public function testStoresDefaultValue (  ): void {
		
		$object = $this->createObjectWithDefaults();
		$object->store();
		
		self::assertSame('default', $this->row($object->id)['string']);
		
	}
	
	public function testStoresDefaultArray (  ): void {
		
		$object = $this->createObjectWithDefaults();
		self::assertSame(['default'], $object->array);
		$object->store();
		
		self::assertSame('["default"]', $this->row($object->id)['array_arr']);
		
	}
	
	public function testStoresDefaultExtraProperty (  ): void {
		
		$object = $this->createObjectWithDefaults();
		self::assertSame('default', $object->extra);
		$object->store();
		
		self::assertSame('{"extra":"default"}', $this->row($object->id)['storage_arr']);
		
	}
	
	public function testStoresValueInsteadOfDefault (  ): void {
		
		$object = $this->createObjectWithDefaults();
		$object->string = 'changed';
		$object->store();
		
		self::assertSame('changed', $this->row($object->id)['string']);
		
	}
	
	public function testStoresNull (  ): void {
		
		$object = $this->object('a');
		$object->string = null;
		$object->store();
		
		self::assertNull($this->row('a')['string']);
		
	}
	
	public function testStoresNullInReference (  ): void {
		
		$this->database->query("update `test_objects` set `object_obj` = 'test_objects#b' where `id` = 'a'");
		
		$object = $this->object('a');
		$object->object = null;
		$object->store();
		
		self::assertNull($this->row('a')['object_obj']);
		self::assertNull($object->object);
		
	}
	
	public function testStoresNullInReferenceAfterStoringIt (  ): void {
		
		$object = $this->object('a');
		$object->object = $this->object('b');
		$object->store();
		
		$object->object = null;
		$object->store();
		
		self::assertNull($this->row('a')['object_obj']);
		
	}
	
	public function testStoresReferenceAfterNull (  ): void {
		
		$this->database->query("update `test_objects` set `object_obj` = 'test_objects#b' where `id` = 'a'");
		
		$object = $this->object('a');
		$object->object = null;
		$object->store();
		
		$object->object = $this->object('c');
		$object->store();
		
		self::assertSame('test_objects#c', $this->row('a')['object_obj']);
		
	}
	
	public function testReadingMissingReferenceKeepsIt (  ): void {
		
		$this->database->query("update `test_objects` set `object_obj` = 'test_objects#missing' where `id` = 'a'");
		
		$object = $this->object('a');
		self::assertNull($object->object);
		$object->store();
		
		self::assertSame('test_objects#missing', $this->row('a')['object_obj']);
		
	}
	
	public function testStoresNullInArray (  ): void {
		
		$this->database->query("update `test_objects` set `array_arr` = '[\"value\"]' where `id` = 'a'");
		
		$object = $this->object('a');
		$object->array = null;
		$object->store();
		
		self::assertNull($this->row('a')['array_arr']);
		self::assertSame([], $object->array);
		
	}
	
	public function testStoresNullInsteadOfOldArray (  ): void {
		
		$this->addColumnsForOldValues();
		
		$object = $this->object('a');
		$object->tags = null;
		$object->store();
		
		self::assertSame([], $this->object('a')->tags);
		
	}
	
	public function testStoresFalseInNumberColumn (  ): void {
		
		$object = $this->object('a');
		$object->number = false;
		$object->store();
		
		self::assertSame(0, $this->row('a')['number']);
		
	}
	
	public function testStoresFloatWithFullPrecision (  ): void {
		
		$this->database->query('alter table `test_objects` add `ratio` double');
		
		$object = $this->object('a');
		$object->ratio = 0.12345678901234567;
		$object->store();
		
		self::assertSame(0.12345678901234567, $this->row('a')['ratio']);
		
	}
	
	public function testFindsFloatWithFullPrecision (  ): void {
		
		$this->database->query('alter table `test_objects` add `ratio` double');
		$this->database->query("update `test_objects` set `ratio` = 0.12345678901234567 where `id` = 'a'");
		
		self::assertSame([1], $this->numbers($this->objects()->where('ratio', 0.12345678901234567)));
		
	}
	
	public function testStoresWholeFloatInTextColumn (  ): void {
		
		$object = $this->object('a');
		$object->string = 5.0;
		$object->store();
		
		self::assertSame('5', $this->row('a')['string']);
		
	}
	
	public function testStoresTrueInNumberColumn (  ): void {
		
		$object = $this->object('a');
		$object->number = true;
		$object->store();
		
		self::assertSame(1, $this->row('a')['number']);
		
	}
	
	public function testStoresFalseInTextColumn (  ): void {
		
		$object = $this->object('a');
		$object->string = false;
		$object->store();
		
		self::assertSame('0', $this->row('a')['string']);
		
	}
	
	public function testFindsFalseInNumberColumn (  ): void {
		
		$this->database->query("update `test_objects` set `number` = 0 where `id` = 'a'");
		
		self::assertSame([0], $this->numbers($this->objects()->where('number', false)));
		
	}
	
	public function testFindsFalseInTextColumn (  ): void {
		
		$this->database->query("update `test_objects` set `string` = '0' where `id` = 'a'");
		
		self::assertSame([1], $this->numbers($this->objects()->where('string', false)));
		
	}
	
	public function testFalseDoesNotMatchEmptyText (  ): void {
		
		$this->database->query("update `test_objects` set `string` = '' where `id` = 'a'");
		
		self::assertSame([], $this->numbers($this->objects()->where('string', false)));
		
	}
	
	public function testStoresEmptyArrayAsNull (  ): void {
		
		$object = $this->object('a');
		$object->array = ['value'];
		$object->store();
		
		$object->array = [];
		$object->store();
		
		self::assertNull($this->row('a')['array_arr']);
		
	}
	
	public function testLoadingKeepsInvalidStorage (  ): void {
		
		$this->database->query("update `test_objects` set `storage_arr` = '{\"extra\":' where `id` = 'a'");
		
		$this->object('a')->store();
		
		self::assertSame('{"extra":', $this->row('a')['storage_arr']);
		
	}
	
	public function testLoadingKeepsStorageThatIsNotAnArray (  ): void {
		
		$this->database->query("update `test_objects` set `storage_arr` = '5' where `id` = 'a'");
		
		$this->object('a')->store();
		
		self::assertSame('5', $this->row('a')['storage_arr']);
		
	}
	
	public function testLoadingKeepsStorageFormatting (  ): void {
		
		$this->database->query("update `test_objects` set `storage_arr` = '{\"extra\": {}}' where `id` = 'a'");
		
		$this->object('a')->store();
		
		self::assertSame('{"extra": {}}', $this->row('a')['storage_arr']);
		
	}
	
	public function testReadingKeepsInvalidArray (  ): void {
		
		$this->database->query("update `test_objects` set `array_arr` = '[\"one\", \"tw' where `id` = 'a'");
		
		$object = $this->object('a');
		self::assertSame([], $object->array);
		$object->store();
		
		self::assertSame('["one", "tw', $this->row('a')['array_arr']);
		
	}
	
	public function testReadingKeepsArrayFormatting (  ): void {
		
		$this->database->query("update `test_objects` set `array_arr` = '[\"a/b\", \"c\"]' where `id` = 'a'");
		
		$object = $this->object('a');
		self::assertSame(['a/b', 'c'], $object->array);
		$object->store();
		
		self::assertSame('["a/b", "c"]', $this->row('a')['array_arr']);
		
	}
	
	public function testOtherChangeKeepsInvalidStorage (  ): void {
		
		$this->database->query("update `test_objects` set `storage_arr` = '{\"extra\":' where `id` = 'a'");
		
		$object = $this->object('a');
		$object->number = 9;
		$object->store();
		
		self::assertSame('{"extra":', $this->row('a')['storage_arr']);
		
	}
	
	public function testStoresNewArrayOverInvalidArray (  ): void {
		
		$this->database->query("update `test_objects` set `array_arr` = '[\"one\", \"tw' where `id` = 'a'");
		
		$object = $this->object('a');
		$object->array = ['new'];
		$object->store();
		
		self::assertSame('["new"]', $this->row('a')['array_arr']);
		
	}
	
	public function testStoringWholeFloatTwiceKeepsUpdateTime (  ): void {
		
		$object = $this->object('a');
		$object->array = [1.0];
		$object->store(TestObject::TIMESTAMP_WASTE_DISPOSAL + 50);
		$object->store(TestObject::TIMESTAMP_WASTE_DISPOSAL + 60);
		
		self::assertSame(50, $this->row('a')['update']);
		
	}
	
	public function testStoresChangedExtraPropertyAfterReload (  ): void {
		
		$object = $this->object('a');
		$object->extra = 'first';
		$object->store();
		
		$object = $this->object('a');
		$object->extra = 'second';
		$object->store();
		
		self::assertSame('{"extra":"second"}', $this->row('a')['storage_arr']);
		
	}
	
	public function testStoresExtraPropertyChangedTwice (  ): void {
		
		$object = $this->object('a');
		$object->extra = 'first';
		$object->store();
		
		$object->extra = 'second';
		$object->store();
		
		self::assertSame('{"extra":"second"}', $this->row('a')['storage_arr']);
		
	}
	
	public function testAppendsToLoadedArray (  ): void {
		
		$this->database->query("update `test_objects` set `array_arr` = '[\"one\"]' where `id` = 'a'");
		
		$object = $this->object('a');
		$object->array[] = 'two';
		$object->store();
		
		self::assertSame('["one","two"]', $this->row('a')['array_arr']);
		
	}
	
	public function testAppendsInsideLoadedArray (  ): void {
		
		$this->database->query("update `test_objects` set `array_arr` = '{\"key\":[\"one\"]}' where `id` = 'a'");
		
		$object = $this->object('a');
		$object->array['key'][] = 'two';
		$object->store();
		
		self::assertSame('{"key":["one","two"]}', $this->row('a')['array_arr']);
		
	}
	
	public function testAppendsToEmptyArrayColumn (  ): void {
		
		$object = $this->object('a');
		$object->array[] = 'one';
		$object->store();
		
		self::assertSame('["one"]', $this->row('a')['array_arr']);
		
	}
	
	public function testAppendsToArrayAfterStoring (  ): void {
		
		$object = $this->object('a');
		$object->array = ['one'];
		$object->store();
		$object->array[] = 'two';
		$object->store();
		
		self::assertSame('["one","two"]', $this->row('a')['array_arr']);
		
	}
	
	public function testLoadsArrayWithObject (  ): void {
		
		$this->database->query("update `test_objects` set `array_arr` = '[\"one\"]' where `id` = 'a'");
		
		self::assertSame(['one'], get_object_vars($this->object('a'))['array']);
		
	}
	
	public function testLoadingKeepsArrayFormatting (  ): void {
		
		$this->database->query("update `test_objects` set `array_arr` = '[\"a/b\", \"c\"]' where `id` = 'a'");
		
		$this->object('a')->store();
		
		self::assertSame('["a/b", "c"]', $this->row('a')['array_arr']);
		
	}
	
	public function testStoresArrayInExtraProperty (  ): void {
		
		$object = $this->object('a');
		$object->tags = ['x', 'é'];
		$object->store();
		
		self::assertSame('{"tags":["x","é"]}', $this->row('a')['storage_arr']);
		self::assertSame(['x', 'é'], $this->object('a')->tags);
		
	}
	
	public function testStoresChangedArrayInExtraProperty (  ): void {
		
		$object = $this->object('a');
		$object->tags = ['x'];
		$object->store();
		
		$object->tags[] = 'y';
		$object->store();
		
		self::assertSame(['x', 'y'], $this->object('a')->tags);
		
	}
	
	public function testStoresEmptyArrayInExtraProperty (  ): void {
		
		$object = $this->object('a');
		$object->tags = [];
		$object->store();
		
		self::assertSame([], $this->object('a')->tags);
		
	}
	
	public function testRemovesUnsetExtraProperty (  ): void {
		
		$object = $this->object('a');
		$object->extra = 'removed';
		$object->other = 'kept';
		$object->store();
		
		unset($object->extra);
		$object->store();
		
		self::assertSame('{"other":"kept"}', $this->row('a')['storage_arr']);
		
	}
	
	public function testRemovesUnsetExtraPropertyAfterReload (  ): void {
		
		$object = $this->object('a');
		$object->extra = 'removed';
		$object->store();
		
		$object = $this->object('a');
		unset($object->extra);
		$object->store();
		
		self::assertNull($this->row('a')['storage_arr']);
		
	}
	
	public function testKeepsExtraPropertySetToNull (  ): void {
		
		$object = $this->object('a');
		$object->extra = null;
		$object->store();
		
		self::assertSame('{"extra":null}', $this->row('a')['storage_arr']);
		
	}
	
	public function testReadsOldValueWhileColumnIsEmpty (  ): void {
		
		$this->addColumnsForOldValues();
		
		self::assertSame('old', $this->object('a')->title);
		
	}
	
	public function testReadsOldArrayWhileColumnIsEmpty (  ): void {
		
		$this->addColumnsForOldValues();
		
		self::assertSame(['old'], $this->object('a')->tags);
		
	}
	
	public function testReadsFilledColumnOverOldValue (  ): void {
		
		$this->addColumnsForOldValues();
		$this->database->query("update `test_objects` set `title` = 'column', `tags_arr` = '[\"column\"]' where `id` = 'a'");
		
		self::assertSame('column', $this->object('a')->title);
		
	}
	
	public function testReadsFilledArrayColumnOverOldValue (  ): void {
		
		$this->addColumnsForOldValues();
		$this->database->query("update `test_objects` set `title` = 'column', `tags_arr` = '[\"column\"]' where `id` = 'a'");
		
		self::assertSame(['column'], $this->object('a')->tags);
		
	}
	
	public function testStoresNewValueInAddedColumn (  ): void {
		
		$this->addColumnsForOldValues();
		
		$object = $this->object('a');
		$object->title = 'changed';
		$object->store();
		
		self::assertSame('changed', $this->row('a')['title']);
		
	}
	
	public function testStoresNewArrayInAddedColumn (  ): void {
		
		$this->addColumnsForOldValues();
		
		$object = $this->object('a');
		$object->tags = ['changed'];
		$object->store();
		
		self::assertSame('["changed"]', $this->row('a')['tags_arr']);
		
	}
	
	public function testStoresNullInsteadOfOldValue (  ): void {
		
		$this->addColumnsForOldValues();
		
		$object = $this->object('a');
		$object->title = null;
		$object->store();
		
		self::assertNull($this->object('a')->title);
		
	}
	
	public function testMovesOldValuesWithAnotherChange (  ): void {
		
		$this->addColumnsForOldValues();
		
		$object = $this->object('a');
		$object->number = 9;
		$object->store();
		
		$row = $this->row('a');
		self::assertSame('old', $row['title']);
		self::assertSame('["old"]', $row['tags_arr']);
		self::assertSame('{"extra":"kept"}', $row['storage_arr']);
		
	}
	
	public function testMovingKeepsFilledColumn (  ): void {
		
		$this->addColumnsForOldValues();
		$this->database->query("update `test_objects` set `title` = 'column', `tags_arr` = '[\"column\"]' where `id` = 'a'");
		
		$object = $this->object('a');
		$object->number = 9;
		$object->store();
		
		$row = $this->row('a');
		self::assertSame('column', $row['title']);
		self::assertSame('{"extra":"kept"}', $row['storage_arr']);
		
	}
	
	public function testMovesOldValuesWithChangedExtraProperty (  ): void {
		
		$this->addColumnsForOldValues();
		
		$object = $this->object('a');
		$object->extra = 'changed';
		$object->store();
		
		$row = $this->row('a');
		self::assertSame('old', $row['title']);
		self::assertSame('{"extra":"changed"}', $row['storage_arr']);
		
	}
	
	public function testLoadingDoesNotMoveOldValues (  ): void {
		
		$this->addColumnsForOldValues();
		$row = $this->row('a');
		
		$this->object('a')->store();
		
		self::assertSame($row, $this->row('a'));
		
	}
	
	public function testReadsOldFalseWhileColumnIsEmpty (  ): void {
		
		$this->database->query("update `test_objects` set `storage_arr` = '{\"flag\":false}' where `id` = 'a'");
		$this->database->query('alter table `test_objects` add `flag` tinyint');
		
		self::assertFalse($this->object('a')->flag);
		
	}
	
	public function testMovesOldFalseIntoNumberColumn (  ): void {
		
		$this->database->query("update `test_objects` set `storage_arr` = '{\"flag\":false}' where `id` = 'a'");
		$this->database->query('alter table `test_objects` add `flag` tinyint');
		
		$object = $this->object('a');
		$object->number = 9;
		$object->store();
		
		self::assertSame(0, $this->row('a')['flag']);
		
	}
	
	public function testKeepsOldValueThatDoesNotFitColumn (  ): void {
		
		$this->addColumnsForOldValues();
		$this->database->query("update `test_objects` set `storage_arr` = '{\"title\":[\"old\"]}' where `id` = 'a'");
		
		$object = $this->object('a');
		$object->title = 'changed';
		$object->store();
		
		$row = $this->row('a');
		self::assertSame('changed', $row['title']);
		self::assertSame('{"title":["old"]}', $row['storage_arr']);
		
	}
	
	public function testStoreWithUnchangedExtraPropertyKeepsUpdateTime (  ): void {
		
		$object = $this->object('a');
		$object->extra = 'first';
		$object->store(TestObject::TIMESTAMP_WASTE_DISPOSAL + 50);
		$object->store(TestObject::TIMESTAMP_WASTE_DISPOSAL + 60);
		
		self::assertSame(50, $this->row('a')['update']);
		
	}
	
	public function testStoresValueChangedBack (  ): void {
		
		$object = $this->object('a');
		$object->string = 'changed';
		$object->store();
		
		$object->string = 'one';
		$object->store();
		
		self::assertSame('one', $this->row('a')['string']);
		
	}
	
	public function testStoreUsesCurrentTime (  ): void {
		
		$_SERVER['REQUEST_TIME'] = TestObject::TIMESTAMP_WASTE_DISPOSAL + 50;
		$time = time();
		
		$object = $this->object('a');
		$object->string = 'changed';
		$object->store();
		
		self::assertGreaterThanOrEqual($time, $object->update);
		
	}
	
	public function testNewObjectUsesCurrentTime (  ): void {
		
		$_SERVER['REQUEST_TIME'] = TestObject::TIMESTAMP_WASTE_DISPOSAL + 50;
		$time = time();
		
		self::assertGreaterThanOrEqual($time, new TestObject($this->database)->update);
		
	}
	
	public function testStoreWithoutChangesKeepsUpdateTime (  ): void {
		
		$this->object('a')->store(TestObject::TIMESTAMP_WASTE_DISPOSAL + 50);
		
		self::assertSame(1, $this->row('a')['update']);
		
	}
	
	public function testStoreUsesGivenUpdateTime (  ): void {
		
		$object = $this->object('a');
		$object->string = 'changed';
		$object->store(TestObject::TIMESTAMP_WASTE_DISPOSAL + 50);
		
		self::assertSame(50, $this->row('a')['update']);
		
	}
	
	public function testDeletingReferencedObjectClearsReference (  ): void {
		
		$this->database->query("update `test_objects` set `object_obj` = 'test_objects#b' where `id` = 'a'");
		
		$object = $this->object('a');
		$object->object->delete();
		$object->store();
		
		self::assertNull($this->row('a')['object_obj']);
		
	}
	
	public function testStoresDeletedObjectAsNull (  ): void {
		
		$deleted = $this->object('b');
		$deleted->delete();
		
		$object = $this->object('a');
		$object->object = $deleted;
		$object->store();
		
		self::assertNull($this->row('a')['object_obj']);
		
	}
	
	public function testFindsByRelation (  ): void {
		
		$object = $this->object('a');
		$object->object = $this->object('b');
		$object->store();
		
		self::assertSame([1], $this->numbers($this->objects()->where('object', $this->object('b'))));
		
	}
	
	public function testFindsByUpdateTime (  ): void {
		
		$this->database->query("update `test_objects` set `update` = 50 where `id` = 'b'");
		
		$objects = $this->objects()->where('update', '>', TestObject::TIMESTAMP_WASTE_DISPOSAL + 10);
		
		self::assertSame([2], $this->numbers($objects));
		
	}
	
	public function testFindsMissingUpdateTime (  ): void {
		
		$this->database->query("update `test_objects` set `update` = null where `id` = 'b'");
		
		self::assertSame([2], $this->numbers($this->objects()->where('update', null)));
		
	}
	
	public function testFindsValuesThatAreNotNull (  ): void {
		
		self::assertSame([1, 2], $this->numbers($this->objects()->where('string', '!=', null)->order('number')));
		
	}
	
	public function testStoresChangesMadeWhileIterating (  ): void {
		
		foreach ($this->objects() as $object) {
			
			$object->string = 'changed';
			
		}
		
		unset($object);
		
		self::assertCount(3, $this->objects()->where('string', 'changed'));
		
	}
	
	public function testHandlesQuotesInIds (  ): void {
		
		$this->database->query("update `test_objects` set `id` = 'a\"b' where `id` = 'a'");
		
		$object = $this->object('a"b');
		$object->string = 'changed';
		$object->store();
		self::assertSame('changed', $this->row('a"b')['string']);
		
		$object->delete();
		self::assertCount(2, $this->objects());
		
	}
	
	public function testDeletesWithOneQuery (  ): void {
		
		$before = $this->countDeletes();
		
		$this->objects()->delete();
		
		self::assertSame(1, $this->countDeletes() - $before);
		
	}
	
	public function testDeleteRespectsOrderAndLimit (  ): void {
		
		$this->objects()->order('number', 'desc')->limit(1, 1)->delete();
		
		self::assertSame([1, 3], $this->numbers($this->objects()));
		
	}
	
	public function testDeleteRespectsGroup (  ): void {
		
		$this->database->query("insert into `test_objects` (`id`, `number`) values ('d', 3)");
		
		$this->objects()->group('number')->delete();
		
		self::assertSame([3], $this->numbers($this->objects()));
		
	}
	
	public function testDeleteClearsLoadedRows (  ): void {
		
		$objects = $this->objects();
		$this->numbers($objects);
		
		$objects->delete();
		
		self::assertSame([], $this->numbers($objects));
		
	}
	
	public function testDeleteCallsCustomMethod (  ): void {
		
		new KeptObjects($this->database)->where('number', 1)->delete();
		
		self::assertSame('deleted', $this->objects()->where('number', 1)->one()->string);
		
	}
	
	public function testCountsNothingAfterDelete (  ): void {
		
		$objects = $this->objects();
		$objects->delete();
		
		self::assertCount(0, $objects);
		
	}
	
	public function testSecondLoopFindsSavedChanges (  ): void {
		
		$objects = $this->objects()->order('ai');
		
		foreach ($objects as $object) {
			
			$object->number = 9;
			$object->store();
			
		}
		
		self::assertSame([9, 9, 9], $this->numbers($objects));
		
	}
	
	public function testSecondLoopStoresValueChangedBack (  ): void {
		
		$objects = $this->objects()->where('id', 'a');
		
		foreach ($objects as $object) {
			
			$object->number = 9;
			$object->store();
			
		}
		
		foreach ($objects as $object) {
			
			$object->number = 1;
			$object->store();
			
		}
		
		self::assertSame(1, $this->row('a')['number']);
		
	}
	
	public function testFirstAfterLoopFindsSavedChange (  ): void {
		
		$objects = $this->objects()->where('id', 'a');
		
		foreach ($objects as $object) {
			
			$object->number = 9;
			$object->store();
			
		}
		
		self::assertSame(9, $objects->first()->number);
		
	}
	
	public function testLastAfterLoopFindsRemainingObject (  ): void {
		
		$objects = $this->objects()->order('number');
		
		foreach ($objects as $object) {
			
			if ($object->number === 3) {
				$object->delete();
			}
			
		}
		
		self::assertSame(2, $objects->last()->number);
		
	}
	
	public function testDeletesMatchingObjects (  ): void {
		
		$this->objects()->where('number', '>', 1)->delete();
		
		self::assertSame([1], $this->numbers($this->objects()));
		
	}
	
	public function testDeleteAfterRejectedWhereKeepsOtherRows (  ): void {
		
		$objects = $this->objects()->where('number', 3);
		
		try {
			$objects->where('number', 'like', 1);
			self::fail('Expected the condition to be rejected');
		} catch (InvalidArgumentException) {
			$objects->delete();
		}
		
		self::assertSame([1, 2], $this->numbers($this->objects()));
		
	}
	
	#[TestWith(['object'])]
	#[TestWith(['array'])]
	#[TestWith(['unknown'])]
	public function testDeletedObjectReturnsNull ( string $property ): void {
		
		$object = $this->object('a');
		$object->delete();
		
		self::assertNull($object->$property);
		
	}
	
	public function testDeletedObjectHasNoProperties (  ): void {
		
		$object = $this->object('a');
		$object->delete();
		
		self::assertFalse(isset($object->object));
		
	}
	
	public function testRefusesStackedQueries (  ): void {
		
		$this->expectException(DatabaseException::class);
		$this->expectErrorLog();
		
		$this->database->query('select 1; select 2');
		
	}
	
	private function createObjectWithOwnId (  ): StoredObject {
		
		return new class ($this->database) extends StoredObject {
			
			protected const TABLE_NAME = 'test_objects';
			
			public ?string $id = 'own';
			
		};
		
	}
	
	private function addColumnsForOldValues (  ): void {
		
		$object = $this->object('a');
		$object->title = 'old';
		$object->tags = ['old'];
		$object->extra = 'kept';
		$object->store();
		
		$this->database->query('alter table `test_objects` add `title` text, add `tags_arr` text');
		
	}
	
	private function countDeletes (  ): int {
		
		return (int)$this->database->query("show session status like 'Com_delete'")->fetchColumn(1);
		
	}
	
	private function createObjectWithDefaults (  ): StoredObject {
		
		return new class ($this->database) extends StoredObject {
			
			protected const string TABLE_NAME = 'test_objects';
			
			public ?string $string = 'default';
			public ?string $array_arr = '["default"]';
			protected ?string $storage_arr = '{"extra":"default"}';
			
		};
		
	}
	
	private function objects (  ): TestObjects {
		
		return new TestObjects($this->database);
		
	}
	
	private function object ( string $id ): TestObject {
		
		return $this->objects()->where('id', $id)->one();
		
	}
	
	/** @return list<int> */
	private function numbers ( TestObjects $objects ): array {
		
		$numbers = [];
		
		foreach ($objects as $object) {
			
			$numbers[] = $object->number;
			
		}
		
		return $numbers;
		
	}
	
	/** @return array<string, int|string|null> */
	private function row ( string $id ): array {
		
		return $this->database
			->executeStatement('select * from `test_objects` where `id` = ?', [$id])
			->fetch(DatabaseConnection::FETCH_ASSOC);
		
	}
	
}
