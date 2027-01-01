<?php

declare(strict_types=1);

namespace Tests;

use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use StoredObjects\DatabaseConnection;
use StoredObjects\DatabaseException;

#[CoversClass(DatabaseConnection::class)]
#[CoversClass(DatabaseException::class)]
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
	public function testQueryKeepsFetchModeArguments (  ): void {
		
		$statement = (new DatabaseConnection())->query("select 'a', 'b'", DatabaseConnection::FETCH_COLUMN, 1);
		
		self::assertSame('b', $statement->fetch());
		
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
		);
		
		self::assertNotEmpty($frames);
		
		return print_r($frames, true);
		
	}
	
}
