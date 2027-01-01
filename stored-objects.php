<?php

abstract class stored_objects implements SeekableIterator,Countable {
	
	const sibling = 'stored_object';
	
	const allowed_joiners = ['where','or','and','xor'];
	const allowed_operators = ['=','!=','~','!~','<','>','<=','>=','&','~','|','^'];
	
	const identifier_pattern = '/^[A-Za-z0-9_]+$/D';
	
	const sql_select = 'select %s from `%s` ';
	const sql_where = '%s `%s` %s %s';
	const sql_group_by = ' group by %s';
	const sql_order_by = ' order by `%s` %s';
	const sql_limit = ' limit %d,%d';
	
	protected $_db = [
		'link' => null,
		'stmt' => null,
		'result' => null
	];
	
	public $_position = 0;
	
	public $_seek = 0;
	
	public $_count = false;
	
	public $_where = [ 'sql' => [], 'data' => [ 0 => '' ] ];
	
	public $_group = [];
	
	public $_order = [ 'by' => null, 'order' => 'asc' ];
	
	public $_limit = [ 'count' => 0, 'offset' => 0 ];
	
	public function __construct ( database_connection $database_connection ) {
		
		$this->_db['link'] = $database_connection;
		
	}
	
	public function __destruct (  ) {
		
		if (!empty($this->_db['result'])) {
			
			$this->_db['result']->free();
			
		}
		
		if (!empty($this->_db['stmt'])) {
			
			$this->_db['stmt']->close();
			
		}
		
	}
	
	public function __toString (  ) {
		
		return $this->build_sql('select');
		
	}
	
	public function group ( string $group ): self {
		
		$this->_group[] = '`'.$this->validate_identifier($group).'`';
		
		return $this;
		
	}
	
	public function where ( ...$values ): self {
		
		$this->_where = [ 'sql' => [], 'data' => [ 0 => '' ] ];
		
		return $this->_process_where_clause('where', ...$values);
		
	}
	
	public function and ( ...$values ): self {
		
		return $this->_process_where_clause('and', ...$values);
		
	}
	
	public function or ( ...$values ): self {
		
		return $this->_process_where_clause('or', ...$values);
		
	}
	
	public function xor ( ...$values ): self {
		
		return $this->_process_where_clause('xor', ...$values);
		
	}
	
	public function order ( string $by, string $order = 'asc' ): self {
		
		if (!in_array($order, ['asc', 'desc'], true)) {
			throw new InvalidArgumentException('Invalid order direction');
		}
		
		$this->_order['by'] = $this->validate_identifier($by);
		
		$this->_order['order'] = $order;
		
		return $this;
		
	}
	
	public function limit ( int $count = 30, int $offset = 0 ) {
		
		$this->_limit['count'] = $count;
		
		$this->_limit['offset'] = $offset;
		
		return $this;
		
	}
	
	public function seek ( $position ) {
		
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
		
		if (empty($this->_db['stmt']) or empty($this->_db['result'])) {
			
			$this->limit(1)->rewind();
			
		} else {
			
			$this->_db['result']->data_seek(0);
			
		}
		
		return $this->current();
		
	}
	
	public function last (  ) {
		
		if (empty($this->_db['stmt']) or empty($this->_db['result'])) {
			
			$this->limit(1, $this->count()-1);
			
			$this->rewind();
			
		} else {
			
			$this->_db['result']->data_seek(
				$this->count()-1
			);
			
		}
		
		return $this->current();
		
	}
	
	public function count (  ) {
		
		if (!empty($this->_count)) {
			
			return $this->_count;
			
		}
		
		if (empty($this->_db['result'])) {
			
			$this->build_stmt($this->build_sql('count'));
			
			$result = $this->_db['stmt']->get_result();
			
			$result = $result->fetch_array(MYSQLI_ASSOC);
			
			$this->_count = $result['count(*)'];
			
			$this->_db['stmt']->close();
			
			$this->_db['stmt'] = null;
			
		} else {
			
			$this->_count = $this->_db['result']->num_rows;
			
		}
		
		return $this->_count;
		
	}
	
	public function rewind (  ) {
		
		if (empty($this->_db['stmt'])) {
			
			$this->build_stmt($this->build_sql('select'));
			
		}
		
		$this->_position = 0;
		
		if ($this->_seek > 0) {
			
			$this->_position = $this->_seek;
			
			$this->_seek = 0;
			
		}
		
		if (empty($this->_db['result'])) {
			
			$this->_db['result'] = $this->_db['stmt']->get_result();
			
		}
		
		$this->_db['result']->data_seek($this->_position);
		
	}
	
