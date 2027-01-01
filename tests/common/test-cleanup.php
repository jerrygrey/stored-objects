<?php

require_once('/origin/libraries/database/database_connection.php');

$db = new database_connection;

try {
	
	$db->query('drop table `test_objects`');
	
} catch (Exception $e) {
	
	// do nothing
	
}

$db = null;
