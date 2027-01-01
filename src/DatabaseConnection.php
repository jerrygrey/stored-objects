<?php

namespace StoredObjects;

use PDO;
use Pdo\Mysql;
use PDOStatement;

class DatabaseConnection extends PDO {
	
	const DSN = 'mysql:host=%s;port=%s;unix_socket=%s;dbname=db';
	
	const OPTIONS = [
		PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
		PDO::ATTR_EMULATE_PREPARES => false,
		Mysql::ATTR_MULTI_STATEMENTS => false
	];
	
	public function __construct (  ) {
		
		$dsn = sprintf(
			static::DSN,
			ini_get('mysqli.default_host') ?: 'localhost',
			ini_get('mysqli.default_port'),
			ini_get('mysqli.default_socket')
		);
		
		parent::__construct(
			$dsn, ini_get('mysqli.default_user'), ini_get('mysqli.default_pw'), static::OPTIONS
		);
		
	}
	
	public function executeStatement ( string $sql, array $data ): PDOStatement {
		
		$stmt = $this->prepare($sql);
		
		foreach ($data as $index => $value) {
			
			$stmt->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
			
		}
		
		$stmt->execute();
		
		return $stmt;
		
	}
	
}
