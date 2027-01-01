<?php

declare(strict_types=1);

namespace StoredObjects;

use Countable;
use InvalidArgumentException;
use LogicException;
use OutOfBoundsException;
use PDO;
use PDOStatement;
use ReflectionMethod;
use SeekableIterator;

abstract class StoredObjects implements SeekableIterator,Countable {
	
	const array ALLOWED_JOINERS = ['where','or','and','xor'];
	const array ALLOWED_OPERATORS = ['=','!=','~','!~','<','>','<=','>=','&','|','^'];
	
	const string IDENTIFIER_PATTERN = '/^[A-Za-z0-9_]+$/D';
	
	const string SQL_SELECT = 'select %s from `%s` ';
	const string SQL_COUNT = 'select count(*) from (%s) as `counted`';
	const string SQL_DELETE = 'delete from `%s` where `ai` in (select `ai` from (%s) as `deleted`)';
	const string SQL_WHERE = '%s `%s` %s %s';
	const string SQL_GROUP_BY = ' group by %s';
	const string SQL_ORDER_BY = ' order by `%s` %s';
	const string SQL_LIMIT = ' limit %d,%d';
	
	protected array $_db = [
		'link' => null,
		'result' => null
	];
	
	protected bool $_loaded = false;
	
	protected int $_position = 0;
	
	protected int $_seek = 0;
	
	protected int|false $_count = false;
	
	protected array $_where = [ 'sql' => [], 'data' => [] ];
	
	protected array $_group = [];
	
	protected array $_order = [ 'by' => null, 'order' => 'asc' ];
	
	protected array $_limit = [ 'count' => null, 'offset' => 0 ];
	
	public function __construct ( DatabaseConnection $database_connection ) {
		
		$this->_db['link'] = $database_connection;
		
	}
	
	public function __toString (  ): string {
		
		return $this->buildSql('select');
		
	}
	
	public function group ( string $group ): static {
		
		$this->_group[] = '`'.$this->validateIdentifier($group).'`';
		
		$this->resetResult();
		
		return $this;
		
	}
	
	public function where ( mixed ...$values ): static {
		
		return $this->processWhereClause('where', ...$values);
		
	}
	
	public function and ( mixed ...$values ): static {
		
		return $this->processWhereClause('and', ...$values);
		
	}
	
	public function or ( mixed ...$values ): static {
		
		return $this->processWhereClause('or', ...$values);
		
	}
	
	public function xor ( mixed ...$values ): static {
		
		return $this->processWhereClause('xor', ...$values);
		
	}
	
	public function order ( string $by, string $order = 'asc' ): static {
		
		if (!in_array($order, ['asc', 'desc'], true)) {
			throw new InvalidArgumentException('Invalid order direction');
		}
		
		$this->_order['by'] = $this->validateIdentifier($by);
		
		$this->_order['order'] = $order;
		
		$this->resetResult();
		
		return $this;
		
	}
	
	public function limit ( int $count = 30, int $offset = 0 ): static {
		
		$this->_limit['count'] = $count;
		
		$this->_limit['offset'] = $offset;
		
		$this->resetResult();
		
		return $this;
		
	}
	
	public function seek ( int $position ): void {
		
		$this->loadResult();
		
		$count = count($this->_db['result']);
		
		if ($position < 0) {
			$position += $count;
		}
		
		if ($position < 0 or $position >= $count) {
			throw new OutOfBoundsException('Invalid position');
		}
		
		$this->_position = $position;
		
		$this->_seek = $position;
		
	}
	
	public function one (  ): ?StoredObject {
		
		return $this->first();
		
	}
	
	public function first (  ): ?StoredObject {
		
		return $this->fetchRow(0);
		
	}
	
	public function last (  ): ?StoredObject {
		
		$count = $this->countRows();
		
		if ($count === 0) {
			return null;
		}
		
		return $this->fetchRow($count-1);
		
	}
	
	public function count (  ): int {
		
		if ($this->_count !== false) {
			
			return $this->_count;
			
		}
		
		if (!$this->_loaded) {
			
			$this->_count = $this->countRows();
			
		} else {
			
			$this->_count = count($this->_db['result']);
			
		}
		
		return $this->_count;
		
	}
	
	public function rewind (  ): void {
		
		$this->_position = 0;
		
		if ($this->_seek > 0) {
			
			$this->_position = $this->_seek;
			
			$this->_seek = 0;
			
		} else {
			
			$this->resetResult();
			
		}
		
		$this->loadResult();
		
	}
	
	public function current (  ): ?StoredObject {
		
		return $this->fetchSibling($this->_position);
		
	}
	
	public function key (  ): int {
		
		return $this->_position;
		
	}
	
	public function next (  ): void {
		
		$this->_position++;
		
		$this->_seek = 0;
		
	}
	
	public function valid (  ): bool {
		
		if ($this->_db['result'] === null) {
			$this->loadResult();
		}
		
		return ($this->_position < count($this->_db['result']));
		
	}
	
	public function delete (  ): void {
		
		$this->_seek = 0;
		
		if ($this->hasCustomDelete()) {
			
			foreach ($this as $object) {
				
				$object->delete();
				
			}
			
		} else {
			
			$this->executeSql('delete');
			
		}
		
		$this->resetResult();
		
	}
	
