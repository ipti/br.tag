<?php

declare(strict_types=1);

namespace Tag\Shared\Infrastructure\Yii;

use CController;
use CEvent;
use CHttpException;
use CWebApplication;
use CWebModule;
use ErrorException;
use Tag\Shared\Http\ApiExceptionMapper;
use Tag\Shared\Http\ApiResponse;
use Tag\Shared\Http\ApiResponseProvider;
use Tag\Shared\Http\ApiRouteGuard;
use Tag\Shared\Http\CorsPolicy;
use Tag\Shared\Http\ExceptionMapper;
use Tag\Shared\Http\ExceptionReporter;
use Tag\Shared\Http\ProblemDetails;
use Tag\Shared\Infrastructure\Sentry\SentryExceptionReporter;
use Throwable;

use function array_merge;
use function error_reporting;
use function getenv;
use function header;
use function header_remove;
use function headers_sent;
use function http_response_code;
use function is_int;
use function is_string;
use function parse_url;
use function restore_error_handler;
use function restore_exception_handler;
use function str_starts_with;
use function strtolower;

use const PHP_URL_PATH;

/**
 * Aplicação HTTP dedicada da API (`/api/`, entrada `api.php`).
 *
 * Isola a API do app web:
 * - só despacha rotas sob o módulo `api/` (`ApiRouteGuard`); nenhum controller web é alcançável;
 * - responde preflight `OPTIONS` (204) e cabeçalhos CORS a partir de `API_CORS_ORIGINS`, antes do roteamento;
 * - captura qualquer `Throwable` em `run()` (mesmo com `YII_ENABLE_EXCEPTION_HANDLER = false`) e responde
 *   `application/problem+json` sem vazar stack trace; erros 500 são encaminhados ao Sentry.
 */
class ApiWebApplication extends CWebApplication
{
    private ?CorsPolicy $corsPolicy = null;

    private ?ApiExceptionMapper $exceptionMapper = null;

    private ?ApiResponse $pendingResponse = null;

    public function setCorsPolicy(CorsPolicy $corsPolicy): void
    {
        $this->corsPolicy = $corsPolicy;
    }

    public function setExceptionMapper(ApiExceptionMapper $exceptionMapper): void
    {
        $this->exceptionMapper = $exceptionMapper;
    }

    public function setApiResponse(ApiResponse $response): void
    {
        $this->pendingResponse = $response;
    }

    public function run(): void
    {
        try {
            // Preflight CORS (OPTIONS) precisa rodar antes de `onBeginRequest` (ex.: `Websupport\YiiSentry\Client`
            // chama `urlManager->parseUrl()` em `onBeginRequest`, o que dispararia 404 com `useStrictParsing=true`).
            if ($this->handleCorsPreflight()) {
                $this->finishEndRequest();

                return;
            }

            $this->emitHeaders($this->corsPolicy()->responseHeaders($this->requestOrigin()));
            parent::run();
        } catch (Throwable $exception) {
            $this->renderThrowable($exception);
            $this->finishEndRequest();
        }
    }

    public function processRequest(): void
    {
        if ($this->handleCorsPreflight()) {
            return;
        }

        $this->emitHeaders($this->corsPolicy()->responseHeaders($this->requestOrigin()));

        parent::processRequest();
    }

    /**
     * @param mixed $route
     */
    public function runController($route): void
    {
        if (!is_string($route) || !ApiRouteGuard::isAllowed($route)) {
            throw new CHttpException(404, 'Recurso não encontrado.');
        }

        $this->pendingResponse = null;

        $ca = $this->createController($route);
        if (!isset($ca[0], $ca[1]) || !$ca[0] instanceof CController || !is_string($ca[1])) {
            throw new CHttpException(404, 'Recurso não encontrado.');
        }

        [$controller, $actionID] = $ca;
        $oldController = $this->getController();
        $this->setController($controller);

        try {
            $controller->init();
            $controller->run($actionID);
        } finally {
            $this->setController($oldController);
        }

        $response = $this->consumePendingResponse($controller);
        if ($response !== null) {
            $this->renderApiResponse($response);
        }
    }

