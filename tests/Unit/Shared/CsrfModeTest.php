<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Infrastructure\Yii\CsrfMode;

final class CsrfModeTest extends TestCase
{
    /**
     * @return array<string, array{mixed, CsrfMode}>
     */
    public static function environmentValues(): array
    {
        return [
            'log' => ['log', CsrfMode::Log],
            'enforce' => ['enforce', CsrfMode::Enforce],
            'caixa alta' => ['ENFORCE', CsrfMode::Enforce],
            'com espaços' => ['  enforce ', CsrfMode::Enforce],
            'variável ausente (getenv devolve false)' => [false, CsrfMode::Log],
            'nulo' => [null, CsrfMode::Log],
            'vazio' => ['', CsrfMode::Log],
            'valor inválido nunca liga o bloqueio' => ['bloquear', CsrfMode::Log],
            'número' => [1, CsrfMode::Log],
            'verdadeiro' => ['true', CsrfMode::Log],
        ];
    }

    #[DataProvider('environmentValues')]
    public function testFromEnv(mixed $value, CsrfMode $expected): void
    {
        self::assertSame($expected, CsrfMode::fromEnv($value));
    }
}
