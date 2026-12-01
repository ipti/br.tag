<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Infrastructure\Yii\AccessPolicyMode;

final class AccessPolicyModeTest extends TestCase
{
    /**
     * @return array<string, array{mixed, AccessPolicyMode}>
     */
    public static function environmentValues(): array
    {
        return [
            'log' => ['log', AccessPolicyMode::Log],
            'enforce' => ['enforce', AccessPolicyMode::Enforce],
            'caixa alta' => ['ENFORCE', AccessPolicyMode::Enforce],
            'com espaços' => ['  enforce ', AccessPolicyMode::Enforce],
            'variável ausente (getenv devolve false)' => [false, AccessPolicyMode::Log],
            'nulo' => [null, AccessPolicyMode::Log],
            'vazio' => ['', AccessPolicyMode::Log],
            'valor inválido nunca liga o bloqueio' => ['bloquear', AccessPolicyMode::Log],
            'número' => [1, AccessPolicyMode::Log],
            'verdadeiro' => ['true', AccessPolicyMode::Log],
        ];
    }

    #[DataProvider('environmentValues')]
    public function testFromEnv(mixed $value, AccessPolicyMode $expected): void
    {
        self::assertSame($expected, AccessPolicyMode::fromEnv($value));
    }
}
