<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use StoredObjects\StoredObject;

final class TestObject extends StoredObject {
	
	public const SIBLING = 'test_objects';
	
	protected const TABLE_NAME = 'test_objects';
	
	public $number;
	public $string;
	public $array_arr;
	public $object_obj;
	
	protected $storage_arr;
	
	public static function encodeToken ( $seed, $alphabet ): string {
		
		return 'token' . $seed;
		
	}
	
}
