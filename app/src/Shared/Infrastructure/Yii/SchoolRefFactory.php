<?php

declare(strict_types=1);

namespace Tag\Shared\Infrastructure\Yii;

use SchoolIdentification;
use Tag\Shared\Auth\SchoolRef;
use UsersSchool;

use function is_int;
use function is_string;

/**
 * Monta as `SchoolRef` da sessão a partir dos registros do ActiveRecord legado, nos dois formatos que o login usa:
 * `SchoolIdentification` (admin, nutritionist, reader, guardian e superuser veem todas as escolas ativas) e
 * `UsersSchool` (os demais perfis, só as escolas vinculadas).
 */
final class SchoolRefFactory
{
    /**
     * @param iterable<SchoolIdentification> $schools
     *
     * @return list<SchoolRef>
     */
    public static function fromSchools(iterable $schools): array
    {
        $refs = [];
        foreach ($schools as $school) {
            $refs[] = new SchoolRef(self::text($school->getAttribute('inep_id')), self::text($school->getAttribute('name')));
        }

        return $refs;
    }

    /**
     * @param iterable<UsersSchool> $links
     *
     * @return list<SchoolRef>
     */
    public static function fromLinks(iterable $links): array
    {
        $refs = [];
        foreach ($links as $link) {
            // `getRelated` (e não `$link->schoolFk`): o PHPDoc do model diz que a escola nunca é nula, mas o vínculo pode
            // apontar para uma escola removida.
            $school = $link->getRelated('schoolFk');
            $refs[] = new SchoolRef(
                self::text($link->getAttribute('school_fk')),
                $school instanceof SchoolIdentification ? self::text($school->getAttribute('name')) : '',
            );
        }

        return $refs;
    }

    private static function text(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        return is_int($value) ? (string) $value : '';
    }
}
