<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Http\ApiRouteGuard;

final class ApiRouteGuardTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function allowedRoutes(): iterable
    {
        yield 'controller simples' => ['api/ping/index'];
        yield 'versão v1' => ['api/v1/ping/index'];
        yield 'com barras nas pontas' => ['/api/v1/oauth/token/'];
        yield 'caixa mista' => ['API/V1/FoodRequests/AcceptedItems'];
        yield 'underscore' => ['api/v1/food_requests/create'];
    }

    #[DataProvider('allowedRoutes')]
    public function testAllowsRoutesUnderApiModule(string $route): void
    {
        self::assertTrue(ApiRouteGuard::isAllowed($route));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function blockedRoutes(): iterable
    {
        yield 'vazia' => [''];
        yield 'apenas barra' => ['/'];
        yield 'só api sem segmento' => ['api'];
        yield 'só api com barra' => ['api/'];
        yield 'prefixo enganoso' => ['api2/v1/ping'];
        yield 'controller raiz administrator' => ['administrator/index'];
        yield 'controller raiz site' => ['site/login'];
        yield 'módulo web foods' => ['foods/foodrequest/index'];
        yield 'gii' => ['gii/default/index'];
        yield 'path traversal' => ['api/../administrator/index'];
        yield 'barra invertida' => ['api\\v1\\ping'];
        yield 'barra dupla' => ['api//v1/ping'];
        yield 'caracteres inválidos' => ['api/v1/ping?r=site/login'];
        yield 'hífen em id de rota Yii' => ['api/v1/food-requests/index'];
        yield 'array malicioso (__route[]=...)' => [['api/v1/ping']];
        yield 'null' => [null];
        yield 'inteiro' => [123];
    }

    #[DataProvider('blockedRoutes')]
    public function testBlocksRoutesOutsideApiModule(mixed $route): void
    {
        self::assertFalse(ApiRouteGuard::isAllowed($route));
    }
}