	/** Classes with their own `delete()` need it to be called for each object. */
	private function hasCustomDelete (  ): bool {
		
		return new ReflectionMethod(static::SIBLING, 'delete')->getDeclaringClass()->getName() !== StoredObject::class;
		
	}
	
	private function loadResult (  ): void {
		
		if (!$this->_loaded) {
			
			$this->_db['result'] = $this->executeSql('select')->fetchAll(PDO::FETCH_ASSOC);
			
			$this->_loaded = true;
			
		}
		
	}
	
	private function resetResult (  ): void {
		
		$this->_loaded = false;
		
		$this->_count = false;
		
		$this->_seek = 0;
		
	}
	
	private function countRows (  ): int {
		
		return (int)$this->executeSql('count')->fetchColumn();
		
	}
	
	private function fetchRow ( int $index ): ?StoredObject {
		
		$limit = $this->_limit;
		
		if ($limit['count'] === 0) {
			return null;
		}
		
		$this->_limit = [ 'count' => 1, 'offset' => $limit['offset'] + $index ];
		
		try {
			$row = $this->executeSql('select')->fetch(PDO::FETCH_ASSOC);
		} finally {
			$this->_limit = $limit;
		}
		
		return ($row === false) ? null : (static::SIBLING)::fromRow($this->_db['link'], $row);
		
	}
	
	private function validateIdentifier ( string $name ): string {
		
		if (!preg_match(static::IDENTIFIER_PATTERN, $name)) {
			throw new InvalidArgumentException('Invalid column name');
		}
		
		return $name;
		
	}
	
	private function validateOperator ( mixed $operator ): string {
		
		if (!in_array($operator, static::ALLOWED_OPERATORS, true)) {
			throw new InvalidArgumentException('Invalid operator');
		}
		
		return $operator;
		
	}
	
	private function processWhereClause ( string $prefix, mixed ...$values ): static {
		
		if (!in_array($prefix, static::ALLOWED_JOINERS, true)) {
			throw new InvalidArgumentException('Invalid joiner');
		}
		
		$joiner = $prefix;
		
		$column = $this->validateIdentifier(array_shift($values));
		
		if (empty($values)) {
			throw new InvalidArgumentException('Missing value');
		}
		
		if ($prefix !== 'where' and empty($this->_where['sql'])) {
			throw new LogicException('Missing where()');
		}
		
		$operator = '=';
		
		if (count($values) > 1) {
			
			$operator = $this->validateOperator(array_shift($values));
			
			if ($operator[0] === '!') {
				
				$operator = substr($operator, 1);
				
				$prefix .= ' not';
				
			}
			
			if ($operator === '~') {
				
				$operator = 'like';
				
			}
			
		}
		
		[ $column, $data ] = $this->convertCondition($column, array_shift($values));
		
		if ($data === null and $operator !== '=') {
			throw new InvalidArgumentException('Invalid operator for null');
		}
		
		$this->resetResult();
		
		if ($joiner === 'where') {
			$this->_where = [ 'sql' => [], 'data' => [] ];
		}
		
		$value = '?';
		
		if ($data === null) {
			
			$value = 'null';
			
			$operator = 'is';
			
		} else {
			
			$this->_where['data'][] = $data;
			
		}
		
		$this->_where['sql'][] = sprintf(static::SQL_WHERE, $prefix, $column, $operator, $value);
		
		return $this;
		
	}
	
	/** @return array{string, mixed} */
	private function convertCondition ( string $column, mixed $data ): array {
		
		if (is_array($data)) {
			throw new InvalidArgumentException('Invalid value');
		}
		
		if ($data instanceof StoredObject) {
			return [ $column.'_obj', (string)$data ];
		}
		
		if ($column === 'update' and $data !== null) {
			return [ $column, $data - (static::SIBLING)::TIMESTAMP_WASTE_DISPOSAL ];
		}
		
		return [ $column, $data ];
		
	}
	
	private function executeSql ( string $type ): PDOStatement {
		
		return $this->_db['link']->executeStatement($this->buildSql($type), $this->_where['data']);
		
	}
	
	private function fetchSibling ( int $position ): ?StoredObject {
		
		if (!isset($this->_db['result'][$position])) {
			return null;
		}
		
		return (static::SIBLING)::fromRow($this->_db['link'], $this->_db['result'][$position]);
		
	}
	
	private function buildSql ( string $type = 'select' ): string {
		
		if (!in_array($type, ['select', 'count', 'delete'], true)) {
			throw new InvalidArgumentException('Invalid query type');
		}
		
		$sql = sprintf(static::SQL_SELECT, ($type === 'count') ? '1' : '*', static::TABLE_NAME);
		
		if (!empty($this->_where['sql'])) {
			$sql .= implode(' ', $this->_where['sql']);
		}
		
		if (!empty($this->_group)) {
			$sql .= sprintf(static::SQL_GROUP_BY, implode(',', $this->_group));
		}
		
		if (!empty($this->_order['by'])) {
			$sql .= sprintf(static::SQL_ORDER_BY, $this->_order['by'], $this->_order['order']);
		}
		
		if ($this->_limit['count'] !== null) {
			$sql .= sprintf(static::SQL_LIMIT, $this->_limit['offset'], $this->_limit['count']);
		}
		
		return match ($type) {
			'count' => sprintf(static::SQL_COUNT, $sql),
			'delete' => sprintf(static::SQL_DELETE, static::TABLE_NAME, $sql),
			default => $sql
		};
		
	}
	
}
