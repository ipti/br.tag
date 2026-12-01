<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Foods;

use PHPUnit\Framework\TestCase;
use Tag\Foods\Domain\MeasurementUnit;

final class MeasurementUnitTest extends TestCase
{
    public function testTheCasesAreTheDatabaseEnumInTheDatabaseSpelling(): void
    {
        // O ENUM de food_request_item, food_request_item_accepted e food_request_item_received.
        self::assertSame(['g', 'Kg', 'l', 'pacote', 'unidade'], MeasurementUnit::values());
    }

    public function testFindsTheUnitIgnoringCaseAndSurroundingSpaces(): void
    {
        self::assertSame(MeasurementUnit::Kilogram, MeasurementUnit::fromInput('kg'));
        self::assertSame(MeasurementUnit::Kilogram, MeasurementUnit::fromInput(' KG '));
        self::assertSame(MeasurementUnit::Gram, MeasurementUnit::fromInput('G'));
        self::assertSame(MeasurementUnit::Unit, MeasurementUnit::fromInput('Unidade'));
    }

    public function testAnUnknownUnitIsNull(): void
    {
        self::assertNull(MeasurementUnit::fromInput('litro'));
        self::assertNull(MeasurementUnit::fromInput(''));
        self::assertNull(MeasurementUnit::fromInput('Kgs'));
    }
}