	public function current (  ) {
		
		return $this->_db['result']->fetch_object(
			static::sibling, [ $this->_db['link'] ]
		);
		
	}
	
	public function key (  ) {
		
		return $this->_position;
		
	}
	
	public function next (  ) {
		
		$this->_position++;
		
	}
	
	public function valid (  ) {
		
		return ($this->_position < $this->_db['result']->num_rows);
		
	}
	
	public function delete (  ) {
		
		foreach ($this as $object) {
			
			$object->delete();
			
		}
		
	}
	
	protected function get_table_name (  ) {
		
		if (defined('static::table_name')) {
			
			return static::table_name;
			
		} else if (defined('static::myself')) {
			
			return static::myself;
			
		} else {
			
			return static::class;
			
		}
		
	}
	
	private function validate_identifier ( string $name ): string {
		
		if (!preg_match(static::identifier_pattern, $name)) {
			throw new InvalidArgumentException('Invalid column name');
		}
		
		return $name;
		
	}
	
	private function _process_where_clause ( string $prefix, ...$values ): self {
		
		if (!in_array($prefix, static::allowed_joiners, true)) {
			throw new InvalidArgumentException('Invalid joiner');
		}
		
		$column = $this->validate_identifier(array_shift($values));
		
		$negative = '';
		
		$operator = '=';
		
		if (count($values) > 1) {
			
			$operator = array_shift($values);
			
			if (!in_array($operator, static::allowed_operators, true)) {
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
		
		if ($data instanceof stored_object) {
			
			$column .= '_obj';
			
			$data = (string)$data;
			
		} elseif ($data === null) {
			
			$value = 'null';
			
			$operator = 'is';
			
		} elseif ($column === 'update') {
			
			$sibling = static::sibling;
			
			$data -= $sibling::timestamp_waste_disposal;
			
		}
		
		$this->_where['data'][0] .= is_int($data) ? 'i' : 's';
		
		$this->_where['data'][] = $data;
		
		$this->_where['sql'][] = sprintf(static::sql_where, $prefix, $column, $operator, $value);
		
		return $this;
		
	}
	
	private function build_stmt ( string $sql ) {
		
		$this->_db['stmt'] = $this->_db['link']->prepare($sql);
		
		if (count($this->_where['data']) > 1) {
			
			$this->_db['stmt']->bind_param(...$this->_where['data']);
			
		}
		
		$this->_db['stmt']->execute();
		
	}
	
	private function build_sql ( string $type = 'select' ) {
		
		if (!in_array($type, ['select', 'count'], true)) {
			throw new InvalidArgumentException('Invalid query type');
		}
		
		$type = ($type === 'count') ? 'count(*)' : '*';
		
		$sql = sprintf(static::sql_select, $type, $this->get_table_name());
		
		if (!empty($this->_where['sql'])) {
			$sql .= implode(' ', $this->_where['sql']);
		}
		
		if (!empty($this->_group)) {
			$sql .= sprintf(static::sql_group_by, implode(',', $this->_group));
		}
		
		if (!empty($this->_order['by'])) {
			$sql .= sprintf(static::sql_order_by, $this->_order['by'], $this->_order['order']);
		}
		
		if (!empty($this->_limit['count'])) {
			$sql .= sprintf(static::sql_limit, $this->_limit['offset'], $this->_limit['count']);
		}
		
		return $sql;
		
	}
	
}

abstract class stored_object {
	
	const sibling = 'stored_objects';
	
	const timestamp_waste_disposal = 1656597600;
	
	const reserved_properties = ['id', 'ai', 'update', 'database', 'original'];
	
	const json_options = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE;
	
	const sql_insert = 'insert into `%s` set `ai` = DEFAULT, `update` = %d';
	const sql_ident = 'update `%s` set `id` = "%s" where `ai` = %d and `id` is null';
	const sql_update = 'update `%s` set %s = ? where `id` = "%s"';
	const sql_delete = 'delete from `%s` where `id` = "%s"';
	
	const alphabet_without_uppercase = 'abcdefghijklmnopqrstuvwxyz1234567890';
	const alphabet_with_uppercase = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ1234567890';
	
	public $id;
	public $update;
	
	protected $ai;
	protected $database;
	protected $original = [];
	
	public function __construct ( database_connection $database ) {
		
		$this->database = $database;
		
		$this->create_ident();
		
		$this->store_original();
		
		$this->update += static::timestamp_waste_disposal;
		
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
				$this->original[$array], true
			);
			
			if (!is_array($this->$name)) {
				$this->$name = [];
			}
			
			return $this->$name;
			
		}
		
		return null;
		
	}
	
