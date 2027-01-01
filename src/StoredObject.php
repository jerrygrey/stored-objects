<?php

declare(strict_types=1);

namespace StoredObjects;

use AllowDynamicProperties;
use InvalidArgumentException;
use ReflectionClass;
use ReflectionFunction;
use ReflectionNamedType;
use ReflectionProperty;
use Sqids\Sqids;
use UnexpectedValueException;

#[AllowDynamicProperties]
abstract class StoredObject {
	
	const int TIMESTAMP_WASTE_DISPOSAL = 1656597600;
	
	const array RESERVED_PROPERTIES = ['id', 'ai', 'update', 'database', 'original'];
	
	const int JSON_OPTIONS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE;
	
	const string SQL_INSERT = 'insert into `%s` set `ai` = DEFAULT, `update` = %d';
	const string SQL_INSERT_WITH_ID = 'insert into `%s` set `ai` = DEFAULT, `update` = %d, `id` = ?';
	const string SQL_IDENT = 'update `%s` set `id` = ? where `ai` = ? and `id` is null';
	const string SQL_UPDATE = 'update `%s` set %s = ? where `id` = ?';
	const string SQL_DELETE = 'delete from `%s` where `id` = ?';
	
	const int TOKEN_LENGTH = 8;
	
	const string ALPHABET_WITHOUT_UPPERCASE = 'abcdefghijklmnopqrstuvwxyz1234567890';
	const string ALPHABET_WITH_UPPERCASE = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ1234567890';
	
	public protected(set) ?string $id = null;
	public ?int $update = null;
	
	protected ?int $ai = null;
	protected ?DatabaseConnection $database = null;
	protected ?array $original = [];
	
	public function __construct ( DatabaseConnection $database ) {
		
		$this->database = $database;
		
		$new = empty($this->ai);
		
		$this->createIdent();
		
		$this->storeOriginal();
		
		if ($new) {
			$this->markDefaultsAsChanged();
		}
		
		$this->update += static::TIMESTAMP_WASTE_DISPOSAL;
		
	}
	
	public static function fromRow ( DatabaseConnection $database, array $row ): static {
		
		$object = (new ReflectionClass(static::class))->newInstanceWithoutConstructor();
		
		foreach ($row as $name => $value) {
			$object->$name = static::convertToProperty((string)$name, $value);
		}
		
		$object->__construct($database);
		
		return $object;
		
	}
	
	public function __destruct (  ) {
		
		if ($this->database !== null) {
			$this->store();
		}
		
		$this->clear();
		
	}
	
	public function __isset ( string $name ): bool {
		
		$this->__get($name);
		
		return !empty($this->$name);
		
	}
	
	public function __get ( string $name ): mixed {
		
		$object = $name.'_obj';
		
		if (!empty($this->original[$object])) {
			
			list($object, $id) = explode('#', $this->original[$object]);
			
			$object = $this->createCollection($object);
			
			$object->where('id', $id);
			
			$object = $object->one();
			
			if ($object !== null) {
				$this->$name = $object;
			}
			
			return $object;
			
		}
		
		$array = $name.'_arr';
		
		if (array_key_exists($array, $this->original)) {
			
			$this->$name = $this->decodeArray($this->original[$array]);
			
			return $this->$name;
			
		}
		
		return null;
		
	}
	
	public function __toString (  ): string {
		
		return static::SIBLING.'#'.$this->id;
		
	}
	
	public function __debugInfo (  ): array {
		
		$array = [];
		
		foreach ($this as $name => $value) {
			
			if (in_array($name, static::RESERVED_PROPERTIES, true)) {
				continue;
			}
			
			if ($value instanceof StoredObject) {
				
				$array[$name] = (string)$value;
				
			} else {
				
				$array[$name] = $value;
				
			}
			
		}
		
		return $array;
		
	}
	
	public function store ( ?int $override = null ): void {
		
		if ($this->isDeleted()) return;
		
		$this->collectStorage();
		
		$this->clearColumns();
		
		if (empty($this->findChanges($this->originalWithOldValues())[0])) return;
		
		[ $keys, $data ] = $this->findChanges($this->original);
		
		$this->update = !empty($override) ? $override : time();
		
		$keys[] = '`update`';
		
		$data[] = $this->update - static::TIMESTAMP_WASTE_DISPOSAL;
		
		$data[] = $this->id;
		
		$this->database->executeStatement(
			sprintf(static::SQL_UPDATE, static::TABLE_NAME, implode(', ', $keys)), $data
		);
		
		$this->storeOriginal();
		
	}
	
