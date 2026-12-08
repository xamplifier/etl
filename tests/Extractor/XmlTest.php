<?php

namespace Xamplifier\Etl\Test\Extractor;

use PHPUnit\Framework\TestCase;
use stdClass;
use Xamplifier\Etl\Extractor\Xml;

class XmlTest extends TestCase
{
    public function testEmptyExtractorHonorsItsDeclaredResultContract(): void
    {
        self::assertInstanceOf(stdClass::class, (new Xml())->getData());
    }
}
