<?php

namespace StoredObjects;

use AllowDynamicProperties;
use ReflectionClass;
use sqids;

#[AllowDynamicProperties]
abstract class StoredObject {
	
	const TIMESTAMP_WASTE_DISPOSAL = 1656597600;
	
	const RESERVED_PROPERTIES = ['id', 'ai', 'update', 'database', 'original'];
	
	const JSON_OPTIONS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE;
	
	const SQL_INSERT = 'insert into `%s` set `ai` = DEFAULT, `update` = %d';
	const SQL_IDENT = 'update `%s` set `id` = ? where `ai` = ? and `id` is null';
	const SQL_UPDATE = 'update `%s` set %s = ? where `id` = ?';
	const SQL_DELETE = 'delete from `%s` where `id` = ?';
	
	const ALPHABET_WITHOUT_UPPERCASE = 'abcdefghijklmnopqrstuvwxyz1234567890';
	const ALPHABET_WITH_UPPERCASE = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ1234567890';
	
	public $id;
	public $update;
	
	protected $ai;
	protected $database;
	protected $original = [];
	
	public function __construct ( DatabaseConnection $database ) {
		
		$this->database = $database;
		
		$this->createIdent();
		
		$this->storeOriginal();
		
		$this->update += static::TIMESTAMP_WASTE_DISPOSAL;
		
	}
	
	public static function fromRow ( DatabaseConnection $database, array $row ): static {
		
		$object = (new ReflectionClass(static::class))->newInstanceWithoutConstructor();
		
		foreach ($row as $name => $value) {
			$object->$name = $value;
		}
		
		$object->__construct($database);
		
		return $object;
		
	}
	
	public function __destruct (  ) {
		
		$this->store();
		
		$this->clear();
		
	}
	
	public function __isset ( $name ) {
		
		$this->__get($name);
		
		return !empty($this->$name);
		
	}
	
	public function __get ( $name ) {
		
		$object = $name.'_obj';
		
		if (!empty($this->original[$object])) {
			
			list($object, $id) = explode('#', $this->original[$object]);
			
			$object = $object($this->database);
			
			$object->where('id', $id);
			
			$this->$name = $object->one();
			
			return $this->$name;
			
		}
		
		$array = $name.'_arr';
		
		if (array_key_exists($array, $this->original)) {
			
			$this->$name = json_decode(
				$this->original[$array] ?? '[]', true
			);
			
			if (!is_array($this->$name)) {
				$this->$name = [];
			}
			
			return $this->$name;
			
		}
		
		return null;
		
	}
	
	public function __toString (  ) {
		
		return static::SIBLING.'#'.$this->id;
		
	}
	
	public function __debugInfo (  ) {
		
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
	
	public function store ( ?int $override = null ) {
		
		if ($this->isDeleted()) return;
		
		$storage = false;
		
		if (array_key_exists('storage_arr', $this->original)) {
			
			$storage = true;
			
			foreach ($this as $name => $value) {
				
				if (in_array($name, static::RESERVED_PROPERTIES, true)) {
					continue;
				}
				
				if (array_key_exists($name, $this->original)) {
					continue;
				}
				
				if (array_key_exists($name.'_obj', $this->original)) {
					continue;
				}
				
				if (array_key_exists($name.'_arr', $this->original)) {
					continue;
				}
				
				$this->storage[$name] = $value;
				
			}
			
		}
		
		$keys = [];
		
		$data = [];
		
		foreach ($this as $name => $value) {
			
			if (in_array($name, static::RESERVED_PROPERTIES, true)) {
				continue;
			}
			
			if ($value instanceof StoredObject) {
				
				$name .= '_obj';
				
				$value = (string)$value;
				
			} elseif (is_array($value)) {
				
				$name .= '_arr';
				
				$value = !empty($value) ? json_encode($value, static::JSON_OPTIONS) : null;
				
			} elseif ($storage and array_key_exists($name, $this->storage)) {
				
				continue;
				
			}
			
			if ($this->original[$name] === $value) {
				continue;
			}
			
			if ($value === null) {
				
				$keys[] = "`{$name}` = null";
				
			} else {
				
				$keys[] = "`{$name}` = ?";
				
				$data[] = $value;
				
			}
			
		}
		
		if (empty($keys)) return;
		
		$this->update = !empty($override) ? $override : $_SERVER['REQUEST_TIME'];
		
		$keys[] = '`update`';
		
		$data[] = $this->update - static::TIMESTAMP_WASTE_DISPOSAL;
		
		$data[] = $this->id;
		
		$this->database->executeStatement(
			sprintf(static::SQL_UPDATE, static::TABLE_NAME, implode(', ', $keys)), $data
		);
		
		$this->storeOriginal();
		
	}
	
	public function delete (  ) {
		
		if ($this->isDeleted()) return;
		
		$this->database->executeStatement(
			sprintf(static::SQL_DELETE, static::TABLE_NAME), [ $this->id ]
		);
		
		$this->clear();
		
	}
	
	protected function isDeleted (  ) {
		
		return empty($this->id);
		
	}
	
	protected function clear (  ) {
		
		$this->id = null;
		
		foreach ($this as $name => $value) {
			$this->{$name} = null;
		}
		
	}
	
	protected function storeOriginal (  ) {
		
		foreach ($this as $name => $value) {
			
			if (in_array($name, static::RESERVED_PROPERTIES, true)) {
				continue;
			}
			
			if ($value instanceof StoredObject) {
				
				$name .= '_obj';
				
				$value = (string)$value;
				
			} elseif (is_array($value)) {
				
				$name .= '_arr';
				
				$value = !empty($value) ? json_encode($value, static::JSON_OPTIONS) : null;
				
			}
			
			if (substr($name, -4) === '_obj' or substr($name, -4) === '_arr') {
				unset($this->$name);
			}
			
			$this->original[$name] = $value;
			
		}
		
		if (array_key_exists('storage_arr', $this->original)) {
			
			foreach ($this->storage as $name => $value) {
				
				$this->$name = $value;
				
			}
			
		}
		
	}
	
	protected function createIdent ( bool $force = false ) {
		
		if (!$force and !empty($this->id) and !empty($this->ai)) {
			return $this->id;
		}
		
		$this->update = $_SERVER['REQUEST_TIME'] - static::TIMESTAMP_WASTE_DISPOSAL;
		
		$this->database->query(
			sprintf(static::SQL_INSERT, static::TABLE_NAME, $this->update)
		);
		
		$this->ai = (int)$this->database->lastInsertId();
		
		if ($force or empty($this->id)) {
			
			$this->id = static::encodeToken(
				$this->ai,
				static::ALPHABET_WITHOUT_UPPERCASE
			);
			
		}
		
		$this->database->executeStatement(
			sprintf(static::SQL_IDENT, static::TABLE_NAME), [ $this->id, $this->ai ]
		);
		
		return $this->id;
		
	}
	
	public static function encodeToken ( $seed, $alphabet ) {
		
		require_once('/origin/libraries/sqids/sqids.php');
		
		$sqids = new sqids(8, $alphabet);
		
		return $sqids->encode($seed);
		
	}
	
	public static function decodeToken ( $token, $alphabet ) {
		
		require_once('/origin/libraries/sqids/sqids.php');
		
		$sqids = new sqids(8, $alphabet);
		
		return $sqids->decode($token);
		
	}
	
}
