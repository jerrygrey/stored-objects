<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use StoredObjects\StoredObject;

#[CoversClass(StoredObject::class)]
final class TokenTest extends TestCase {
	
	#[TestWith([1, '3qmbxyhc'])]
	#[TestWith([1000, 'g172ow7g'])]
	#[TestWith([4294967295, 'k4b9shxm'])]
	public function testTokenWithoutUppercase ( int $seed, string $token ): void {
		
		$alphabet = StoredObject::ALPHABET_WITHOUT_UPPERCASE;
		
		self::assertSame($token, StoredObject::encodeToken($seed, $alphabet));
		self::assertSame($seed, StoredObject::decodeToken($token, $alphabet));
		
	}
	
	#[TestWith([1, 'FrwMELkA'])]
	#[TestWith([1000, 'RToQHyAW'])]
	#[TestWith([4294967295, 'YFFqro3l'])]
	public function testTokenWithUppercase ( int $seed, string $token ): void {
		
		$alphabet = StoredObject::ALPHABET_WITH_UPPERCASE;
		
		self::assertSame($token, StoredObject::encodeToken($seed, $alphabet));
		self::assertSame($seed, StoredObject::decodeToken($token, $alphabet));
		
	}
	
	#[TestWith([''])]
	#[TestWith(['not a token'])]
	public function testDecodeReturnsNullForInvalidToken ( string $token ): void {
		
		self::assertNull(StoredObject::decodeToken($token, StoredObject::ALPHABET_WITHOUT_UPPERCASE));
		
	}
	
}
