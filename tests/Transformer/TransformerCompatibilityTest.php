<?php

namespace Xamplifier\Etl\Test\Transformer;

use Carbon\Carbon;
use PHPUnit\Framework\TestCase;
use Xamplifier\Etl\Transformer\Transformer;

class TestableTransformer extends Transformer
{
    public function __construct()
    {
        // Exercise conversion without requiring Laravel's validator container.
    }

    public function castValue($value, string $type)
    {
        return $this->typeCastValue($value, $type);
    }
}

class TransformerCompatibilityTest extends TestCase
{
    private TestableTransformer $transformer;

    protected function setUp(): void
    {
        $this->transformer = new TestableTransformer();
    }

    public function testIntegerAndBooleanCastsPreserveBehavior(): void
    {
        self::assertSame(42, $this->transformer->castValue('42', 'integer'));
        self::assertTrue($this->transformer->castValue('1', 'boolean'));
        self::assertSame('', $this->transformer->castValue('', 'boolean'));
    }

    public function testDateCastWorksWithSupportedCarbonVersions(): void
    {
        $date = $this->transformer->castValue('2026-12-08 10:15:00', 'date');

        self::assertInstanceOf(Carbon::class, $date);
        self::assertSame('2026-12-08 10:15:00', $date->format('Y-m-d H:i:s'));
    }
}
