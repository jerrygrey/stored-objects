<?php

require_once('/origin/libraries/database/database_connection.php');

$db = new database_connection;

try {
	
	$db->query('drop table `test_objects`');
	
} catch (Exception $e) {
	
	// do nothing
	
}

$sql = <<<'SQL'
	CREATE TABLE `test_objects` (
		`id` text COLLATE utf8mb4_bin DEFAULT NULL,
		`ai` int(11) unsigned NOT NULL AUTO_INCREMENT,
		`update` int(11) unsigned DEFAULT NULL,
		`number` int(11) unsigned DEFAULT NULL,
		`string` text COLLATE utf8mb4_bin,
		`array_arr` text COLLATE utf8mb4_bin,
		`object_obj` text COLLATE utf8mb4_bin,
		`storage_arr` text COLLATE utf8mb4_bin,
		KEY `id` (`id`(191)),
		KEY `ai` (`ai`),
		KEY `object_obj` (`object_obj`(191))
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
SQL;

$db->query($sql);

$db = null;
