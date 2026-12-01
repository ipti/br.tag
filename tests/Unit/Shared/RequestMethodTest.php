<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Infrastructure\Yii\RequestMethod;

final class RequestMethodTest extends TestCase
{
    /**
     * @return array<string, array{mixed, string}>
     */
    public static function serverValues(): array
    {
        return [
            'POST' => ['POST', 'POST'],
            'caixa baixa' => ['get', 'GET'],
            'mista' => ['pAtCh', 'PATCH'],
            'DELETE' => ['DELETE', 'DELETE'],
            'ausente (null)' => [null, ''],
            'vazio' => ['', ''],
            'lista (cliente hostil)' => [['POST'], ''],
            'número' => [1, ''],
            'quebra de linha forjando uma linha de log' => ["GET\nFAKE [error] linha forjada", ''],
            'só a quebra de linha' => ["\n", ''],
            'espaço' => ['PO ST', ''],
            'longo demais' => ['ABCDEFGHIJK', ''],
            'dez letras (limite)' => ['ABCDEFGHIJ', 'ABCDEFGHIJ'],
            'quebra de linha no fim' => ["POST\n", ''],
        ];
    }

    #[DataProvider('serverValues')]
    public function testFromServer(mixed $value, string $expected): void
    {
        self::assertSame($expected, RequestMethod::fromServer($value));
    }
}
