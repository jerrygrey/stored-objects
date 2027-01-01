<?php

declare(strict_types=1);

namespace Tests;

use PDO;
use Pdo\Mysql;
use PDOStatement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use StoredObjects\DatabaseConnection;
use StoredObjects\DatabaseException;
use StoredObjects\DatabaseStatement;
use Tests\Fixtures\TestObjects;

#[CoversClass(DatabaseConnection::class)]
#[CoversClass(DatabaseException::class)]
#[CoversClass(DatabaseStatement::class)]
final class ErrorHandlingTest extends TestCase {
	
	private const array SETTINGS = [
		'error_log',
		'mysqli.default_host',
		'mysqli.default_socket',
		'mysqli.default_user',
		'mysqli.default_pw',
		'zend.exception_ignore_args'
	];
	
	private string $log;
	
	/** @var array<string, string> */
	private array $settings = [];
	
	protected function setUp (  ): void {
		
		foreach (self::SETTINGS as $name) {
			
			$this->settings[$name] = (string)ini_get($name);
			
		}
		
		$this->log = (string)tempnam(sys_get_temp_dir(), 'stored-objects');
		
		ini_set('error_log', $this->log);
		ini_set('zend.exception_ignore_args', '0');
		
	}
	
	protected function tearDown (  ): void {
		
		foreach ($this->settings as $name => $value) {
			
			ini_set($name, $value);
			
		}
		
		unlink($this->log);
		
	}
	
	public function testConnectionFailureIsGeneric (  ): void {
		
		$this->assertGeneric($this->failToConnect());
		
	}
	
	public function testConnectionFailureIsLogged (  ): void {
		
		$this->failToConnect();
		
		$this->assertLogged('{"event":"database_error","operation":"connect","sqlstate":"HY000","code":2002}');
		
	}
	
	public function testConnectionFailureHidesCredentials (  ): void {
		
		$exception = $this->failToConnect();
		
		$this->assertHidden('secret_user', $exception);
		$this->assertHidden('secret_password', $exception);
		
	}
	
	public function testUnknownHostIsHidden (  ): void {
		
		$this->assertHidden('secret-host', $this->failToConnect('secret-host.invalid'));
		
	}
	
	#[Group('database')]
	public function testQueryFailureIsGeneric (  ): void {
		
		$this->assertGeneric($this->failToQuery());
		
	}
	
	#[Group('database')]
	public function testQueryFailureIsLogged (  ): void {
		
		$this->failToQuery();
		
		$this->assertLogged('{"event":"database_error","operation":"query","sqlstate":"42S02","code":1146}');
		
	}
	
	#[Group('database')]
	public function testQueryFailureHidesSql (  ): void {
		
		$this->assertHidden('secret_table', $this->failToQuery());
		
	}
	
	#[Group('database')]
	public function testStatementFailureIsGeneric (  ): void {
		
		$this->assertGeneric($this->failToExecuteStatement());
		
	}
	
	#[Group('database')]
	public function testStatementFailureIsLogged (  ): void {
		
		$this->failToExecuteStatement();
		
		$this->assertLogged('{"event":"database_error","operation":"statement","sqlstate":"23000","code":1062}');
		
	}
	
	#[Group('database')]
	public function testStatementFailureHidesSqlAndValues (  ): void {
		
		$exception = $this->failToExecuteStatement();
		
		$this->assertHidden('unique_names', $exception);
		$this->assertHidden('secret_value', $exception);
		
	}
	
	#[Group('database')]
	public function testStatementPreparationFailureIsGeneric (  ): void {
		
		$database = new DatabaseConnection();
		
		$this->expectException(DatabaseException::class);
		
		$database->executeStatement('not valid sql', []);
		
	}
	
	#[Group('database')]
	public function testStatementPreparationFailureIsLogged (  ): void {
		
		try {
			(new DatabaseConnection())->executeStatement('not valid sql', []);
			self::fail('Expected the statement to fail');
		} catch (DatabaseException) {
			$this->assertLogged('{"event":"database_error","operation":"statement","sqlstate":"42000","code":1064}');
		}
		
	}
	
	#[Group('database')]
	public function testQueryKeepsFetchModeArguments (  ): void {
		
		$statement = (new DatabaseConnection())->query("select 'a', 'b'", DatabaseConnection::FETCH_COLUMN, 1);
		
		self::assertSame('b', $statement->fetch());
		
	}
	
	#[Group('database')]
	public function testExecFailureIsGeneric (  ): void {
		
		$database = new DatabaseConnection();
		
		$this->expectException(DatabaseException::class);
		
		$database->exec('not valid sql');
		
	}
	
	#[Group('database')]
	public function testPrepareFailureIsGeneric (  ): void {
		
		$database = new DatabaseConnection();
		
		$this->expectException(DatabaseException::class);
		
		$database->prepare('not valid sql');
		
	}
	
	#[Group('database')]
	public function testNestedTransactionFailureIsGeneric (  ): void {
		
		$database = new DatabaseConnection();
		$database->beginTransaction();
		
		$this->expectException(DatabaseException::class);
		
		$database->beginTransaction();
		
	}
	