	public function delete (  ): void {
		
		if ($this->isDeleted()) return;
		
		$this->database->executeStatement(
			sprintf(static::SQL_DELETE, static::TABLE_NAME), [ $this->id ]
		);
		
		$this->clear();
		
	}
	
	protected function isDeleted (  ): bool {
		
		return empty($this->id);
		
	}
	
	protected function clear (  ): void {
		
		$this->id = null;
		
		foreach ($this as $name => $value) {
			$this->{$name} = null;
		}
		
		$this->original = [];
		
	}
	
	/** Converts the numbers and text that the database returns for `bool` and `float` properties. */
	private static function convertToProperty ( string $name, mixed $value ): mixed {
		
		if ($value === null or !property_exists(static::class, $name)) {
			return $value;
		}
		
		$type = (new ReflectionProperty(static::class, $name))->getType();
		
		return match ($type instanceof ReflectionNamedType ? $type->getName() : null) {
			'bool' => (bool)$value,
			'float' => (float)$value,
			default => $value
		};
		
	}
	
	private function createCollection ( string $function ): StoredObjects {
		
		$type = function_exists($function) ? (new ReflectionFunction($function))->getReturnType() : null;
		
		if (!$type instanceof ReflectionNamedType or !is_a($type->getName(), StoredObjects::class, true)) {
			throw new UnexpectedValueException('Invalid reference');
		}
		
		return $function($this->database);
		
	}
	
	private function collectStorage (  ): void {
		
		if (!array_key_exists('storage_arr', $this->original)) return;
		
		foreach ($this as $name => $value) {
			
			if (in_array($name, static::RESERVED_PROPERTIES, true)) {
				continue;
			}
			
			if ($this->hasColumn($name)) {
				continue;
			}
			
			$this->storage[$name] = $value;
			
		}
		
		$properties = get_object_vars($this);
		
		$this->storage = array_filter(
			$this->storage,
			fn ( int|string $name ): bool => array_key_exists($name, $properties) or $this->hasColumn((string)$name),
			ARRAY_FILTER_USE_KEY
		);
		
	}
	
	/** Passes null on to the `_obj` or `_arr` column of a property. */
	private function clearColumns (  ): void {
		
		foreach ($this as $name => $value) {
			
			if ($value !== null or array_key_exists($name, $this->original)) {
				continue;
			}
			
			foreach ([ $name.'_obj', $name.'_arr' ] as $column) {
				
				if (array_key_exists($column, $this->original)) {
					
					$this->$column = null;
					
					unset($this->$name);
					
				}
				
			}
			
		}
		
	}
	
	private function hasColumn ( string $name ): bool {
		
		return array_key_exists($name, $this->original)
			or array_key_exists($name.'_obj', $this->original)
			or array_key_exists($name.'_arr', $this->original);
		
	}
	
	/** @return array<string, mixed> values in `storage_arr` that now have their own column */
	private function findOldValues ( array $storage ): array {
		
		$old = [];
		
		foreach ($storage as $name => $value) {
			
			[ $column ] = $this->convertToColumn((string)$name, $value);
			
			if (array_key_exists($column, $this->original)) {
				$old[$name] = $value;
			}
			
		}
		
		return $old;
		
	}
	
	/** @return array<string, mixed> */
	private function originalWithOldValues (  ): array {
		
		$original = $this->original;
		
		$storage = $this->decodeArray($original['storage_arr'] ?? null);
		
		$old = $this->findOldValues($storage);
		
		if (empty($old)) {
			return $original;
		}
		
		foreach ($old as $name => $value) {
			
			[ $column, $value ] = $this->convertToColumn((string)$name, $value);
			
			$original[$column] ??= $value;
			
		}
		
		[ , $original['storage_arr'] ] = $this->convertToColumn('storage', array_diff_key($storage, $old));
		
		return $original;
		
	}
	
	/** @return array{list<string>, list<mixed>} */
	private function findChanges ( array $original ): array {
		
		$storage = array_key_exists('storage_arr', $this->original) ? $this->storage : [];
		
		$keys = [];
		
		$data = [];
		
		foreach ($this as $name => $value) {
			
			if (in_array($name, static::RESERVED_PROPERTIES, true)) {
				continue;
			}
			
			if (!$value instanceof StoredObject and array_key_exists($name, $storage) and !$this->hasColumn($name)) {
				continue;
			}
			
			$array = is_array($value) ? $value : null;
			
			[ $column, $value ] = $this->convertToColumn($name, $value);
			
			if (($original[$column] ?? null) === $value) {
				continue;
			}
			
			if ($array !== null and $this->decodeArray($original[$column] ?? null) === $array) {
				continue;
			}
			
			if (!preg_match(StoredObjects::IDENTIFIER_PATTERN, $column)) {
				throw new InvalidArgumentException('Invalid column name');
			}
			
			if ($value === null) {
				
				$keys[] = "`{$column}` = null";
				
			} else {
				
				$keys[] = "`{$column}` = ?";
				
				$data[] = $value;
				
			}
			
		}
		
		return [ $keys, $data ];
		
	}
	
