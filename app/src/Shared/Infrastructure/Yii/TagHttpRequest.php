<?php

declare(strict_types=1);

namespace Tag\Shared\Infrastructure\Yii;

use CEvent;
use CHttpCookie;
use CHttpException;
use CHttpRequest;
use CLogger;
use Throwable;
use Yii;

use function get_object_vars;
use function getenv;
use function hash_equals;
use function is_array;
use function is_file;
use function is_string;
use function mb_substr;
use function preg_match;
use function preg_replace;
use function sprintf;
use function strlen;
use function strtoupper;

/**
 * Requisição web do TAG: o `CHttpRequest` do Yii com a validação de CSRF em dois modos e com o token aceito também
 * no header `X-CSRF-Token`.
 *
 * - **Modo `log` (padrão, `CSRF_MODE`):** a requisição de escrita (POST, PUT, PATCH ou DELETE) sem token válido segue
 *   como antes e é registrada em `security.csrf` (rota, método e se é AJAX, nunca o token). Em `enforce`, lança
 *   `CHttpException(400)`, como o pai.
 * - **Token no corpo ou no header:** o corpo (`YII_CSRF_TOKEN`) é o que os formulários do Yii enviam; o header
 *   `X-CSRF-Token` é o que o `$.ajaxPrefilter` do `common.js` envia, lendo o `<meta name="csrf-token">` do layout.
 * - **Rotas isentas:** `app/config/csrf-exempt.php` lista as rotas que nunca terão token (chamadas servidor a servidor
 *   autenticadas por outro meio, como o Bearer do br-nham).
 *
 * A validação roda em `onBeginRequest`, antes do roteamento, por isso a rota é resolvida com o `urlManager`.
 */
class TagHttpRequest extends CHttpRequest
{
    public const TOKEN_HEADER = 'X-CSRF-Token';

    private ?PublicRoutes $exemptRoutes = null;

    /**
     * @param CEvent $event
     *
     * @throws CHttpException em modo `enforce`, quando o token falta ou não confere
     */
    public function validateCsrfToken($event): void
    {
        if (!$this->isWriteRequest()) {
            return;
        }

        if ($this->isExemptRoute()) {
            return;
        }

        if ($this->tokensMatch($this->submittedToken(), $this->cookieToken())) {
            return;
        }

        if (CsrfMode::fromEnv(getenv('CSRF_MODE')) === CsrfMode::Enforce) {
            throw new CHttpException(400, Yii::t('yii', 'The CSRF token could not be verified.'));
        }

        Yii::log(sprintf(
            'Requisição de escrita sem token CSRF válido: route=%s method=%s ajax=%d mode=%s',
            $this->loggableRoute($this->currentRoute()),
            $this->requestMethod(),
            $this->getIsAjaxRequest() ? 1 : 0,
            CsrfMode::Log->value,
        ), CLogger::LEVEL_WARNING, 'security.csrf');
    }

    /**
     * Compara o token enviado com o do cookie, os dois mascarados como o Yii gera. Token ausente, formato inválido ou
     * vazio depois de desmascarar nunca confere (o `unmaskToken` devolve '' para formato inválido, e dois '' seriam iguais).
     */
    protected function tokensMatch(?string $submittedToken, ?string $cookieToken): bool
    {
        if ($submittedToken === null || $submittedToken === '' || $cookieToken === null || $cookieToken === '') {
            return false;
        }

        $securityManager = Yii::app()->getSecurityManager();
        $submitted = $securityManager->unmaskToken($submittedToken);
        $expected = $securityManager->unmaskToken($cookieToken);

        if ($submitted === '' || $expected === '') {
            return false;
        }

        return hash_equals($expected, $submitted);
    }

