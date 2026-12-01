<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared;

use PHPUnit\Framework\TestCase;
use Tag\Shared\Auth\LoginInfo;

use function array_keys;
use function get_object_vars;
use function serialize;
use function unserialize;

final class LoginInfoTest extends TestCase
{
    public function testExposesWhatWasInformed(): void
    {
        $info = new LoginInfo(7, 'maria', 'Maria da Silva');

        self::assertSame(7, $info->id);
        self::assertSame('maria', $info->username);
        self::assertSame('Maria da Silva', $info->name);
    }

    public function testKeepsTheIdTypeItWasGiven(): void
    {
        // O código legado compara loginInfos->id com ===; o tipo vindo do banco não pode mudar no caminho.
        self::assertSame('42', (new LoginInfo('42', 'a', 'A'))->id);
        self::assertSame(42, (new LoginInfo(42, 'a', 'A'))->id);
    }

    public function testSurvivesTheSerializeRoundTripTheSessionDoes(): void
    {
        $original = new LoginInfo(9, 'joao', 'João Pereira');

        $restored = unserialize(serialize($original));

        self::assertInstanceOf(LoginInfo::class, $restored);
        self::assertSame(9, $restored->id);
        self::assertSame('joao', $restored->username);
        self::assertSame('João Pereira', $restored->name);
    }

    public function testTheSerializedSessionHasNoRoomForAPasswordHash(): void
    {
        $info = new LoginInfo(1, 'admin', 'Administrador');

        self::assertSame(['id', 'username', 'name'], array_keys(get_object_vars($info)));
        self::assertStringNotContainsString('password', serialize($info));
    }

    public function testTheIdCanBePassedByReferenceLikeBindParamDoes(): void
    {
        // `CDbCommand::bindParam()` recebe o valor por referência e o código legado passa
        // `user->loginInfos->id` direto. Uma propriedade readonly lançaria Error aqui.
        $info = new LoginInfo(7, 'maria', 'Maria da Silva');
        $byReference = static function (mixed &$value): mixed {
            return $value;
        };

        self::assertSame(7, $byReference($info->id));
        self::assertSame('maria', $byReference($info->username));
        self::assertSame('Maria da Silva', $byReference($info->name));
    }
}
