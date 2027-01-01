<?php

declare(strict_types=1);

namespace Tests;

use Closure;
use database_connection;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stored_objects;

#[CoversClass(stored_objects::class)]
final class QueryValidationTest extends TestCase
{
    #[DataProvider('invalidQueries')]
    public function testRejectsInvalidInput(Closure $buildQuery, string $message): void
    {
        $query = $this->createQuery();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $buildQuery($query);
    }

    /** @return iterable<string, array{Closure(stored_objects): stored_objects, string}> */
    public static function invalidQueries(): iterable
    {
        $direction = 'Invalid order direction';
        $column = 'Invalid column name';
        $operator = 'Invalid operator';

        yield 'order direction with sql' => [fn (stored_objects $query) => $query->order('id', 'desc; drop'), $direction];
        yield 'order direction in uppercase' => [fn (stored_objects $query) => $query->order('id', 'DESC'), $direction];
        yield 'order column with backtick' => [fn (stored_objects $query) => $query->order('id` desc; -- '), $column];
        yield 'order column with newline' => [fn (stored_objects $query) => $query->order("id\n"), $column];
        yield 'order column with dot' => [fn (stored_objects $query) => $query->order('table.id'), $column];
        yield 'group column with backtick' => [fn (stored_objects $query) => $query->group('a`,`b'), $column];
        yield 'group column empty' => [fn (stored_objects $query) => $query->group(''), $column];
        yield 'where column with sql' => [fn (stored_objects $query) => $query->where('a` = 1 or 1 = 1 -- ', 1), $column];
        yield 'and column with space' => [fn (stored_objects $query) => $query->and('b c', 1), $column];
        yield 'or column with backtick' => [fn (stored_objects $query) => $query->or('b`', 1), $column];
        yield 'xor column with backtick' => [fn (stored_objects $query) => $query->xor('b`', 1), $column];
        yield 'where operator with sql' => [fn (stored_objects $query) => $query->where('a', '= 1 or 1 =', 1), $operator];
        yield 'where operator not listed' => [fn (stored_objects $query) => $query->where('a', 'like', 1), $operator];
    }

    #[DataProvider('allowedOperators')]
    public function testAcceptsAllowedOperator(string $operator, string $condition): void
    {
        $query = $this->createQuery()->where('a', $operator, 1);

        self::assertSame("select * from `test_objects` {$condition}", (string) $query);
    }

    /** @return iterable<string, array{string, string}> */
    public static function allowedOperators(): iterable
    {
        yield 'equal' => ['=', 'where `a` = ?'];
        yield 'not equal' => ['!=', 'where not `a` = ?'];
        yield 'like' => ['~', 'where `a` like ?'];
        yield 'not like' => ['!~', 'where not `a` like ?'];
        yield 'less than' => ['<', 'where `a` < ?'];
        yield 'greater than' => ['>', 'where `a` > ?'];
        yield 'less than or equal' => ['<=', 'where `a` <= ?'];
        yield 'greater than or equal' => ['>=', 'where `a` >= ?'];
        yield 'bitwise and' => ['&', 'where `a` & ?'];
        yield 'bitwise or' => ['|', 'where `a` | ?'];
        yield 'bitwise xor' => ['^', 'where `a` ^ ?'];
    }

    public function testBuildsCombinedQuery(): void
    {
        $query = $this->createQuery()
            ->where('a', 1)
            ->and('b_2', '!~', 'x%')
            ->or('c', '>=', 3)
            ->xor('d', null)
            ->group('e')
            ->order('id', 'desc')
            ->limit(5, 10);

        self::assertSame(
            'select * from `test_objects` where `a` = ? and not `b_2` like ? or `c` >= ? xor `d` is null'
            . ' group by `e` order by `id` desc limit 10,5',
            (string) $query,
        );
    }

    private function createQuery(): stored_objects
    {
        return new class ($this->createStub(database_connection::class)) extends stored_objects {
            protected const table_name = 'test_objects';
        };
    }
}
