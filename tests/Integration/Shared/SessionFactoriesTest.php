<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Shared;

use ReflectionClass;
use SchoolIdentification;
use Tag\Shared\Auth\LoginInfo;
use Tag\Shared\Auth\SchoolRef;
use Tag\Shared\Infrastructure\Yii\LoginInfoFactory;
use Tag\Shared\Infrastructure\Yii\SchoolRefFactory;
use Tag\Tests\Support\IntegrationTestCase;
use Users;
use UsersSchool;

use function basename;
use function dirname;
use function file_get_contents;
use function glob;
use function preg_match;
use function serialize;
use function str_contains;

/**
 * As fábricas que montam o que a sessão guarda (`LoginInfo` e `SchoolRef`) a partir dos registros do ActiveRecord.
 */
final class SessionFactoriesTest extends IntegrationTestCase
{
    public function testLoginInfoIsBuiltFromTheUsersRecordWithoutThePasswordHash(): void
    {
        $record = new Users();
        $record->id = '15';
        $record->username = 'maria';
        $record->name = 'Maria da Silva';
        $record->password = '$2y$10$hashquenaopodevazar';

        $info = LoginInfoFactory::fromRecord($record);

        self::assertSame('15', $info->id);
        self::assertSame('maria', $info->username);
        self::assertSame('Maria da Silva', $info->name);
        self::assertStringNotContainsString('hashquenaopodevazar', serialize($info));
    }

    public function testSchoolRefsAreBuiltFromSchoolIdentificationRecords(): void
    {
        $refs = SchoolRefFactory::fromSchools([
            $this->aSchool('29000001', 'Escola A'),
            $this->aSchool('29000002', 'Escola B'),
        ]);

        self::assertEquals([new SchoolRef('29000001', 'Escola A'), new SchoolRef('29000002', 'Escola B')], $refs);
    }

    public function testSchoolRefsAreBuiltFromUsersSchoolLinksWithTheSchoolName(): void
    {
        $link = new UsersSchool();
        $link->school_fk = '29000003';
        $link->addRelatedRecord('schoolFk', $this->aSchool('29000003', 'Escola C'), false);

        $refs = SchoolRefFactory::fromLinks([$link]);

        self::assertEquals([new SchoolRef('29000003', 'Escola C')], $refs);
    }

    public function testALinkWhoseSchoolWasRemovedKeepsTheInepWithAnEmptyName(): void
    {
        $link = new UsersSchool();
        $link->school_fk = '29000004';
        $link->addRelatedRecord('schoolFk', null, false);

        self::assertEquals([new SchoolRef('29000004', '')], SchoolRefFactory::fromLinks([$link]));
    }

    public function testTheSerializedSchoolsCarryNoActiveRecord(): void
    {
        $link = new UsersSchool();
        $link->school_fk = '29000003';
        $link->addRelatedRecord('schoolFk', $this->aSchool('29000003', 'Escola C'), false);

        $serialized = serialize(SchoolRefFactory::fromLinks([$link]));

        self::assertFalse(str_contains($serialized, 'UsersSchool'));
        self::assertFalse(str_contains($serialized, 'SchoolIdentification'));
        self::assertFalse(str_contains($serialized, 'CActiveRecord'));
    }

    public function testTheAuthPackageDoesNotDependOnTheUsersRecord(): void
    {
        // Todos os arquivos do pacote, não só os dois da sessão: import (com ou sem alias), `new Users` e `Users::`.
        $dir = dirname((string) (new ReflectionClass(LoginInfo::class))->getFileName());
        $files = glob($dir . '/*.php');
        self::assertNotEmpty($files);
        self::assertContains((string) (new ReflectionClass(SchoolRef::class))->getFileName(), $files);

        foreach ($files as $file) {
            $source = (string) file_get_contents($file);

            self::assertSame(
                0,
                preg_match('/\buse\s+\\\\?Users\b|\bnew\s+\\\\?Users\b|\\\\?\bUsers::/', $source),
                basename($file) . ' não pode depender do Users.',
            );
        }
    }

    private function aSchool(string $inep, string $name): SchoolIdentification
    {
        $school = new SchoolIdentification();
        $school->inep_id = $inep;
        $school->name = $name;

        return $school;
    }
}