	#[Group('database')]
	public function testCommitFailureIsGeneric (  ): void {
		
		$database = new DatabaseConnection();
		
		$this->expectException(DatabaseException::class);
		
		$database->commit();
		
	}
	
	#[Group('database')]
	public function testRollBackFailureIsGeneric (  ): void {
		
		$database = new DatabaseConnection();
		
		$this->expectException(DatabaseException::class);
		
		$database->rollBack();
		
	}
	
	#[Group('database')]
	public function testUnsupportedAttributeIsGeneric (  ): void {
		
		$database = new DatabaseConnection();
		
		$this->expectException(DatabaseException::class);
		
		$database->getAttribute(DatabaseConnection::ATTR_TIMEOUT);
		
	}
	
	#[Group('database')]
	public function testExecFailureHidesSql (  ): void {
		
		$database = new DatabaseConnection();
		
		try {
			$database->exec('select * from `secret_table`');
			self::fail('Expected the statement to fail');
		} catch (DatabaseException $exception) {
			$this->assertHidden('secret_table', $exception);
		}
		
	}
	
	#[Group('database')]
	public function testExecFailureIsLogged (  ): void {
		
		try {
			(new DatabaseConnection())->exec('not valid sql');
			self::fail('Expected the statement to fail');
		} catch (DatabaseException) {
			$this->assertLogged('{"event":"database_error","operation":"exec","sqlstate":"42000","code":1064}');
		}
		
	}
	
	#[Group('database')]
	public function testExecuteFailureIsGeneric (  ): void {
		
		$statement = (new DatabaseConnection())->prepare('select ?');
		
		$this->expectException(DatabaseException::class);
		
		$statement->execute();
		
	}
	
	#[Group('database')]
	public function testExecuteFailureHidesValues (  ): void {
		
		$statement = (new DatabaseConnection())->prepare('select ?');
		
		try {
			$statement->execute(['secret_value', 'extra']);
			self::fail('Expected the statement to fail');
		} catch (DatabaseException $exception) {
			$this->assertHidden('secret_value', $exception);
		}
		
	}
	
	#[Group('database')]
	public function testBindValueFailureIsGeneric (  ): void {
		
		$statement = (new DatabaseConnection())->prepare('select 1');
		
		$this->expectException(DatabaseException::class);
		
		$statement->bindValue(1, 'value');
		
	}
	
	#[Group('database')]
	public function testBindValueFailureHidesValue (  ): void {
		
		$statement = (new DatabaseConnection())->prepare('select 1');
		
		try {
			$statement->bindValue(1, 'secret_value');
			self::fail('Expected the value to be rejected');
		} catch (DatabaseException $exception) {
			$this->assertHidden('secret_value', $exception);
		}
		
	}
	
	#[Group('database')]
	public function testBindParamFailureIsGeneric (  ): void {
		
		$statement = (new DatabaseConnection())->prepare('select 1');
		$value = 'value';
		
		$this->expectException(DatabaseException::class);
		
		$statement->bindParam(1, $value);
		
	}
	
	#[Group('database')]
	public function testBindColumnFailureIsGeneric (  ): void {
		
		$statement = (new DatabaseConnection())->query('select 1');
		
		$this->expectException(DatabaseException::class);
		
		$statement->bindColumn('missing', $value);
		
	}
	
	#[Group('database')]
	public function testUnsupportedStatementAttributeIsGeneric (  ): void {
		
		$statement = (new DatabaseConnection())->prepare('select 1');
		
		$this->expectException(DatabaseException::class);
		
		$statement->getAttribute(DatabaseConnection::ATTR_TIMEOUT);
		
	}
	
	#[Group('database')]
	public function testSettingUnsupportedStatementAttributeIsGeneric (  ): void {
		
		$statement = (new DatabaseConnection())->prepare('select 1');
		
		$this->expectException(DatabaseException::class);
		
		$statement->setAttribute(DatabaseConnection::ATTR_TIMEOUT, 1);
		
	}
	
	#[Group('database')]
	public function testFetchFailureIsGeneric (  ): void {
		
		$statement = $this->interruptStatement();
		
		$this->expectException(DatabaseException::class);
		
		while ($statement->fetch() !== false);
		
	}
	
	#[Group('database')]
	public function testFetchAllFailureIsGeneric (  ): void {
		
		$statement = $this->interruptStatement();
		
		$this->expectException(DatabaseException::class);
		
		$statement->fetchAll();
		
	}
	
	#[Group('database')]
	public function testFetchColumnFailureIsGeneric (  ): void {
		
		$statement = $this->interruptStatement();
		
		$this->expectException(DatabaseException::class);
		
		while ($statement->fetchColumn() !== false);
		
	}
	
	#[Group('database')]
	public function testFetchObjectFailureIsGeneric (  ): void {
		
		$statement = $this->interruptStatement();
		
		$this->expectException(DatabaseException::class);
		
		while ($statement->fetchObject() !== false);
		
	}
	
	#[Group('database')]
	public function testLoopFailureIsGeneric (  ): void {
		
		$statement = $this->interruptStatement();
		
		$this->expectException(DatabaseException::class);
		
		foreach ($statement as $row);
		
	}
	