    /**
     * @param mixed $route
     * @param CWebModule|null $owner
     *
     * @return array<int, mixed>
     */
    public function createController($route, $owner = null)
    {
        if (!is_string($route)) {
            /** @var array<int, mixed> $blocked */
            $blocked = parent::createController('!', null);

            return $blocked;
        }

        if ($owner === null) {
            // Só despacha rotas `api/...` quando o módulo `api` está registrado; nunca cai em `app/controllers/`.
            if (!ApiRouteGuard::isAllowed($route) || !$this->hasModule('api')) {
                /** @var array<int, mixed> $blocked */
                $blocked = parent::createController('!', null);

                return $blocked;
            }
        } elseif (strtolower($owner->getId()) !== 'api') {
            /** @var array<int, mixed> $blocked */
            $blocked = parent::createController('!', null);

            return $blocked;
        }

        /** @var array<int, mixed> $resolved */
        $resolved = parent::createController($route, $owner);

        return $resolved;
    }

    /**
     * @param mixed $exception
     */
    public function handleException($exception): void
    {
        restore_error_handler();
        restore_exception_handler();

        if ($exception instanceof Throwable) {
            $this->renderThrowable($exception);
        } else {
            $this->renderProblem(ProblemDetails::fromStatus(
                status: 500,
                detail: ExceptionMapper::INTERNAL_ERROR_MESSAGE,
                instance: $this->requestInstance(),
            ));
        }

        $this->finishEndRequest();
    }

    /**
     * @param mixed $exception
     */
    public function displayException($exception): void
    {
        if ($exception instanceof Throwable) {
            $this->renderThrowable($exception);

            return;
        }

        $this->renderProblem(ProblemDetails::fromStatus(
            status: 500,
            detail: ExceptionMapper::INTERNAL_ERROR_MESSAGE,
            instance: $this->requestInstance(),
        ));
    }

    /**
     * @param mixed $code
     * @param mixed $message
     * @param mixed $file
     * @param mixed $line
     */
    public function handleError($code, $message, $file, $line): void
    {
        if (!is_int($code) || ($code & error_reporting()) === 0) {
            return;
        }

        restore_error_handler();
        restore_exception_handler();

        $this->displayError($code, $message, $file, $line);
        $this->finishEndRequest();
        $this->terminateAfterError();
    }

    /**
     * @param mixed $code
     * @param mixed $message
     * @param mixed $file
     * @param mixed $line
     */
    public function displayError($code, $message, $file, $line): void
    {
        $error = new ErrorException(
            is_string($message) ? $message : 'PHP Error',
            0,
            is_int($code) ? $code : 1,
            is_string($file) ? $file : '',
            is_int($line) ? $line : 0,
        );

        $this->renderThrowable($error);
    }

    public function mapThrowableToProblem(Throwable $exception): ProblemDetails
    {
        $instance = $this->requestInstance();

        if ($exception instanceof CHttpException) {
            $status = $exception->statusCode;
            if ($status >= 400 && $status < 500) {
                $detail = $this->sanitizeHttpDetail($status, $exception->getMessage());

                return ProblemDetails::fromStatus(
                    status: $status,
                    detail: $detail,
                    instance: $instance,
                );
            }
        }

        return $this->exceptionMapper()->map($exception, $instance);
    }

    protected function registerCoreComponents(): void
    {
        parent::registerCoreComponents();

        // Impede que um acesso acidental ao componente `session` abra `session_start()` e emita PHPSESSID.
        $this->setComponents([
            'session' => [
                'class' => 'CHttpSession',
                'autoStart' => false,
            ],
        ]);
    }

    protected function terminateAfterError(): void
    {
        $this->end(0);
    }

