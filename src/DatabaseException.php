<?php

declare(strict_types=1);

namespace StoredObjects;

use RuntimeException;

final class DatabaseException extends RuntimeException {
	
	public function __construct (  ) {
		
		parent::__construct('Database operation failed');
		
	}
	
}
