<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use StoredObjects\StoredObject;

final class KeptObject extends StoredObject {
	
	public const string SIBLING = 'kept_objects';
	
	protected const string TABLE_NAME = 'test_objects';
	
	public function delete (  ): void {
		
		$this->string = 'deleted';
		
		$this->store();
		
	}
	
}
