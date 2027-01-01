<?php

require_once('/origin/libraries/stored_objects/stored_objects.php');

class test_objects extends stored_objects {
	
	const sibling = 'test_object';
	
}

class test_object extends stored_object {
	
	const sibling = 'test_objects';
	
	public $number;
	public $string;
	public $array_arr;
	public $object_obj;
	protected $storage_arr;
	
}

function test_objects ( database_connection $db ) {
	return new test_objects($db);
}
