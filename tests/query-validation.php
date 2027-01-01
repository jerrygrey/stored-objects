<?php

declare(strict_types=1);

class database_connection {}

require_once(__DIR__.'/../stored-objects.php');

class test_objects extends stored_objects {
	
	const sibling = 'test_object';
	
}

function test_objects (  ): test_objects {
	
	return new test_objects(new database_connection);
	
}

function is_rejected ( callable $query ): bool {
	
	try {
		
		$query();
		
	} catch (InvalidArgumentException) {
		
		return true;
		
	}
	
	return false;
	
}

$rejected = [
	'order direction with sql' => fn() => test_objects()->order('id', 'desc; drop'),
	'order direction in uppercase' => fn() => test_objects()->order('id', 'DESC'),
	'order column with backtick' => fn() => test_objects()->order('id` desc; -- '),
	'order column with newline' => fn() => test_objects()->order("id\n"),
	'order column with dot' => fn() => test_objects()->order('table.id'),
	'group column with backtick' => fn() => test_objects()->group('a`,`b'),
	'group column empty' => fn() => test_objects()->group(''),
	'where column with sql' => fn() => test_objects()->where('a` = 1 or 1 = 1 -- ', 1),
	'and column with space' => fn() => test_objects()->where('a', 1)->and('b c', 1),
	'or column with backtick' => fn() => test_objects()->where('a', 1)->or('b`', 1),
	'xor column with backtick' => fn() => test_objects()->where('a', 1)->xor('b`', 1),
	'where operator with sql' => fn() => test_objects()->where('a', '= 1 or 1 =', 1),
	'where operator not listed' => fn() => test_objects()->where('a', 'like', 1)
];

$accepted = [
	'select * from `test_objects` where `a` = ? and not `b_2` like ? or `c` >= ? xor `d` is null group by `e` order by `id` desc limit 10,5'
		=> fn() => test_objects()->where('a', 1)->and('b_2', '!~', 'x%')->or('c', '>=', 3)->xor('d', null)->group('e')->order('id', 'desc')->limit(5, 10),
	'select * from `test_objects`  order by `id` asc'
		=> fn() => test_objects()->order('id')
];

foreach (stored_objects::allowed_operators as $operator) {
	
	$negated = $operator[0] === '!' ? ' not' : '';
	
	$expected = str_replace('~', 'like', ltrim($operator, '!'));
	
	$accepted["select * from `test_objects` where{$negated} `a` {$expected} ?"] = fn() => test_objects()->where('a', $operator, 1);
	
}

$failures = [];

foreach ($rejected as $name => $query) {
	
	if (!is_rejected($query)) {
		$failures[] = 'Not rejected: '.$name;
	}
	
}

foreach ($accepted as $sql => $query) {
	
	$actual = (string)$query();
	
	if ($actual !== $sql) {
		$failures[] = "Expected: {$sql}\n  Actual: {$actual}";
	}
	
}

echo empty($failures) ? 'Passed' : implode("\n", $failures), "\n";

exit(empty($failures) ? 0 : 1);