    /**
     * Ponto único de emissão da resposta HTTP (sobrescrevível em testes para capturar saída sem sair do processo).
     *
     * @param array<string, string> $headers
     */
    protected function emitResponse(int $status, array $headers, string $body): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            if ($status === 204) {
                header_remove('Content-Type');
            }
            $this->emitHeaders($headers);
        }

        if ($body !== '') {
            echo $body;
        }
    }

    /**
     * @param array<string, string> $headers
     */
    protected function emitHeaders(array $headers): void
    {
        if (headers_sent()) {
            return;
        }

        foreach ($headers as $name => $value) {
            header($name . ': ' . $value, true);
        }
    }

    private function handleCorsPreflight(): bool
    {
        if (RequestMethod::fromServer($_SERVER['REQUEST_METHOD'] ?? null) !== 'OPTIONS') {
            return false;
        }

        $this->emitResponse(204, $this->corsPolicy()->preflightHeaders($this->requestOrigin()), '');

        return true;
    }

    private function renderThrowable(Throwable $exception): void
    {
        $this->renderProblem($this->mapThrowableToProblem($exception));
    }

    private function renderProblem(ProblemDetails $problem): void
    {
        $this->renderApiResponse(ApiResponse::problem($problem));
    }

    private function consumePendingResponse(CController $controller): ?ApiResponse
    {
        $response = $this->pendingResponse;
        $this->pendingResponse = null;

        if ($response !== null) {
            return $response;
        }

        return $controller instanceof ApiResponseProvider ? $controller->pendingApiResponse() : null;
    }

    private function renderApiResponse(ApiResponse $response): void
    {
        $headers = array_merge(
            $this->corsPolicy()->responseHeaders($this->requestOrigin()),
            $response->headers,
        );

        $this->emitResponse($response->status, $headers, $response->body);
    }

    private function corsPolicy(): CorsPolicy
    {
        if ($this->corsPolicy === null) {
            $this->corsPolicy = CorsPolicy::fromEnv(getenv('API_CORS_ORIGINS'));
        }

        return $this->corsPolicy;
    }

    private function exceptionMapper(): ApiExceptionMapper
    {
        if ($this->exceptionMapper === null) {
            $this->exceptionMapper = new ApiExceptionMapper($this->resolveExceptionReporter());
        }

        return $this->exceptionMapper;
    }

    private function resolveExceptionReporter(): ExceptionReporter
    {
        // Inicializa o cliente Sentry configurado em `app/config/api.php` (se houver DSN) antes de capturar 500.
        try {
            if ($this->hasComponent('sentry')) {
                $this->getComponent('sentry');
            }
        } catch (Throwable) {
            // Falha na inicialização do Sentry não pode derrubar a resposta de erro.
        }

        try {
            $container = $this->getComponent('container');
            if ($container instanceof ContainerComponent) {
                return $container->get(ExceptionReporter::class);
            }
        } catch (Throwable) {
            // Fallback direto caso o container ainda não esteja disponível.
        }

        return new SentryExceptionReporter();
    }

    private function requestOrigin(): ?string
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;

        return is_string($origin) && $origin !== '' ? $origin : null;
    }

    private function requestInstance(): ?string
    {
        $uri = $_SERVER['REQUEST_URI'] ?? null;
        if (!is_string($uri) || $uri === '') {
            return null;
        }

        $path = parse_url($uri, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : null;
    }

    private function sanitizeHttpDetail(int $status, string $message): ?string
    {
        if (
            $status === 404
            && (
                $message === ''
                || str_starts_with($message, 'Unable to resolve the request')
                || str_starts_with($message, 'Não foi possível resolver a requisição')
            )
        ) {
            return 'Recurso não encontrado.';
        }

        return $message !== '' ? $message : null;
    }

    private function finishEndRequest(): void
    {
        try {
            if ($this->hasEventHandler('onEndRequest')) {
                $this->onEndRequest(new CEvent($this));
            }
        } catch (Throwable) {
            // Não mascara a resposta problem+json já emitida.
        }
    }
}
