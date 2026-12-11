<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Shared;

use CHttpException;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Infrastructure\Yii\PublicRoutes;
use Tag\Shared\Infrastructure\Yii\TagHttpRequest;
use Tag\Tests\Support\YiiTestBootstrapper;
use Yii;

use function file_put_contents;
use function putenv;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

/**
 * Validação de CSRF do `TagHttpRequest` (R2-SEC-03): token no corpo ou no header, modos log e enforce, rotas isentas
 * e o log `security.csrf` sem o token. Não usa banco; o que ele chama do Yii é o `securityManager` e o logger.
 */
final class CsrfValidationTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $server = [];

    /** @var array<string, mixed> */
    private array $post = [];

    /** @var array<string, mixed> */
    private array $cookie = [];

    /** @var list<string> */
    private array $tempFiles = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        YiiTestBootstrapper::boot();
    }

    protected function setUp(): void
    {
        parent::setUp();
        // O CLogger limpa o buffer ao passar de autoFlush (10000 mensagens); sem isso a linha security.csrf
        // pode sumir conforme o volume de log das suítes que rodam antes.
        Yii::getLogger()->flush(false);
        $this->server = $_SERVER;
        $this->post = $_POST;
        $this->cookie = $_COOKIE;
        putenv('CSRF_MODE');
        unset($_SERVER['HTTP_X_CSRF_TOKEN']);
        $_POST = [];
        $_COOKIE = [];
        $_SERVER['REQUEST_METHOD'] = 'POST';
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        $_POST = $this->post;
        $_COOKIE = $this->cookie;
        putenv('CSRF_MODE');
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    public function testAValidTokenInTheBodyPasses(): void
    {
        $token = $this->newToken();
        $_COOKIE['YII_CSRF_TOKEN'] = $token;
        $_POST['YII_CSRF_TOKEN'] = $token;

        $this->assertNothingLogged(fn () => $this->validate($this->request('test/csrf/body')));
    }

    public function testAValidTokenInTheHeaderPasses(): void
    {
        $token = $this->newToken();
        $_COOKIE['YII_CSRF_TOKEN'] = $token;
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $token;

        $this->assertNothingLogged(fn () => $this->validate($this->request('test/csrf/header')));
    }

    public function testTheTokenMayComeMaskedDifferentlyThanTheCookieAsTheYiiFormsDo(): void
    {
        // O Yii mascara o token a cada geração: o do formulário e o do cookie são o mesmo token com máscaras diferentes.
        $securityManager = Yii::app()->getSecurityManager();
        $raw = $securityManager->generateRandomBytes(32);
        $_COOKIE['YII_CSRF_TOKEN'] = $securityManager->maskToken($raw);
        $_POST['YII_CSRF_TOKEN'] = $securityManager->maskToken($raw);

        $this->assertNothingLogged(fn () => $this->validate($this->request('test/csrf/masks')));
    }

    public function testInLogModeAPostWithoutTokenGoesOnAndIsLogged(): void
    {
        $request = $this->request('test/csrf/missing-log');

        $before = $this->logCount();
        $this->validate($request); // não lança

        self::assertSame($before + 1, $this->logCount());
        $line = $this->lastLine();
        self::assertStringContainsString('route=test/csrf/missing-log', $line);
        self::assertStringContainsString('method=POST', $line);
        self::assertStringContainsString('mode=log', $line);
    }

    public function testAnUnknownModeIsTheSameAsLog(): void
    {
        putenv('CSRF_MODE=bloquear');

        $this->validate($this->request('test/csrf/unknown-mode')); // não lança

        self::assertStringContainsString('route=test/csrf/unknown-mode', $this->lastLine());
    }

    public function testInEnforceModeAPostWithoutTokenIsRejectedWith400(): void
    {
        putenv('CSRF_MODE=enforce');

        try {
            $this->validate($this->request('test/csrf/missing-enforce'));
            self::fail('A validação deveria lançar CHttpException(400).');
        } catch (CHttpException $e) {
            self::assertSame(400, $e->statusCode);
        }
    }

    public function testAWrongTokenIsLoggedInLogModeAndRejectedInEnforceMode(): void
    {
        $_COOKIE['YII_CSRF_TOKEN'] = $this->newToken();
        $_POST['YII_CSRF_TOKEN'] = $this->newToken();

        $before = $this->logCount();
        $this->validate($this->request('test/csrf/wrong'));
        self::assertSame($before + 1, $this->logCount());

        putenv('CSRF_MODE=enforce');
        $this->expectException(CHttpException::class);
        $this->validate($this->request('test/csrf/wrong'));
    }

    public function testATokenWithoutTheCookieDoesNotMatch(): void
    {
        $_POST['YII_CSRF_TOKEN'] = $this->newToken();
        putenv('CSRF_MODE=enforce');

        $this->expectException(CHttpException::class);

        $this->validate($this->request('test/csrf/no-cookie'));
    }

    public function testTwoMalformedTokensThatUnmaskToNothingAreNotEqual(): void
    {
        // O unmaskToken devolve '' para formato inválido; dois '' não podem contar como token igual.
        $_COOKIE['YII_CSRF_TOKEN'] = 'AA';
        $_POST['YII_CSRF_TOKEN'] = 'AA';
        putenv('CSRF_MODE=enforce');

        $this->expectException(CHttpException::class);

        $this->validate($this->request('test/csrf/empty-unmask'));
    }

    public function testABodyTokenThatIsWrongIsNotRescuedByAValidHeader(): void
    {
        $valid = $this->newToken();
        $_COOKIE['YII_CSRF_TOKEN'] = $valid;
        $_POST['YII_CSRF_TOKEN'] = $this->newToken();
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $valid;
        putenv('CSRF_MODE=enforce');

        $this->expectException(CHttpException::class);

        $this->validate($this->request('test/csrf/body-wins'));
    }

    public function testAGetRequestIsNeverValidated(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        putenv('CSRF_MODE=enforce');

        $this->assertNothingLogged(fn () => $this->validate($this->request('test/csrf/get')));
    }

    public function testPutPatchAndDeleteAreValidatedAndAcceptTheHeader(): void
    {
        foreach (['PUT', 'PATCH', 'DELETE'] as $method) {
            $_SERVER['REQUEST_METHOD'] = $method;
            $token = $this->newToken();
            $_COOKIE['YII_CSRF_TOKEN'] = $token;
            unset($_SERVER['HTTP_X_CSRF_TOKEN']);

            // sem token: registra
            $before = $this->logCount();
            $this->validate($this->request('test/csrf/' . $method));
            self::assertSame($before + 1, $this->logCount(), $method);

            // com o token no header: passa
            $_SERVER['HTTP_X_CSRF_TOKEN'] = $token;
            $this->assertNothingLogged(fn () => $this->validate($this->request('test/csrf/' . $method . '-ok')));
        }
    }

    public function testAnExemptRouteIsNeitherValidatedNorLogged(): void
    {
        $file = $this->exemptFile("<?php return ['foods/foodrequest/updateAcceptedFoods', 'bridge/default/*'];");
        putenv('CSRF_MODE=enforce');

        $request = $this->request('foods/foodrequest/updateAcceptedFoods');
        $request->exemptFile = $file;

        $this->assertNothingLogged(fn () => $this->validate($request));
    }

    public function testARouteNotInTheExemptListIsStillValidated(): void
    {
        $file = $this->exemptFile("<?php return ['foods/foodrequest/updateAcceptedFoods'];");
        putenv('CSRF_MODE=enforce');

        $request = $this->request('foods/foodrequest/getFoodRequest');
        $request->exemptFile = $file;

        $this->expectException(CHttpException::class);

        $this->validate($request);
    }

    public function testABrokenExemptFileExemptsNobody(): void
    {
        $file = $this->exemptFile("<?php return 'isto-nao-e-uma-lista';");
        putenv('CSRF_MODE=enforce');

        $request = $this->request('foods/foodrequest/updateAcceptedFoods');
        $request->exemptFile = $file;

        $this->expectException(CHttpException::class);

        $this->validate($request);
    }

    public function testTheRealExemptFileHasNoRetiredBrNhamEndpoints(): void
    {
        $routes = new PublicRoutes(require dirname(__DIR__, 3) . '/app/config/csrf-exempt.php');

        self::assertFalse($routes->matches('foods/foodrequest/updateAcceptedFoods'));
        self::assertFalse($routes->matches('foods/foodrequest/updateReceivedFoods'));
        self::assertFalse($routes->matches('site/login'));
        self::assertFalse($routes->matches('foods/foodrequest/create'));
    }

    public function testTheLogLineNeverHasTheTokenOrTheCookie(): void
    {
        $cookieToken = $this->newToken();
        $wrongToken = $this->newToken();
        $_COOKIE['YII_CSRF_TOKEN'] = $cookieToken;
        $_POST['YII_CSRF_TOKEN'] = $wrongToken;

        $this->validate($this->request('test/csrf/no-token-in-log'));

        $line = $this->lastLine();
        self::assertStringNotContainsString($cookieToken, $line);
        self::assertStringNotContainsString($wrongToken, $line);
        self::assertStringNotContainsString('YII_CSRF_TOKEN', $line);
    }

    public function testTheRouteInTheLogIsCleanedBecauseTheUrlControlsIt(): void
    {
        $this->validate($this->request("test/csrf/x\nFAKE [error] linha forjada\r\n" . str_repeat('a', 300)));

        // Em debug o Yii acrescenta o stack trace (outras linhas) à mensagem; a mensagem em si é uma linha só.
        $message = explode("\n", $this->lastLine())[0];
        self::assertStringContainsString('route=test/csrf/x?FAKE', $message);
        self::assertStringNotContainsString("\r", $message);
        self::assertStringNotContainsString(' linha forjada', $message);
        self::assertStringContainsString('...', $message);
        self::assertLessThan(260, strlen($message));
    }

    public function testTheLogUsesTheRealMethodNotTheOneTheBodyAsksFor(): void
    {
        $_POST['_method'] = "GET\nFAKE [error] linha forjada";

        $this->validate($this->request('test/csrf/method-override'));

        $message = explode("\n", $this->lastLine())[0];
        self::assertStringContainsString('method=POST', $message);
        self::assertStringNotContainsString('FAKE', $message);
    }

    public function testAnArrayMethodOverrideIsNotATypeErrorEvenInLogMode(): void
    {
        $_POST['_method'] = ['x'];

        $this->validate($this->request('test/csrf/method-array')); // não lança

        self::assertStringContainsString('method=POST', explode("\n", $this->lastLine())[0]);
    }

    public function testAPostTunnelingAPutStillNeedsAValidTokenInTheBody(): void
    {
        $token = $this->newToken();
        $_COOKIE['YII_CSRF_TOKEN'] = $token;
        $_POST['_method'] = 'PUT';
        $_POST['YII_CSRF_TOKEN'] = $token;

        $this->assertNothingLogged(fn () => $this->validate($this->request('test/csrf/tunnel-ok')));

        $_POST['YII_CSRF_TOKEN'] = $this->newToken();
        putenv('CSRF_MODE=enforce');
        $this->expectException(CHttpException::class);
        $this->validate($this->request('test/csrf/tunnel-wrong'));
    }

    public function testACookieThatIsAnArrayIsTreatedAsMissingNotAsAnError(): void
    {
        $_COOKIE['YII_CSRF_TOKEN'] = ['a'];
        $_POST['YII_CSRF_TOKEN'] = $this->newToken();

        $before = $this->logCount();
        $this->validate($this->request('test/csrf/cookie-array')); // não lança em log
        self::assertSame($before + 1, $this->logCount());

        putenv('CSRF_MODE=enforce');
        $this->expectException(CHttpException::class);
        $this->validate($this->request('test/csrf/cookie-array'));
    }

    public function testTheRealRouteComesFromTheUrlManagerAndAnArrayIsNotARoute(): void
    {
        $request = new class () extends TagHttpRequest {
            public function route(): string
            {
                return $this->currentRoute();
            }
        };

        $_GET['r'] = 'Foods/FoodRequest/UpdateAcceptedFoods';
        self::assertSame('Foods/FoodRequest/UpdateAcceptedFoods', $request->route());

        $_GET['r'] = ['x'];
        self::assertSame('', $request->route());

        unset($_GET['r']);
    }

    public function testAMissingExemptFileExemptsNobodyAndIsLogged(): void
    {
        $request = $this->request('foods/foodrequest/updateAcceptedFoods');
        $request->exemptFile = sys_get_temp_dir() . '/nao-existe-' . uniqid('', true) . '.php';
        putenv('CSRF_MODE=enforce');

        $errors = count(Yii::getLogger()->getLogs('error', 'security.csrf'));
        try {
            $this->validate($request);
            self::fail('Sem a lista, a rota não é isenta e o enforce deveria lançar.');
        } catch (CHttpException $e) {
            self::assertSame(400, $e->statusCode);
        }
        self::assertSame($errors + 1, count(Yii::getLogger()->getLogs('error', 'security.csrf')));
    }

    private function request(string $route): FakeCsrfRequest
    {
        $request = new FakeCsrfRequest();
        $request->route = $route;

        return $request;
    }

    private function validate(FakeCsrfRequest $request): void
    {
        $request->validateCsrfToken(null);
    }

    private function newToken(): string
    {
        $securityManager = Yii::app()->getSecurityManager();

        return $securityManager->maskToken($securityManager->generateRandomBytes(32));
    }

    private function exemptFile(string $php): string
    {
        $file = sys_get_temp_dir() . '/tag-csrf-exempt-' . uniqid('', true) . '.php';
        file_put_contents($file, $php);
        $this->tempFiles[] = $file;

        return $file;
    }

    private function logCount(): int
    {
        return count(Yii::getLogger()->getLogs('warning', 'security.csrf'));
    }

    private function lastLine(): string
    {
        $logs = Yii::getLogger()->getLogs('warning', 'security.csrf');
        self::assertNotSame([], $logs, 'Nenhuma linha security.csrf foi registrada.');

        return (string) $logs[array_key_last($logs)][0];
    }

    private function assertNothingLogged(callable $action): void
    {
        $before = $this->logCount();
        $action();
        self::assertSame($before, $this->logCount(), 'A validação não deveria ter registrado nada.');
    }
}
