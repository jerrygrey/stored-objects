# Stored Objects for PHP

Work with database rows as PHP objects. Each row is an object, each query is a collection you can loop over, and changed objects save themselves.

## Requirements

- PHP 8.6.1 or later with the `bcmath`, `mysqli` and `pdo_mysql` extensions
- MariaDB

## Installation

Add the repository to your `composer.json`:

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/jerrygrey/stored-objects" }
    ],
    "require": {
        "jerrygrey/stored-objects": "dev-main"
    }
}
```

Then run `composer install`.

## Connecting

The connection settings come from `php.ini`. The database must be named `db`. The connection always uses `utf8mb4`.

```ini
mysqli.default_host = localhost
mysqli.default_port = 3306
mysqli.default_socket = /run/mysqld/mysqld.sock
mysqli.default_user = user
mysqli.default_pw = password
```

```php
use StoredObjects\DatabaseConnection;

$database = new DatabaseConnection();
```

`DatabaseConnection` extends `PDO`, so you can also use it for your own queries and transactions.

After a rollback, load your objects again. Objects stored during the transaction keep the rolled-back values and count them as saved, so `store()` doesn't write them again. Objects created during it no longer have a row.

## Defining your objects

### Tables

```sql
create table `users` (
	`id` varchar(32) default null,
	`ai` int unsigned not null auto_increment,
	`update` int unsigned default null,
	`name` varchar(100) default null,
	`age` int unsigned default null,
	`storage_arr` text default null,
	primary key (`ai`),
	unique key (`id`)
) default charset = utf8mb4;

create table `posts` (
	`id` varchar(32) default null,
	`ai` int unsigned not null auto_increment,
	`update` int unsigned default null,
	`title` varchar(200) default null,
	`author_obj` varchar(100) default null,
	`tags_arr` text default null,
	primary key (`ai`),
	unique key (`id`)
) default charset = utf8mb4;
```

| Column | Purpose |
| --- | --- |
| `id`, `ai`, `update` | Required. The library fills them in: a short text ID, the row number and the time of the last change. The ID can't be changed. |
| `*_obj` | A reference to another object. `author_obj` becomes `$post->author`. |
| `*_arr` | An array, saved as JSON. `tags_arr` becomes `$post->tags`. |
| `storage_arr` | Optional. Holds [extra properties](#extra-properties). |

Every column except `ai` must allow null.

### Classes

Each table needs a class for one row, a class for the collection, and a global function.

```php
use StoredObjects\StoredObject;
use StoredObjects\StoredObjects;

class User extends StoredObject {
	
	const TABLE_NAME = 'users';
	const SIBLING = 'users';
	
	public ?string $name = null;
	public ?int $age = null;
	protected ?string $storage_arr = null;
	
}

class Users extends StoredObjects {
	
	const TABLE_NAME = 'users';
	const SIBLING = User::class;
	
}

function users ( DatabaseConnection $database ): Users {
	
	return new Users($database);
	
}

class Post extends StoredObject {
	
	const TABLE_NAME = 'posts';
	const SIBLING = 'posts';
	
	public ?string $title = null;
	public ?string $author_obj = null;
	public ?string $tags_arr = null;
	
}

class Posts extends StoredObjects {
	
	const TABLE_NAME = 'posts';
	const SIBLING = Post::class;
	
}

function posts ( DatabaseConnection $database ): Posts {
	
	return new Posts($database);
	
}
```

- Declare every column except `id`, `ai` and `update` as a property.
- `SIBLING` in the row class is the name of the function. References are saved with it, such as `users#abc`, so don't rename it once you have data.
- The function must declare the collection class as its return type.

## Creating and changing objects

```php
$user = new User($database);
$user->name = 'Ada';
$user->age = 36;
$user->store();
```

`new User()` adds the row straight away, and `store()` saves the changes, including default values of your class. An object with unsaved changes also stores itself when PHP destroys it, so `store()` is only needed when you want to save at a certain point.

`$user->update` is the Unix time of the last change. Storing an object without changes does nothing.

### References and arrays

```php
$post = new Post($database);
$post->title = 'Hello';
$post->author = $user;
$post->tags = ['php', 'sql'];
$post->store();

$post = posts($database)->where('title', 'Hello')->one();

echo $post->author->name; // Ada
echo $post->tags[1];      // sql
```

Set a reference or array to `null` to clear it.

### Extra properties

With a `storage_arr` column, you can set properties that have no column of their own. They can hold arrays, but not other stored objects.

```php
$user->nickname = 'Countess';
$user->store();

echo users($database)->where('name', 'Ada')->one()->nickname; // Countess
```

Use `unset($user->nickname)` to remove one.

`where()` can't search extra properties. If you add a column for one later, existing values are used until the column has its own. Each value moves into its column the next time its object is changed and stored.

### Deleting

```php
$post->delete();

users($database)->where('age', '<', 18)->delete(); // Deletes every match
```

A collection deletes its matches with one query. If your class has its own `delete()`, it is called for each object instead.

## Finding objects

```php
$adults = users($database)
	->where('age', '>=', 18)
	->and('name', '!=', null)
	->order('name')
	->limit(10);

foreach ($adults as $user) {
	echo $user->name;
}

echo count($adults);
```

| Method | Result |
| --- | --- |
| `where('name', 'Ada')` | Starts the conditions, replacing earlier ones |
| `and()`, `or()`, `xor()` | Add a condition |
| `group('age')` | Groups by a column |
| `order('age', 'desc')` | Sorts by one column, `asc` by default |
| `limit(10, 20)` | Returns 10 rows, after skipping 20. `limit(0)` returns none |
| `one()`, `first()`, `last()` | One object, or null without a match |
| `count()` | The number of rows, within the limit |
| `seek(2)`, `seek(-1)` | Moves to a position, counted from the start or the end |

A condition takes a column and a value, with an optional operator between them:

- `=`, `<`, `>`, `<=`, `>=`, `&`, `|` and `^` work as in SQL.
- `~` means `like`, as in `where('name', '~', 'A%')`.
- `!=` and `!~` exclude matches.
- `null` works only with `=` and `!=`.

To search by reference, pass the object: `posts($database)->where('author', $user)`.

Rows are loaded when you first use them, and then kept. Changing the query loads them again and undoes `seek()`.

Each loop, `one()`, `first()` and `last()` read from the database again, so they include changes saved in the meantime. `count()` after a loop, and a loop after `seek()`, use the kept rows.

## Errors

Database errors throw a `StoredObjects\DatabaseException` with a general message. The details go to PHP's error log as one line of JSON, without SQL or values:

```json
{"event":"database_error","operation":"statement","sqlstate":"23000","code":1062}
```

```php
use StoredObjects\DatabaseException;

try {
	$user->store();
} catch (DatabaseException) {
	echo 'Could not save the user.';
}
```

If `store()` fails, the object tries again when it is destroyed, so the exception can be thrown a second time.

Invalid column names, operators and sort directions, and conditions without a value or with an array, throw an `InvalidArgumentException`. `and()`, `or()` and `xor()` throw a `LogicException` without an earlier `where()`. `seek()` throws an `OutOfBoundsException` for a position that doesn't exist.

## Tests

The tests need MariaDB with a database named `db`.

```sh
composer install
php -d mysqli.default_user=root vendor/bin/phpunit
```

Add `--exclude-group database` to run only the tests that don't need a database.
