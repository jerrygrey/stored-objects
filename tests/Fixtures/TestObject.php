<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use stored_object;

final class TestObject extends stored_object
{
    public const sibling = 'test_objects';

    public $number;
    public $string;
    public $array_arr;
    public $object_obj;

    protected $storage_arr;

    public static function encode_token($seed, $alphabet): string
    {
        return 'token' . $seed;
    }
}
