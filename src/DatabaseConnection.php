<?php

declare(strict_types=1);

namespace StoredObjects;

use PDO;
use Pdo\Mysql;
use PDOStatement;
use SensitiveParameter;

class DatabaseConnection extends PDO {
	
	use GuardsDatabase;
	
	const string DSN = 'mysql:host=%s;port=%s;unix_socket=%s;dbname=db;charset=utf8mb4';
	
	const array OPTIONS = [
		PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
		PDO::ATTR_EMULATE_PREPARES => false,
		PDO::ATTR_STATEMENT_CLASS => [ DatabaseStatement::class ],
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
	
	public function exec ( #[SensitiveParameter] string $statement ): int|false {
		
		return $this->guard('exec', fn (  ) => parent::exec($statement));
		
	}
	
	public function prepare ( #[SensitiveParameter] string $query, array $options = [] ): PDOStatement|false {
		
		return $this->guard('prepare', fn (  ) => parent::prepare($query, $options));
		
	}
	
	public function beginTransaction (  ): bool {
		
		return $this->guard('begin', fn (  ) => parent::beginTransaction());
		
	}
	
	public function commit (  ): bool {
		
		return $this->guard('commit', fn (  ) => parent::commit());
		
	}
	
	public function rollBack (  ): bool {
		
		return $this->guard('rollback', fn (  ) => parent::rollBack());
		
	}
	
	public function getAttribute ( int $attribute ): mixed {
		
		return $this->guard('attribute', fn (  ) => parent::getAttribute($attribute));
		
	}
	
	public function executeStatement (
		#[SensitiveParameter] string $sql,
		#[SensitiveParameter] array $data
	): PDOStatement {
		
		return $this->guard('statement', function (  ) use ( $sql, $data ): PDOStatement {
			
			$stmt = parent::prepare($sql);
			
			foreach ($data as $index => $value) {
				
				if ($value === false) {
					$value = '0';
				}
				
				if (is_float($value) and is_finite($value)) {
					$value = json_encode($value, JSON_THROW_ON_ERROR);
				}
				
				$stmt->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
				
			}
			
			$stmt->execute();
			
			return $stmt;
			
		});
		
	}
	
}