	#[Group('database')]
	public function testLoopFailureOnFirstRowIsGeneric (  ): void {
		
		$database = new DatabaseConnection();
		$database->setAttribute(Mysql::ATTR_USE_BUFFERED_QUERY, false);
		$statement = $database->query(
			'select (select 1 union select `ordinal_position` + 1) from `information_schema`.`columns`'
		);
		
		$this->expectException(DatabaseException::class);
		
		foreach ($statement as $row);
		
	}
	
	#[Group('database')]
	public function testBindParamUsesLaterValue (  ): void {
		
		$statement = (new DatabaseConnection())->prepare('select ?');
		$statement->bindParam(1, $value);
		$value = 'later';
		$statement->execute();
		
		self::assertSame('later', $statement->fetchColumn());
		
	}
	
	#[Group('database')]
	public function testBindColumnFillsVariable (  ): void {
		
		$statement = (new DatabaseConnection())->query("select 'a'");
		$statement->bindColumn(1, $value);
		$statement->fetch(DatabaseConnection::FETCH_BOUND);
		
		self::assertSame('a', $value);
		
	}
	
	#[Group('database')]
	public function testStatementLoopsOverRows (  ): void {
		
		$statement = (new DatabaseConnection())->query("select 'a' union all select 'b'", DatabaseConnection::FETCH_COLUMN, 0);
		
		self::assertSame(['a', 'b'], iterator_to_array($statement));
		
	}
	
	#[Group('database')]
	public function testFetchesObjectWithConstructorArguments (  ): void {
		
		$database = new DatabaseConnection();
		$statement = $database->query('select 5 as `_position`');
		
		self::assertSame(5, $statement->fetchObject(TestObjects::class, [$database])->_position);
		
	}
	
	#[Group('database')]
	public function testFetchesAllWithArguments (  ): void {
		
		$statement = (new DatabaseConnection())->query("select 'a', 'b'");
		
		self::assertSame(['b'], $statement->fetchAll(DatabaseConnection::FETCH_COLUMN, 1));
		
	}
	
	/** Cuts the connection while its rows are still being read. */
	private function interruptStatement (  ): PDOStatement {
		
		$database = new DatabaseConnection();
		$id = $database->query('select connection_id()')->fetchColumn();
		$database->setAttribute(Mysql::ATTR_USE_BUFFERED_QUERY, false);
		
		$statement = $database->query("select repeat('x', 60000) as `text` from `information_schema`.`columns`");
		$statement->fetch();
		
		(new DatabaseConnection())->query('kill '.$id);
		
		return $statement;
		
	}
	
	private function failToConnect ( string $host = 'localhost' ): RuntimeException {
		
		ini_set('mysqli.default_host', $host);
		ini_set('mysqli.default_socket', '/nonexistent/mysqld.sock');
		ini_set('mysqli.default_user', 'secret_user');
		ini_set('mysqli.default_pw', 'secret_password');
		
		try {
			
			new DatabaseConnection();
			
		} catch (RuntimeException $exception) {
			
			return $exception;
			
		}
		
		self::fail('Expected the connection to fail');
		
	}
	
	private function failToQuery (  ): RuntimeException {
		
		$database = new DatabaseConnection();
		
		try {
			
			$database->query('select * from `secret_table`');
			
		} catch (RuntimeException $exception) {
			
			return $exception;
			
		}
		
		self::fail('Expected the query to fail');
		
	}
	
	private function failToExecuteStatement (  ): RuntimeException {
		
		$database = new DatabaseConnection();
		$database->query('create temporary table `unique_names` (`name` varchar(20) unique)');
		$database->query("insert into `unique_names` values ('secret_value')");
		
		try {
			
			$database->executeStatement('insert into `unique_names` values (?)', ['secret_value']);
			
		} catch (RuntimeException $exception) {
			
			return $exception;
			
		}
		
		self::fail('Expected the statement to fail');
		
	}
	
	private function assertGeneric ( RuntimeException $exception ): void {
		
		self::assertInstanceOf(DatabaseException::class, $exception);
		self::assertSame('Database operation failed', $exception->getMessage());
		self::assertSame(0, $exception->getCode());
		self::assertNull($exception->getPrevious());
		
	}
	
	private function assertLogged ( string $entry ): void {
		
		self::assertStringContainsString($entry, (string)file_get_contents($this->log));
		
	}
	
	private function assertHidden ( string $secret, RuntimeException $exception ): void {
		
		self::assertStringNotContainsString($secret, $exception->getMessage());
		self::assertStringNotContainsString($secret, $this->databaseFrames($exception));
		self::assertStringNotContainsString($secret, (string)file_get_contents($this->log));
		
	}
	
	private function databaseFrames ( RuntimeException $exception ): string {
		
		$frames = array_filter(
			$exception->getTrace(),
			static fn ( array $frame ): bool => is_a($frame['class'] ?? '', PDO::class, true)
				or is_a($frame['class'] ?? '', PDOStatement::class, true)
		);
		
		self::assertNotEmpty($frames);
		
		return print_r($frames, true);
		
	}
	
}
