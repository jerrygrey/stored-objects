<?php

declare(strict_types=1);

namespace StoredObjects;

use Closure;
use PDO;
use Pdo\Mysql;
use PDOException;
use PDOStatement;
use SensitiveParameter;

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
		
		$this->guard('connect', fn (  ) => parent::__construct(
			$dsn, ini_get('mysqli.default_user'), ini_get('mysqli.default_pw'), static::OPTIONS
		));
		
	}
	
	public function query (
		#[SensitiveParameter] string $query,
		?int $fetchMode = null,
		mixed ...$fetchModeArgs
	): PDOStatement|false {
		
		return $this->guard('query', fn (  ) => parent::query($query, $fetchMode, ...$fetchModeArgs));
		
	}
	
	public function executeStatement (
		#[SensitiveParameter] string $sql,
		#[SensitiveParameter] array $data
	): PDOStatement {
		
		return $this->guard('statement', function (  ) use ( $sql, $data ): PDOStatement {
			
			$stmt = $this->prepare($sql);
			
			foreach ($data as $index => $value) {
				
				if ($value === false) {
					$value = '0';
				}
				
				$stmt->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
				
			}
			
			$stmt->execute();
			
			return $stmt;
			
		});
		
	}
	
	private function guard ( string $operation, #[SensitiveParameter] Closure $action ): mixed {
		
		try {
			
			return $action();
			
		} catch (PDOException $exception) {
			
			error_log(json_encode([
				'event' => 'database_error',
				'operation' => $operation,
				'sqlstate' => $exception->errorInfo[0] ?? null,
				'code' => $exception->errorInfo[1] ?? null
			], JSON_THROW_ON_ERROR));
			
			throw new DatabaseException();
			
		}
		
	}
	
}
