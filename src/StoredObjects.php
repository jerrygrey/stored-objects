<?php

namespace StoredObjects;

use Countable;
use InvalidArgumentException;
use PDO;
use PDOStatement;
use SeekableIterator;

abstract class StoredObjects implements SeekableIterator,Countable {
	
	const ALLOWED_JOINERS = ['where','or','and','xor'];
	const ALLOWED_OPERATORS = ['=','!=','~','!~','<','>','<=','>=','&','~','|','^'];
	
	const IDENTIFIER_PATTERN = '/^[A-Za-z0-9_]+$/D';
	
	const SQL_SELECT = 'select %s from `%s` ';
	const SQL_WHERE = '%s `%s` %s %s';
	const SQL_GROUP_BY = ' group by %s';
	const SQL_ORDER_BY = ' order by `%s` %s';
	const SQL_LIMIT = ' limit %d,%d';
	
	protected $_db = [
		'link' => null,
		'result' => null
	];
	
	public $_position = 0;
	
	public $_seek = 0;
	
	public $_count = false;
	
	public $_where = [ 'sql' => [], 'data' => [] ];
	
	public $_group = [];
	
	public $_order = [ 'by' => null, 'order' => 'asc' ];
	
	public $_limit = [ 'count' => 0, 'offset' => 0 ];
	
	public function __construct ( DatabaseConnection $database_connection ) {
		
		$this->_db['link'] = $database_connection;
		
	}
	
	public function __toString (  ) {
		
		return $this->buildSql('select');
		
	}
	
	public function group ( string $group ): self {
		
		$this->_group[] = '`'.$this->validateIdentifier($group).'`';
		
		return $this;
		
	}
	
	public function where ( ...$values ): self {
		
		$this->_where = [ 'sql' => [], 'data' => [] ];
		
		return $this->processWhereClause('where', ...$values);
		
	}
	
	public function and ( ...$values ): self {
		
		return $this->processWhereClause('and', ...$values);
		
	}
	
	public function or ( ...$values ): self {
		
		return $this->processWhereClause('or', ...$values);
		
	}
	
	public function xor ( ...$values ): self {
		
		return $this->processWhereClause('xor', ...$values);
		
	}
	
	public function order ( string $by, string $order = 'asc' ): self {
		
		if (!in_array($order, ['asc', 'desc'], true)) {
			throw new InvalidArgumentException('Invalid order direction');
		}
		
		$this->_order['by'] = $this->validateIdentifier($by);
		
		$this->_order['order'] = $order;
		
		return $this;
		
	}
	
	public function limit ( int $count = 30, int $offset = 0 ) {
		
		$this->_limit['count'] = $count;
		
		$this->_limit['offset'] = $offset;
		
		return $this;
		
	}
	
	public function seek ( int $position ): void {
		
		$count = $this->count();
		
		if (abs($position) >= $count) {
			return;
		}
		
		if ($position < 0) {
			$position += $count;
		}
		
		$this->_seek = $position;
		
	}
	
	public function one (  ) {
		
		return $this->first();
		
	}
	
	public function first (  ) {
		
		if ($this->_db['result'] === null) {
			
			$this->limit(1)->rewind();
			
			return $this->current();
			
		}
		
		return $this->fetchSibling(0);
		
	}
	
	public function last (  ) {
		
		if ($this->_db['result'] === null) {
			
			$this->limit(1, $this->count()-1)->rewind();
			
			return $this->current();
			
		}
		
		return $this->fetchSibling(count($this->_db['result'])-1);
		
	}
	
	public function count (  ): int {
		
		if (!empty($this->_count)) {
			
			return $this->_count;
			
		}
		
		if ($this->_db['result'] === null) {
			
			$this->_count = (int)$this->executeSql('count')->fetchColumn();
			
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
			
		}
		
		if ($this->_db['result'] === null) {
			
			$this->_db['result'] = $this->executeSql('select')->fetchAll(PDO::FETCH_ASSOC);
			
		}
		
	}
	
	public function current (  ): ?StoredObject {
		
		return $this->fetchSibling($this->_position);
		
	}
	
	public function key (  ): int {
		
		return $this->_position;
		
	}
	
	public function next (  ): void {
		
		$this->_position++;
		
	}
	
	public function valid (  ): bool {
		
		return ($this->_position < count($this->_db['result']));
		
	}
	
	public function delete (  ) {
		
		foreach ($this as $object) {
			
			$object->delete();
			
		}
		
	}
	
	private function validateIdentifier ( string $name ): string {
		
		if (!preg_match(static::IDENTIFIER_PATTERN, $name)) {
			throw new InvalidArgumentException('Invalid column name');
		}
		
		return $name;
		
	}
	
	private function processWhereClause ( string $prefix, ...$values ): self {
		
		if (!in_array($prefix, static::ALLOWED_JOINERS, true)) {
			throw new InvalidArgumentException('Invalid joiner');
		}
		
		$column = $this->validateIdentifier(array_shift($values));
		
		$negative = '';
		
		$operator = '=';
		
		if (count($values) > 1) {
			
			$operator = array_shift($values);
			
			if (!in_array($operator, static::ALLOWED_OPERATORS, true)) {
				throw new InvalidArgumentException('Invalid operator');
			}
			
			if ($operator[0] === '!') {
				
				$operator = substr($operator, 1);
				
				$prefix .= ' not';
				
			}
			
			if ($operator === '~') {
				
				$operator = 'like';
				
			}
			
		}
		
		$data = array_shift($values);
		
		$value = '?';
		
		if ($data instanceof StoredObject) {
			
			$column .= '_obj';
			
			$data = (string)$data;
			
		} elseif ($data === null) {
			
			$value = 'null';
			
			$operator = 'is';
			
		} elseif ($column === 'update') {
			
			$sibling = static::SIBLING;
			
			$data -= $sibling::TIMESTAMP_WASTE_DISPOSAL;
			
		}
		
		if ($data !== null) {
			
			$this->_where['data'][] = $data;
			
		}
		
		$this->_where['sql'][] = sprintf(static::SQL_WHERE, $prefix, $column, $operator, $value);
		
		return $this;
		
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
	
	private function buildSql ( string $type = 'select' ) {
		
		if (!in_array($type, ['select', 'count'], true)) {
			throw new InvalidArgumentException('Invalid query type');
		}
		
		$type = ($type === 'count') ? 'count(*)' : '*';
		
		$sql = sprintf(static::SQL_SELECT, $type, static::TABLE_NAME);
		
		if (!empty($this->_where['sql'])) {
			$sql .= implode(' ', $this->_where['sql']);
		}
		
		if (!empty($this->_group)) {
			$sql .= sprintf(static::SQL_GROUP_BY, implode(',', $this->_group));
		}
		
		if (!empty($this->_order['by'])) {
			$sql .= sprintf(static::SQL_ORDER_BY, $this->_order['by'], $this->_order['order']);
		}
		
		if (!empty($this->_limit['count'])) {
			$sql .= sprintf(static::SQL_LIMIT, $this->_limit['offset'], $this->_limit['count']);
		}
		
		return $sql;
		
	}
	
}