	public function __toString (  ) {
		
		return static::sibling.'#'.$this->id;
		
	}
	
	public function __debugInfo (  ) {
		
		$array = [];
		
		foreach ($this as $name => $value) {
			
			if (in_array($name, static::reserved_properties, true)) {
				continue;
			}
			
			if ($value instanceof stored_object) {
				
				$array[$name] = (string)$value;
				
			} else {
				
				$array[$name] = $value;
				
			}
			
		}
		
		return $array;
		
	}
	
	public function store ( int $override = null ) {
		
		if ($this->is_deleted()) return;
		
		$storage = false;
		
		if (array_key_exists('storage_arr', $this->original)) {
			
			$storage = true;
			
			foreach ($this as $name => $value) {
				
				if (in_array($name, static::reserved_properties, true)) {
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
		
		$data = [0 => ''];
		
		foreach ($this as $name => $value) {
			
			if (in_array($name, static::reserved_properties, true)) {
				continue;
			}
			
			if ($value instanceof stored_object) {
				
				$name .= '_obj';
				
				$value = (string)$value;
				
			} elseif (is_array($value)) {
				
				$name .= '_arr';
				
				$value = !empty($value) ? json_encode($value, static::json_options) : null;
				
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
				
				$data[0] .= is_int($value) ? 'i' : 's';
				
			}
			
		}
		
		if (empty($keys)) return;
		
		$this->update = !empty($override) ? $override : $_SERVER['REQUEST_TIME'];
		
		$data[0] .= 'i';
		
		$keys[] = '`update`';
		
		$data[] = $this->update - static::timestamp_waste_disposal;
		
		$query = $this->database->prepare(
			sprintf(static::sql_update, $this->get_table_name(), implode(', ', $keys), $this->id)
		);
		
		if (count($data) > 1) {
			$query->bind_param(...$data);
		}
		
		$query->execute();
		
		$query->close();
		
		$this->store_original();
		
	}
	
	public function delete (  ) {
		
		if ($this->is_deleted()) return;
		
		$this->database->query(
			sprintf(static::sql_delete, $this->get_table_name(), $this->id)
		);
		
		$this->clear();
		
	}
	
	protected function is_deleted (  ) {
		
		return empty($this->id);
		
	}
	
	protected function clear (  ) {
		
		$this->id = null;
		
		foreach ($this as $name => $value) {
			$this->{$name} = null;
		}
		
	}
	
	protected function store_original (  ) {
		
		foreach ($this as $name => $value) {
			
			if (in_array($name, static::reserved_properties, true)) {
				continue;
			}
			
			if ($value instanceof stored_object) {
				
				$name .= '_obj';
				
				$value = (string)$value;
				
			} elseif (is_array($value)) {
				
				$name .= '_arr';
				
				$value = !empty($value) ? json_encode($value, static::json_options) : null;
				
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
	
	protected function create_ident ( bool $force = false ) {
		
		if (!$force and !empty($this->id) and !empty($this->ai)) {
			return $this->id;
		}
		
		$this->update = $_SERVER['REQUEST_TIME'] - static::timestamp_waste_disposal;
		
		$this->database->query(
			sprintf(static::sql_insert, $this->get_table_name(), $this->update)
		);
		
		$this->ai = $this->database->insert_id;
		
		if ($force or empty($this->id)) {
			
			$this->id = static::encode_token(
				$this->ai,
				static::alphabet_without_uppercase
			);
			
		}
		
		$this->database->query(
			sprintf(static::sql_ident, $this->get_table_name(), $this->id, $this->ai)
		);
		
		return $this->id;
		
	}
	
	protected function get_table_name (  ) {
		
		return defined('static::table_name') ? static::table_name : static::sibling;
		
	}
	
	public static function encode_token ( $seed, $alphabet ) {
		
		require_once('/origin/libraries/sqids/sqids.php');
		
		$sqids = new sqids(8, $alphabet);
		
		return $sqids->encode($seed);
		
	}
	
	public static function decode_token ( $token, $alphabet ) {
		
		require_once('/origin/libraries/sqids/sqids.php');
		
		$sqids = new sqids(8, $alphabet);
		
		return $sqids->decode($token);
		
	}
	
}
