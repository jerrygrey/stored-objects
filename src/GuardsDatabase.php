<?php

declare(strict_types=1);

namespace StoredObjects;

use Closure;
use PDOException;
use SensitiveParameter;

trait GuardsDatabase {
	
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
