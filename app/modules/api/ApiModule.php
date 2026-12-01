<?php

declare(strict_types=1);

namespace Tag\Api;

use CWebModule;
use Tag\Shared\Auth\ApiAuthenticator;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;
use Throwable;
use Yii;

/**
 * Módulo Yii exclusivo da API HTTP (`/api/`), carregado apenas por `app/config/api.php`.
 *
 * Usa `controllerNamespace = 'Tag\Api\Controllers'` (PSR-4 no `composer.json`), evitando colisão
 * com os `DefaultController` legados dos módulos web e suportando subpastas de versão (`v1/`).
 */
class ApiModule extends CWebModule
{
    public $controllerNamespace = 'Tag\\Api\\Controllers';

    public $defaultController = 'v1/ping';

    private ?ApiAuthenticator $authenticator = null;

    public function setAuthenticator(?ApiAuthenticator $authenticator): void
    {
        $this->authenticator = $authenticator;
    }

    public function authenticator(): ?ApiAuthenticator
    {
        if ($this->authenticator !== null) {
            return $this->authenticator;
        }

        try {
            $container = Yii::app()->getComponent('container');
            if ($container instanceof ContainerComponent && $container->getContainer()->has(ApiAuthenticator::class)) {
                return $container->get(ApiAuthenticator::class);
            }
        } catch (Throwable) {
            // Sem autenticador configurado (ex.: antes do R3-API-03): trata como não autenticado.
        }

        return null;
    }
}