    /**
     * O token que o cliente enviou: no corpo (`YII_CSRF_TOKEN`) ou, se não houver, no header `X-CSRF-Token`.
     */
    protected function submittedToken(): ?string
    {
        $body = match ($this->requestMethod()) {
            'POST' => $this->getPost($this->csrfTokenName),
            'PUT' => $this->getPut($this->csrfTokenName),
            'PATCH' => $this->getPatch($this->csrfTokenName),
            'DELETE' => $this->getDelete($this->csrfTokenName),
            default => null,
        };

        if (is_string($body) && $body !== '') {
            return $body;
        }

        $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;

        return is_string($header) && $header !== '' ? $header : null;
    }

    protected function cookieToken(): ?string
    {
        $cookie = $this->getCookies()->itemAt($this->csrfTokenName);
        if (!$cookie instanceof CHttpCookie) {
            return null;
        }

        // `YII_CSRF_TOKEN[]=a` no cookie chega como array: nunca pode virar TypeError (nem em modo log).
        $value = get_object_vars($cookie)['value'] ?? null; // lido como mixed: o PHPDoc do Yii diz string, o PHP entrega array

        return is_string($value) ? $value : null;
    }

    /**
     * O método HTTP real. O `getRequestType()` do Yii devolve o `_method` do corpo, que é controlado por quem chama
     * (um POST com `_method=PUT` conta como PUT, e `_method[]=x` quebra o `strtoupper`). A validação e o log usam
     * o método da requisição, só letras e em maiúsculas.
     */
    protected function requestMethod(): string
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? '';

        return is_string($method) && preg_match('/^[A-Za-z]{1,10}$/', $method) === 1 ? strtoupper($method) : '';
    }

    protected function isWriteRequest(): bool
    {
        return $this->getIsPostRequest()
            || $this->getIsPutRequest()
            || $this->getIsPatchRequest()
            || $this->getIsDeleteRequest();
    }

    protected function isExemptRoute(): bool
    {
        return $this->exemptRoutes()->matches($this->currentRoute());
    }

    /**
     * A rota desta requisição, antes do roteamento (a validação roda em `onBeginRequest`). Vazia se o `urlManager` não
     * conseguir resolver: a requisição segue o fluxo normal e o erro 404 sai do roteamento de verdade.
     */
    protected function currentRoute(): string
    {
        try {
            return Yii::app()->getUrlManager()->parseUrl($this);
        } catch (Throwable) {
            return '';
        }
    }

    protected function exemptRoutesFile(): string
    {
        return Yii::app()->getBasePath() . '/config/csrf-exempt.php';
    }

    private function exemptRoutes(): PublicRoutes
    {
        if ($this->exemptRoutes !== null) {
            return $this->exemptRoutes;
        }

        $file = $this->exemptRoutesFile();

        try {
            if (!is_file($file)) {
                Yii::log(sprintf('Lista de rotas isentas de CSRF não encontrada: %s', $file), CLogger::LEVEL_ERROR, 'security.csrf');
            }

            // `require` e não `require_once`: o `require_once` devolve `true` a partir da segunda leitura, e cada
            // chamada precisa do valor devolvido pelo arquivo de configuração.
            $list = is_file($file) ? (static fn (string $path): mixed => require $path)($file) : []; // NOSONAR
            $routes = [];
            foreach (is_array($list) ? $list : [] as $route) {
                if (is_string($route)) {
                    $routes[] = $route;
                }
            }

            return $this->exemptRoutes = new PublicRoutes($routes);
        } catch (Throwable $e) {
            // Lista quebrada: ninguém fica isento (a validação continua valendo para todas as rotas).
            Yii::log('Lista de rotas isentas de CSRF inválida: ' . $e->getMessage(), CLogger::LEVEL_ERROR, 'security.csrf');

            return $this->exemptRoutes = new PublicRoutes([]);
        }
    }

    /**
     * A rota vem da URL (controlada por quem chama): só caracteres de rota e tamanho limitado, para não forjar linhas do log.
     */
    private function loggableRoute(string $route): string
    {
        $clean = preg_replace('#[^A-Za-z0-9_/.-]#', '?', $route) ?? '';

        return strlen($clean) > 120 ? mb_substr($clean, 0, 120) . '...' : $clean;
    }
}
