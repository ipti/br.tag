<?php

declare(strict_types=1);

namespace Tag\Shared\Auth;

use DateTimeImmutable;
use DateTimeZone;

use function is_int;
use function is_string;

/**
 * Conversões determinísticas de tipos escalares e datas UTC entre o MySQL e os DTOs de autenticação.
 */
final class SqlRowMapper
{
    public const string SQL_DATETIME_FORMAT = 'Y-m-d H:i:s';

    public static function formatUtc(DateTimeImmutable $dateTime): string
    {
        return $dateTime->setTimezone(new DateTimeZone('UTC'))->format(self::SQL_DATETIME_FORMAT);
    }

    public static function parseUtc(string $raw, string $table): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!' . self::SQL_DATETIME_FORMAT, $raw, new DateTimeZone('UTC'));
        if ($parsed === false) {
            throw new AuthStorageException("Data/hora inválida gravada em {$table}: {$raw}");
        }

        return $parsed;
    }

    public static function parseNullableUtc(mixed $raw, string $table): ?DateTimeImmutable
    {
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        return self::parseUtc($raw, $table);
    }

    public static function asInt(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value)) {
            return (int) $value;
        }

        throw new AuthStorageException('Valor inteiro inválido retornado do banco.');
    }

    public static function asNullableInt(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }

        return self::asInt($value);
    }

    public static function asString(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_int($value)) {
            return (string) $value;
        }

        throw new AuthStorageException('Valor texto inválido retornado do banco.');
    }

    public static function asNullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return self::asString($value);
    }
}
