<?php

declare(strict_types=1);

namespace Tag\Tests\Support\ClassDiary;

use CHttpException;
use CInlineAction;
use CWebModule;
use Throwable;
use Yii;

use function json_decode;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function preg_replace;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;
use function str_starts_with;
use function strtolower;
use function substr;

use const E_DEPRECATED;
use const E_NOTICE;
use const E_USER_DEPRECATED;
use const E_USER_NOTICE;
use const E_USER_WARNING;
use const E_WARNING;

/**
 * Executa actions legadas de controllers do modulo classdiary capturando saida,
 * desfecho normalizado e diagnosticos (warnings/deprecations e classe de excecao).
 */
final class LegacyClassDiaryRunner
{
    /**
     * @param class-string         $controllerClass
     * @param array<string, mixed> $post
     * @param array<string, mixed> $get
     * @param list<mixed>          $actionArgs
     */
    public function run(
        string $controllerClass,
        string $actionMethod,
        array $post = [],
        array $get = [],
        array $actionArgs = [],
    ): CapturedAction {
        $controllerId = $this->inferControllerId($controllerClass);
        $actionId = $this->inferActionId($actionMethod);

        $module = new CWebModule('classdiary', null);
        $controller = new $controllerClass($controllerId, $module);
        $controller->setAction(new CInlineAction($controller, $actionId));
        Yii::app()->setController($controller);

        $previousPost = $_POST;
        $previousGet = $_GET;
        $_POST = $post;
        $_GET = $get;

        /** @var list<string> $warnings */
        $warnings = [];
        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            $capturedMask = E_WARNING | E_NOTICE | E_DEPRECATED | E_USER_WARNING | E_USER_NOTICE | E_USER_DEPRECATED;
            if (($severity & $capturedMask) === 0) {
                return false;
            }

            $warnings[] = self::normalizeDiagnosticMessage($severity, $message);

            return true;
        });

        $outcome = CapturedAction::OUTCOME_OK;
        $exceptionClass = null;
        $output = '';

        ob_start();
        try {
            $controller->{$actionMethod}(...$actionArgs);
            $output = (string) ob_get_clean();
        } catch (CHttpException $httpException) {
            $output = (string) ob_get_clean();
            $outcome = sprintf('http-%d', (int) $httpException->statusCode);
        } catch (Throwable $throwable) {
            ob_end_clean();
            $outcome = CapturedAction::OUTCOME_INTERNAL_ERROR;
            $exceptionClass = $throwable::class;
        } finally {
            restore_error_handler();
            $_POST = $previousPost;
            $_GET = $previousGet;
        }

        // Normaliza tambem respostas JSON de erro 4xx/5xx emitidas por actions magras via ExceptionMapper
        if ($outcome === CapturedAction::OUTCOME_OK && $this->looksLikeErrorEnvelope($output)) {
            $outcome = CapturedAction::OUTCOME_INTERNAL_ERROR;
        }

        return new CapturedAction(
            output: $output,
            outcome: $outcome,
            warnings: $warnings,
            exceptionClass: $exceptionClass,
        );
    }

    private function inferControllerId(string $controllerClass): string
    {
        $lower = strtolower($controllerClass);
        if (str_ends_with($lower, 'controller')) {
            return substr($lower, 0, -10);
        }

        return $lower;
    }

    private function inferActionId(string $actionMethod): string
    {
        if (str_starts_with(strtolower($actionMethod), 'action')) {
            return lcfirst(substr($actionMethod, 6));
        }

        return $actionMethod;
    }

    private static function normalizeDiagnosticMessage(int $severity, string $message): string
    {
        $label = match ($severity) {
            E_WARNING, E_USER_WARNING => 'WARNING',
            E_NOTICE, E_USER_NOTICE => 'NOTICE',
            E_DEPRECATED, E_USER_DEPRECATED => 'DEPRECATED',
            default => 'PHP',
        };

        $normalized = preg_replace('/ in \/[^\s]+ on line \d+/', '', $message) ?? $message;
        $normalized = preg_replace('/ in [A-Za-z]:\\\\[^\s]+ on line \d+/', '', $normalized) ?? $normalized;

        return sprintf('[%s] %s', $label, $normalized);
    }

    private function looksLikeErrorEnvelope(string $output): bool
    {
        if ($output === '' || !str_starts_with(ltrim($output), '{')) {
            return false;
        }

        $decoded = json_decode($output, true);
        if (!is_array($decoded)) {
            return false;
        }

        if (isset($decoded['error']['code']) && is_string($decoded['error']['code'])) {
            return true;
        }

        return false;
    }
}