	private function decodeArray ( ?string $json ): array {
		
		$array = json_decode($json ?? '[]', true);
		
		return is_array($array) ? $array : [];
		
	}
	
	/** @return array{string, mixed} */
	private function convertToColumn ( string $name, mixed $value ): array {
		
		if ($value instanceof StoredObject) {
			return [ $name.'_obj', !$value->isDeleted() ? (string)$value : null ];
		}
		
		if (is_array($value)) {
			return [ $name.'_arr', !empty($value) ? json_encode($value, static::JSON_OPTIONS) : null ];
		}
		
		return [ $name, $value ];
		
	}
	
	protected function storeOriginal (  ): void {
		
		$storage = $this->storage ?? [];
		
		foreach ($this as $name => $value) {
			
			if (in_array($name, static::RESERVED_PROPERTIES, true)) {
				continue;
			}
			
			if (array_key_exists($name, $storage) and !$this->hasColumn($name)) {
				continue;
			}
			
			[ $name, $value ] = $this->convertToColumn($name, $value);
			
			if (substr($name, -4) === '_obj' or substr($name, -4) === '_arr') {
				unset($this->$name);
			}
			
			$this->original[$name] = $value;
			
		}
		
		$this->loadArrays();
		
		if (array_key_exists('storage_arr', $this->original)) {
			
			$this->restoreStorage();
			
		}
		
	}
	
	/** A new row is empty, so the defaults of the class still have to be stored. */
	private function markDefaultsAsChanged (  ): void {
		
		foreach ($this->original as $name => $value) {
			
			if ($value !== null and (str_ends_with($name, '_obj') or str_ends_with($name, '_arr'))) {
				$this->__get(substr($name, 0, -4));
			}
			
		}
		
		$this->original = array_fill_keys(array_keys($this->original), null);
		
	}
	
	private function restoreStorage (  ): void {
		
		$old = $this->findOldValues($this->storage);
		
		foreach ($old as $name => $value) {
			
			[ $column ] = $this->convertToColumn((string)$name, $value);
			
			if ($this->original[$column] === null) {
				$this->$name = $value;
			}
			
		}
		
		foreach ($this->storage as $name => $value) {
			
			if (!$this->hasColumn((string)$name)) {
				$this->$name = $value;
			}
			
		}
		
		$this->storage = array_diff_key($this->storage, $old);
		
	}
	
	private function loadArrays (  ): void {
		
		foreach ($this->original as $column => $value) {
			
			$name = substr($column, 0, -4);
			
			if (str_ends_with($column, '_arr') and !property_exists($this, $name)) {
				$this->$name = $this->decodeArray($value);
			}
			
		}
		
	}
	
	protected function createIdent ( bool $force = false ): string {
		
		if (!$force and !empty($this->ai)) {
			return !empty($this->id) ? $this->id : $this->assignToken();
		}
		
		$this->update = time() - static::TIMESTAMP_WASTE_DISPOSAL;
		
		if (!$force and !empty($this->id)) {
			
			$this->database->executeStatement(
				sprintf(static::SQL_INSERT_WITH_ID, static::TABLE_NAME, $this->update), [ $this->id ]
			);
			
			$this->ai = (int)$this->database->lastInsertId();
			
			return $this->id;
			
		}
		
		$this->database->query(
			sprintf(static::SQL_INSERT, static::TABLE_NAME, $this->update)
		);
		
		$this->ai = (int)$this->database->lastInsertId();
		
		return $this->assignToken();
		
	}
	
	private function assignToken (  ): string {
		
		$token = static::encodeToken($this->ai, static::ALPHABET_WITHOUT_UPPERCASE);
		
		$this->database->executeStatement(
			sprintf(static::SQL_IDENT, static::TABLE_NAME), [ $token, $this->ai ]
		);
		
		$this->id = $token;
		
		return $token;
		
	}
	
	public static function encodeToken ( int $seed, string $alphabet ): string {
		
		return (new Sqids($alphabet, static::TOKEN_LENGTH))->encode([ $seed ]);
		
	}
	
	public static function decodeToken ( string $token, string $alphabet ): ?int {
		
		return (new Sqids($alphabet, static::TOKEN_LENGTH))->decode($token)[0] ?? null;
		
	}
	
}
