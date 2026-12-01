<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Api;

use CHttpException;
use CWebModule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\BusinessRuleException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Shared\Http\ApiExceptionMapper;
use Tag\Shared\Http\ExceptionMapper;
use Tag\Shared\Infrastructure\Yii\ApiWebApplication;
use Tag\Tests\Support\Fakes\SpyExceptionReporter;
use Tag\Tests\Support\YiiTestBootstrapper;
use Throwable;
use Yii;
use YiiBase;

use function dirname;

final class ApiWebApplicationTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        YiiTestBootstrapper::boot();
    }

    /**
     * @return iterable<string, array{Throwable, int, string, bool}>
     */
    public static function throwableMappings(): iterable
    {
        yield '400 CHttpException' => [new CHttpException(400, 'JSON malformado.'), 400, 'JSON malformado.', false];
        yield '401 CHttpException' => [new CHttpException(401, 'Token inválido.'), 401, 'Token inválido.', false];
        yield '401 AccessDeniedException' => [new AccessDeniedException('Autenticação obrigatória.', 401), 401, 'Autenticação obrigatória.', false];
        yield '403 AccessDeniedException' => [new AccessDeniedException('Escopo insuficiente.'), 403, 'Escopo insuficiente.', false];
        yield '404 NotFoundException' => [new NotFoundException('Pedido não encontrado.'), 404, 'Pedido não encontrado.', false];
        yield '404 Yii resolve' => [new CHttpException(404, 'Unable to resolve the request "api/v1/x".'), 404, 'Recurso não encontrado.', false];
        yield '405 CHttpException' => [new CHttpException(405, 'Método não permitido.'), 405, 'Método não permitido.', false];
        yield '422 BusinessRuleException' => [new BusinessRuleException('Regra violada.'), 422, 'Regra violada.', false];
        yield '422 ValidationFailedException' => [new ValidationFailedException(['id' => ['Obrigatório.']], 'Inválido.'), 422, 'Inválido.', false];
        yield '500 CHttpException não vaza mensagem' => [new CHttpException(500, 'SQLSTATE secreto'), 500, ExceptionMapper::INTERNAL_ERROR_MESSAGE, true];
        yield '500 RuntimeException reporta ao Sentry' => [new RuntimeException('Stack secreto'), 500, ExceptionMapper::INTERNAL_ERROR_MESSAGE, true];
    }

    #[DataProvider('throwableMappings')]
    public function testMapsAllApiStatusesAndReportsOnly5xx(
        Throwable $exception,
        int $expectedStatus,
        string $expectedDetail,
        bool $shouldReport,
    ): void {
        $reporter = new SpyExceptionReporter();

        $this->withApiApp(function (ApiWebApplication $app) use ($exception, $expectedStatus, $expectedDetail, $shouldReport, $reporter): void {
            $app->setExceptionMapper(new ApiExceptionMapper($reporter));

            $problem = $app->mapThrowableToProblem($exception);

            self::assertSame($expectedStatus, $problem->status);
            self::assertSame($expectedDetail, $problem->detail);
            self::assertSame($shouldReport ? [$exception] : [], $reporter->reported);
        });
    }

    public function testCreateControllerAndRunControllerRejectNonApiRoutesAndNonApiModules(): void
    {
        $this->withApiApp(function (ApiWebApplication $app): void {
            self::assertNull($this->resolveController($app, 'administrator/index'));
            self::assertNull($this->resolveController($app, 'site/login'));
            self::assertNull($this->resolveController($app, 'api/v1/inexistente'));

            $webModule = new class ('foods', $app) extends CWebModule {};
            self::assertNull($this->resolveController($app, 'foodrequest/index', $webModule));

            $this->expectException(CHttpException::class);
            $app->runController('administrator/index');
        });
    }

    /**
     * @param callable(ApiWebApplication): void $callback
     */
    private function withApiApp(callable $callback): void
    {
        $previousApp = Yii::app();
        $appProperty = new ReflectionProperty(YiiBase::class, '_app');
        $appProperty->setValue(null, null);

        try {
            $app = new ApiWebApplication([
                'basePath' => dirname(__DIR__, 3) . '/app',
                'preload' => [],
            ]);
            $callback($app);
        } finally {
            $appProperty->setValue(null, $previousApp);
        }
    }

    private function resolveController(ApiWebApplication $app, string $route, ?CWebModule $owner = null): mixed
    {
        return $app->createController($route, $owner);
    }
}
