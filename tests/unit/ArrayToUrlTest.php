<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/** Issue #198 (batch C, Sonar php:S836): urltoarray() cut the query off the wrong variable, so a URL with a "?" failed. */
final class ArrayToUrlTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once 'lib/arraytourl.php';
    }

    public function testAUrlWithAQueryGivesItsArguments(): void
    {
        self::assertSame(['op' => 'view', 'id' => '12'], urltoarray('runmodule.php?op=view&id=12'));
        self::assertSame(['a b' => 'c&d'], urltoarray('page.php?a%20b=c%26d'));
    }

    public function testABareArgumentStringStillWorks(): void
    {
        self::assertSame(['op' => 'view', 'id' => '12'], urltoarray('op=view&id=12'));
    }

    public function testArraytourlAndUrltoarrayRoundTrip(): void
    {
        $array = ['module' => 'lovers', 'op' => 'chat seth', 'x' => 'a&b=c'];
        self::assertSame('module=lovers&op=chat%20seth&x=a%26b%3Dc', arraytourl($array));
        self::assertSame($array, urltoarray('runmodule.php?' . arraytourl($array)));
        self::assertSame($array, urltoarray(arraytourl($array)));
    }
}
