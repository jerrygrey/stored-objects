<?php

declare(strict_types=1);

namespace StoredObjects;

use Iterator;
use PDO;
use PDOStatement;
use SensitiveParameter;

class DatabaseStatement extends PDOStatement {
	
	use GuardsDatabase;
	
	public function execute ( #[SensitiveParameter] ?array $params = null ): bool {
		
		return $this->guard('statement', fn (  ) => parent::execute($params));
		
	}
	
	public function bindValue ( string|int $param, #[SensitiveParameter] mixed $value, int $type = PDO::PARAM_STR ): bool {
		
		return $this->guard('statement', fn (  ) => parent::bindValue($param, $value, $type));
		
	}
	
	public function bindParam (
		string|int $param,
		#[SensitiveParameter] mixed &$var,
		int $type = PDO::PARAM_STR,
		int $maxLength = 0,
		mixed $driverOptions = null
	): bool {
		
		return $this->guard('statement', function (  ) use ( $param, &$var, $type, $maxLength, $driverOptions ): bool {
			
			return parent::bindParam($param, $var, $type, $maxLength, $driverOptions);
			
		});
		
	}
	
	public function bindColumn (
		string|int $column,
		mixed &$var,
		int $type = PDO::PARAM_STR,
		int $maxLength = 0,
		mixed $driverOptions = null
	): bool {
		
		return $this->guard('statement', function (  ) use ( $column, &$var, $type, $maxLength, $driverOptions ): bool {
			
			return parent::bindColumn($column, $var, $type, $maxLength, $driverOptions);
			
		});
		
	}
	
	public function fetch (
		int $mode = PDO::FETCH_DEFAULT,
		int $cursorOrientation = PDO::FETCH_ORI_NEXT,
		int $cursorOffset = 0
	): mixed {
		
		return $this->guard('statement', fn (  ) => parent::fetch($mode, $cursorOrientation, $cursorOffset));
		
	}
	
	public function fetchAll ( int $mode = PDO::FETCH_DEFAULT, mixed ...$args ): array {
		
		return $this->guard('statement', fn (  ) => parent::fetchAll($mode, ...$args));
		
	}
	
	public function fetchColumn ( int $column = 0 ): mixed {
		
		return $this->guard('statement', fn (  ) => parent::fetchColumn($column));
		
	}
	
	public function fetchObject ( ?string $class = 'stdClass', array $constructorArgs = [] ): object|false {
		
		return $this->guard('statement', fn (  ) => parent::fetchObject($class, $constructorArgs));
		
	}
	
	public function nextRowset (  ): bool {
		
		return $this->guard('statement', fn (  ) => parent::nextRowset());
		
	}
	
	public function getAttribute ( int $name ): mixed {
		
		return $this->guard('statement', fn (  ) => parent::getAttribute($name));
		
	}
	
	public function setAttribute ( int $attribute, mixed $value ): bool {
		
		return $this->guard('statement', fn (  ) => parent::setAttribute($attribute, $value));
		
	}
	
	public function getIterator (  ): Iterator {
		
		$rows = $this->guard('statement', fn (  ) => parent::getIterator());
		
		while ($this->guard('statement', fn (  ) => $rows->valid())) {
			
			yield $rows->key() => $rows->current();
			
			$this->guard('statement', fn (  ) => $rows->next());
			
		}
		
	}
	
}
