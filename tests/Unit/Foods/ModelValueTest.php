<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Foods;

use PHPUnit\Framework\TestCase;
use Tag\Foods\Infrastructure\Yii\ModelValue;

final class ModelValueTest extends TestCase
{
    public function testConvertsWhatThePdoReturnsAsText(): void
    {
        self::assertSame(7, ModelValue::int('7'));
        self::assertSame(7, ModelValue::int(7));
        self::assertSame(10.5, ModelValue::float('10.5'));
        self::assertSame(10.0, ModelValue::float(10));
        self::assertSame('Kg', ModelValue::string('Kg'));
        self::assertSame('12', ModelValue::string(12));
    }

    public function testAbsentOrNonNumericValuesBecomeTheNeutralOne(): void
    {
        self::assertSame(0, ModelValue::int(null));
        self::assertSame(0, ModelValue::int('abc'));
        self::assertSame(0.0, ModelValue::float(null));
        self::assertSame(0.0, ModelValue::float('abc'));
        self::assertSame('', ModelValue::string(null));
        self::assertSame('', ModelValue::string([]));
    }
}
