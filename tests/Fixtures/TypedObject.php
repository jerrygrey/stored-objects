<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use StoredObjects\StoredObject;

final class TypedObject extends StoredObject {
	
	public const string SIBLING = 'typed_objects';
	
	protected const string TABLE_NAME = 'typed_objects';
	
	public ?string $name = null;
	public ?bool $active = null;
	public ?float $price = null;
	public ?int $number = null;
	
}
