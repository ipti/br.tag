<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared;

use PHPUnit\Framework\TestCase;
use Tag\Shared\Auth\SchoolRef;

use function array_keys;
use function get_object_vars;
use function serialize;
use function str_contains;
use function unserialize;

final class SchoolRefTest extends TestCase
{
    public function testExposesTheInepAndTheName(): void
    {
        $ref = new SchoolRef('29000001', 'Escola Municipal Rui Barbosa');

        self::assertSame('29000001', $ref->inep);
        self::assertSame('Escola Municipal Rui Barbosa', $ref->name);
    }

    public function testSurvivesTheSerializeRoundTripTheSessionDoes(): void
    {
        $restored = unserialize(serialize([new SchoolRef('29000001', 'Escola A'), new SchoolRef('29000002', 'Escola B')]));

        self::assertIsArray($restored);
        self::assertCount(2, $restored);
        self::assertInstanceOf(SchoolRef::class, $restored[1]);
        self::assertSame('29000002', $restored[1]->inep);
        self::assertSame('Escola B', $restored[1]->name);
    }

    public function testTheSerializedSessionHasNoActiveRecordInIt(): void
    {
        $serialized = serialize([new SchoolRef('29000001', 'Escola A')]);

        self::assertSame(['inep', 'name'], array_keys(get_object_vars(new SchoolRef('1', 'A'))));
        self::assertFalse(str_contains($serialized, 'SchoolIdentification'));
        self::assertFalse(str_contains($serialized, 'UsersSchool'));
        self::assertFalse(str_contains($serialized, 'CActiveRecord'));
    }
}
